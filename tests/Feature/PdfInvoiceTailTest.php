<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\SubscriptionTransaction;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A route that writes a PDF must send nothing after it (D-99, doc section 117).
 *
 * `PdfService::download()` -- and `Helpers::gen_mpdf()`, its one-line delegate -- writes the PDF
 * straight to output and returns `void`, because mPDF's 'D' destination ends in `break`, not `exit`.
 * Whatever the controller returns afterwards is therefore appended to the PDF the browser is already
 * saving. These five routes each ended in `return back()`, so every download carried 330-466 bytes
 * of redirect HTML past the PDF's `%%EOF`.
 *
 * The assertion is deliberately on the response body rather than the status. In production the
 * status cannot be set at all -- the PDF has already flushed the headers -- so the body is the only
 * thing a wrong return value can still corrupt.
 *
 * `admin/report/generate-statement/{id}` is covered here too even though it was never broken: it
 * returns nothing at all, which Laravel renders as an empty body. It is in the list so that
 * someone adding a `return back()` to it later fails this test.
 */
class PdfInvoiceTailTest extends TestCase
{
    use DatabaseTransactions;

    private function asAdmin(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('no admin to act as');
        }
        $this->actingAs($admin, 'admin')
            ->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token]);
    }

    /** The owner of the store the transaction belongs to; any other vendor is a correct 404. */
    private function asOwningVendor(mixed $storeId): void
    {
        $vendor = Vendor::whereHas('stores', fn ($q) => $q->where('stores.id', $storeId))->first();
        if (! $vendor) {
            $this->markTestSkipped('no vendor owns the store on that subscription transaction');
        }
        $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token]);
    }

    private function assertWritesAPdfAndNothingElse(string $uri): void
    {
        ob_start();
        $response = $this->get($uri);
        $written = (string) ob_get_clean();

        $this->assertSame(
            '',
            (string) $response->getContent(),
            "{$uri} must return an empty body -- anything here is appended to the PDF the browser is saving"
        );

        $this->assertStringStartsWith(
            '%PDF-',
            $written,
            "{$uri} must still write a PDF to the output stream"
        );
    }

    public function test_the_public_subscription_invoice(): void
    {
        $id = SubscriptionTransaction::value('id');
        if (! $id) {
            $this->markTestSkipped('no subscription transaction');
        }

        $this->assertWritesAPdfAndNothingElse('subscription-invoice/'.base64_encode((string) $id));
    }

    public function test_the_public_order_invoice(): void
    {
        $id = Order::value('id');
        if (! $id) {
            $this->markTestSkipped('no order');
        }

        $this->assertWritesAPdfAndNothingElse('order-invoice/'.base64_encode((string) $id));
    }

    /**
     * The delivery man earning statement.
     *
     * This one answered 500 before the fix, not a corrupt download: the blade prints
     * `$earning?->order?->payment_method` and the query did not eager-load `order`, so the
     * lazy-loading guard threw. The eager load went in with the tail fix, which is why this test
     * asserts a PDF is produced at all.
     */
    public function test_the_delivery_man_earning_statement(): void
    {
        $id = DeliveryMan::value('id');
        if (! $id) {
            $this->markTestSkipped('no delivery man');
        }

        $this->assertWritesAPdfAndNothingElse('deliveryman-earning-report-invoice/'.$id);
    }

    public function test_the_admin_order_transaction_statement(): void
    {
        $this->asAdmin();

        $id = OrderTransaction::value('id');
        if (! $id) {
            $this->markTestSkipped('no order transaction');
        }

        $this->assertWritesAPdfAndNothingElse('admin/report/generate-statement/'.$id);
    }

    public function test_the_admin_subscription_invoice(): void
    {
        $this->asAdmin();

        $id = SubscriptionTransaction::value('id');
        if (! $id) {
            $this->markTestSkipped('no subscription transaction');
        }

        $this->assertWritesAPdfAndNothingElse('admin/business-settings/subscription/invoice/'.$id);
    }

    public function test_the_vendor_subscription_invoice(): void
    {
        $transaction = SubscriptionTransaction::whereNotNull('store_id')->first();
        if (! $transaction) {
            $this->markTestSkipped('no subscription transaction with a store');
        }

        $this->asOwningVendor($transaction->store_id);

        $this->assertWritesAPdfAndNothingElse('vendor-panel/subscription/invoice/'.$transaction->id);
    }
}
