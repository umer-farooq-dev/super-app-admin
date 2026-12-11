<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\Order;
use App\Models\User;
use App\Scopes\HostScope;
use App\Services\Customer\UserService;
use App\Services\Order\OrderService;
use App\Services\System\BusinessSettingService;
use App\Support\Storage\FileStorage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The payment controllers (PaymentController, StripePaymentController, the customer API OrderPaymentController) used to read settings, orders and
 * customers through Helpers and direct model calls; since doc section 147 they use these services. This keeps the two forms equal on the real
 * data, so a payment page can never see a different currency, logo, business name, COD flag, order or customer than it used to.
 */
class PaymentSettingLookupsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_settings_the_payment_pages_read_are_what_the_helper_returned(): void
    {
        $svc = app(BusinessSettingService::class);

        foreach ([['currency', false], ['business_name', false], ['logo', false], ['cash_on_delivery', true]] as [$key, $decode]) {
            $this->assertSame(Helpers::get_business_settings($key, $decode), $svc->value($key, $decode), $key);
        }
        $this->assertSame(Helpers::get_business_settings('cash_on_delivery')['status'] ?? null, $svc->value('cash_on_delivery')['status'] ?? null);
    }

    public function test_the_logo_and_business_name_rows_and_the_logo_url_are_what_the_model_calls_returned(): void
    {
        $svc = app(BusinessSettingService::class);

        $this->assertSame(BusinessSetting::where(['key' => 'logo'])->first()?->toArray(), $svc->findLogoRow()?->toArray());
        $this->assertSame(BusinessSetting::where('key', 'business_name')->first()?->toArray(), $svc->firstRowByKey('business_name')?->toArray());

        $row = BusinessSetting::where(['key' => 'logo'])->first();
        $this->assertSame(
            Helpers::get_full_url('business', $row?->value, $row?->storage[0]?->value ?? 'public'),
            FileStorage::fullUrl('business', $row?->value, $row?->storage[0]?->value ?? 'public')
        );
    }

    public function test_the_order_and_customer_lookups_are_what_the_model_calls_returned(): void
    {
        $order = DB::table('orders')->whereNotNull('user_id')->first();
        if (! $order) {
            $this->markTestSkipped('needs an order with a customer');
        }
        $orders = app(OrderService::class);

        $this->assertSame(Order::where(['id' => $order->id, 'user_id' => $order->user_id])->first()?->getAttributes(), $orders->firstByIdAndUser($order->id, $order->user_id)?->getAttributes());
        $this->assertNull($orders->firstByIdAndUser($order->id, 0));
        $this->assertNull($orders->firstByIdAndUser(0, $order->user_id));

        $this->assertSame(
            User::withoutGlobalScope(HostScope::class)->find($order->user_id)?->getAttributes(),
            app(UserService::class)->findWithoutHostScope($order->user_id)?->getAttributes()
        );
        $this->assertNull(app(UserService::class)->findWithoutHostScope(0));

        $orders->setCallback($order->id, 'https://example.test/x');
        $this->assertSame('https://example.test/x', DB::table('orders')->where('id', $order->id)->value('callback'));
        $this->assertSame(1, DB::table('orders')->where('callback', 'https://example.test/x')->count(), 'only that order');
    }
}
