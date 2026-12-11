<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class PaymentGatewayTestPageTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::where('settings_type', 'payment_config')->delete();
    }

    private function gateway(string $name, string $mode, array $values): void
    {
        Setting::create([
            'key_name' => $name,
            'settings_type' => 'payment_config',
            'mode' => $mode,
            'is_active' => 1,
            'live_values' => ['status' => 1] + $values,
            'test_values' => ['status' => 1] + $values,
        ]);
    }

    private function results(): string
    {
        return implode('', $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.third-party.payment-method-test-run'))
            ->assertOk()
            ->json('fragments'));
    }

    public function test_the_test_tab_renders_and_lists_saved_gateways(): void
    {
        $this->gateway('stripe', 'test', ['api_key' => 'sk_test_x', 'published_key' => 'pk_test_x']);

        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.payment-method-test'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.payment-method'), false)
            ->assertSee('id="payment-test-results"', false)
            ->assertSee('Stripe');
    }

    public function test_a_stripe_key_stripe_accepts_passes(): void
    {
        $this->gateway('stripe', 'test', ['api_key' => 'sk_test_x', 'published_key' => 'pk_test_x']);
        Http::fake(['api.stripe.com/*' => Http::response(['object' => 'balance'])]);

        $this->assertStringContainsString('tps-pill--on', $this->results());
    }

    public function test_a_test_key_on_a_live_gateway_fails(): void
    {
        $this->gateway('stripe', 'live', ['api_key' => 'sk_test_x', 'published_key' => 'pk_test_x']);
        Http::fake(['api.stripe.com/*' => Http::response(['object' => 'balance'])]);

        $this->assertStringContainsString(
            e(translate('A test key is saved while the gateway is in live mode, so customers cannot really pay.')),
            $this->results()
        );
    }

    public function test_a_gateway_without_a_safe_check_asks_for_a_test_payment(): void
    {
        $this->gateway('paytm', 'test', ['merchant_id' => 'm', 'merchant_key' => 'k']);
        Http::fake();

        $html = $this->results();

        Http::assertNothingSent();
        $this->assertStringContainsString(e(translate('Test payment needed')), $html);
    }
}
