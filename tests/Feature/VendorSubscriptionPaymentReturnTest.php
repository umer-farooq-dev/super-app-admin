<?php

namespace Tests\Feature;

use App\Models\PaymentRequest;
use App\Models\Store;
use App\Models\SubscriptionPackage;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * QA Vendor-67. A vendor who pays for a plan online and is sent back without one has to be told.
 *
 * The reported case was an SSLCommerz payment that SSLCommerz called a success and that the add-on
 * then refused, so the plan never changed -- and the vendor landed on the unchanged page with no
 * sign anything had gone wrong. Two things were missing and both are pinned here: the return link
 * carried a stray `?227`, so the `?flag=` the payment layer adds made a second `?` and the flag was
 * unreadable; and nothing on the page read it anyway.
 *
 * The gateway sends back no reason, only `flag=fail|cancel` and a token, so the popup says which of
 * those two it was, names the plan and the method when the token can be read, and says what to do.
 */
class VendorSubscriptionPaymentReturnTest extends TestCase
{
    use BuildsVendorRoleFixtures;
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $store;

    private SubscriptionPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        $template = $this->storeTemplateOrSkip('grocery');
        $package = SubscriptionPackage::where('price', '>', 0)->first();

        if (! $package) {
            $this->markTestSkipped('dataset needs a priced subscription package');
        }

        $this->vendor = $this->makeVendor((int) $template->zone_id);
        $this->store = $this->copyStoreTo($this->vendor, $template);
        $this->package = $package;
    }

    public function test_a_failed_payment_raises_the_warning_with_the_plan_and_method(): void
    {
        $html = $this->returnWith('fail', $this->token($this->package->id))->assertOk()->getContent();
        $modal = $this->modal($html);

        $this->assertNotNull($modal, 'a failed payment must raise the popup');
        $this->assertStringContainsString('Payment failed', $modal['text']);
        $this->assertStringContainsString('did not confirm this payment', $modal['text']);
        $this->assertStringContainsString((string) $this->package->package_name, $modal['text']);
        $this->assertStringContainsString('Ssl Commerz', $modal['text']);
        // Not "you were not charged": the reported case was exactly a charged payment that failed.
        $this->assertStringContainsString('If money was taken from your account', $modal['text']);
        $this->assertStringNotContainsString('not charged', $modal['text']);
    }

    /** Close only. A confirm or "try again" button would re-submit a payment nobody reviewed. */
    public function test_the_popup_can_only_be_closed(): void
    {
        $modal = $this->modal($this->returnWith('fail', $this->token($this->package->id))->getContent());

        $this->assertNotNull($modal);
        $this->assertSame(2, $modal['buttons'], 'the header X and one Close button, nothing else');
        $this->assertSame(0, $modal['links'], 'no link to retry from inside the popup');
        $this->assertSame(2, $modal['dismissers'], 'both buttons must dismiss it');
    }

    public function test_a_cancelled_payment_says_so(): void
    {
        $modal = $this->modal($this->returnWith('cancel', $this->token($this->package->id))->assertOk()->getContent());

        $this->assertNotNull($modal);
        $this->assertStringContainsString('Payment cancelled', $modal['text']);
        $this->assertStringContainsString('cancelled before it was completed', $modal['text']);
        $this->assertStringNotContainsString('did not confirm', $modal['text']);
    }

    /** @dataProvider noPopup */
    public function test_anything_else_raises_nothing(string $query): void
    {
        $html = $this->actingVendor()->get(route('vendor.subscriptionackage.subscriberDetail').$query)
            ->assertOk()->getContent();

        $this->assertNull($this->modal($html), "'{$query}' must not raise the popup");
    }

    public static function noPopup(): array
    {
        return [
            'no flag' => [''],
            'a success flag' => ['?flag=success'],
            'an unknown flag' => ['?flag=wat'],
            'an array flag' => ['?flag[]=fail'],
            'a flag in the wrong case' => ['?flag=FAIL'],
        ];
    }

    /**
     * The add-on appends the token without url-encoding it, so a base64 `+` goes out in the link as
     * a literal `+`, which PHP's query parser reads as a space. The fixture is sent that way and the
     * framework does the same conversion, so the service really receives spaces.
     */
    public function test_a_token_with_plus_signs_still_reads(): void
    {
        // The reference goes FIRST so the `+` it produces lands before the plan id. A space is
        // skipped by a strict base64 decode, which shifts every character after it -- put at the end
        // of the token it only costs the reference, which nothing reads, and the test proves nothing.
        $raw = 'transaction_reference=>>>&&payment_method=ssl_commerz&&attribute_id='.$this->package->id;
        $token = base64_encode($raw);

        $this->assertStringContainsString('+', $token, 'the fixture must really contain a plus');
        $this->assertNotSame($raw, base64_decode(str_replace('+', ' ', $token), true),
            'and turning that plus into a space must really corrupt the decode, or this test discriminates nothing');

        $modal = $this->modal($this->returnWith('fail', $token)->assertOk()->getContent());

        $this->assertNotNull($modal);
        $this->assertStringContainsString((string) $this->package->package_name, $modal['text'],
            'the plan name must survive the + becoming a space');
    }

    /**
     * The query string is the visitor's own. A bad token costs the detail rows it cannot back, never
     * the popup. Each case lists the rows that should still show: a good method survives a bad plan
     * id, and nothing survives a token that is not base64 at all.
     */
    public function test_an_unreadable_token_keeps_the_popup_and_drops_only_what_it_cannot_back(): void
    {
        foreach ([
            'not base64 at all' => ['!!!***', 0],
            'no token' => [null, 0],
            'a non-numeric plan id' => [base64_encode('payment_method=ssl_commerz&&attribute_id=abc&&transaction_reference='), 1],
            'a plan that does not exist' => [base64_encode('payment_method=ssl_commerz&&attribute_id=999999999&&transaction_reference='), 1],
            'a method with markup in it' => [base64_encode('payment_method=<script>alert(1)</script>&&attribute_id=0&&transaction_reference='), 0],
        ] as $label => [$token, $rows]) {
            $response = $this->returnWith('fail', $token)->assertOk();
            $modal = $this->modal($response->getContent());

            $this->assertNotNull($modal, "{$label}: the popup must still appear");
            $this->assertStringContainsString('Payment failed', $modal['text'], $label);
            $this->assertSame($rows, $modal['rows'], "{$label}: detail rows");
            $this->assertStringNotContainsString('<script>alert(1)', $response->getContent(), "{$label}: never echoed raw");
        }
    }

    /**
     * The other half of the fix. `route()` for a route with no `{id}` turns a passed id into a stray
     * `?227`, and the payment layer then appends `?flag=` to the stored link -- two `?`, so `flag`
     * was part of a garbage key and the page could not read it.
     */
    public function test_the_return_link_stored_for_a_plan_payment_has_no_query_string(): void
    {
        $this->actingVendor()->post(route('vendor.subscriptionackage.packageBuy'), [
            'package_id' => $this->package->id,
            'store_id' => $this->store->id,
            'payment_gateway' => 'ssl_commerz',
            'type' => 'payment',
        ]);

        $payment = PaymentRequest::where('payer_id', $this->store->id)->latest('created_at')->first();

        if (! $payment) {
            $this->markTestSkipped('the buy action did not reach the payment layer in this dataset');
        }

        $this->assertSame(route('vendor.subscriptionackage.subscriberDetail'), $payment->external_redirect_link);
        $this->assertStringNotContainsString('?', $payment->external_redirect_link,
            'any query string here makes the gateway add a second ? and hides the flag');
    }

    private function returnWith(string $flag, ?string $token)
    {
        $query = '?flag='.$flag.($token === null ? '' : '&&token='.$token);

        return $this->actingVendor()->get(route('vendor.subscriptionackage.subscriberDetail').$query);
    }

    private function token(int $packageId): string
    {
        return base64_encode('payment_method=ssl_commerz&&attribute_id='.$packageId.'&&transaction_reference=');
    }

    private function actingVendor(): static
    {
        return $this->asVendor(Vendor::findOrFail($this->vendor->id), $this->store);
    }

    /**
     * The popup as the browser would see it: its text, how many buttons and links it carries and how
     * many of them close it. Null when the page has no such popup.
     */
    private function modal(string $html): ?array
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();

        $xpath = new DOMXPath($dom);
        $root = $xpath->query('//*[@id="payment-failed-modal"]')->item(0);

        if (! $root) {
            return null;
        }

        return [
            'text' => preg_replace('/\s+/', ' ', trim($root->textContent)),
            'buttons' => $xpath->query('.//button', $root)->length,
            'links' => $xpath->query('.//a', $root)->length,
            'dismissers' => $xpath->query('.//button[@data-dismiss="modal"]', $root)->length,
            'rows' => $xpath->query('.//*[contains(@class,"sfa-modal__row")]', $root)->length,
        ];
    }
}
