<?php

namespace Tests\Feature;

use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Service\Http\Controllers\Web\Vendor\DashboardController;
use Tests\TestCase;

/**
 * A service provider's Net income (settled 2026-11-12): Total earning (the bookings' store_amount)
 * minus subscriptions paid. The provider's own discounts are already taken out of store_amount
 * when a booking settles, so they are not taken off a second time -- they had been, which put the
 * dashboard's Net income below the admin report's provider net income. Total expense is what Net
 * income subtracts, so earning - expense = net on every screen.
 */
class ServiceProviderNetIncomeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_net_income_does_not_take_the_providers_discount_off_twice(): void
    {
        if (! addon_published_status('Service')) {
            $this->markTestSkipped('the Service addon must be published');
        }

        $template = Store::withoutGlobalScopes()->approved()->withModuleType('service')->orderBy('id')->first()
            ?? $this->markTestSkipped('dataset needs an approved service store');
        $transaction = DB::table('booking_transactions')->first()
            ?? $this->markTestSkipped('dataset needs a booking transaction to copy');

        $store = $this->copyRow('stores', ['vendor_id' => $template->vendor_id, 'name' => 'Net income probe',
            'phone' => '+8801'.random_int(100000000, 999999999), 'email' => 'net-income-'.Str::random(6).'@example.test',
            'slug' => 'net-income-'.Str::random(8), 'store_business_model' => 'commission'], $template->id);
        $booking = $this->copyRow('service_bookings', ['provider_id' => $store, 'booking_status' => 'completed',
            'booking_type' => 'regular', 'parent_booking_id' => null], DB::table('service_bookings')->value('id'));

        // A 200 booking, 20 commission, and a 18 discount the provider gave: store_amount 162.
        $this->copyRow('booking_transactions', ['provider_id' => $store, 'booking_id' => $booking, 'module_id' => $template->module_id,
            'booking_amount' => 182, 'store_amount' => 162, 'admin_commission' => 20, 'tax' => 0,
            'store_expense' => 18, 'discount_amount_by_store' => 18, 'status' => null], $transaction->id);
        DB::table('expenses')->insert(['type' => 'discount_on_booking', 'amount' => 18, 'created_by' => 'vendor',
            'store_id' => $store, 'service_booking_id' => $booking, 'description' => '', 'created_at' => now(), 'updated_at' => now()]);

        $summary = $this->summary($store);

        $this->assertSame(162.0, (float) $summary['total_earning']);
        $this->assertSame(162.0, (float) $summary['net_income'], 'the discount is already out of store_amount');
        $this->assertSame(0.0, (float) $summary['total_expense']);
        $this->assertSame(18.0, (float) $summary['discount_on_booking'], 'still listed in the expense breakdown');

        // A subscription paid for the store does come off.
        DB::table('subscription_transactions')->insert([
            'package_id' => DB::table('subscription_packages')->value('id'), 'store_id' => $store, 'price' => 50,
            'previous_due' => 0, 'validity' => 30, 'payment_method' => 'wallet_payment_by_vendor', 'payment_status' => 'success',
            'reference' => 'wallet_payment_by_vendor', 'paid_amount' => 50, 'discount' => 0, 'package_details' => '[]',
            'created_by' => 'vendor', 'is_trial' => 0, 'transaction_status' => 1, 'plan_type' => 'renew',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $summary = $this->summary($store);

        $this->assertSame(112.0, (float) $summary['net_income']);
        $this->assertSame(50.0, (float) $summary['total_expense']);
        $this->assertSame((float) $summary['net_income'], (float) $summary['total_earning'] - (float) $summary['total_expense']);

        // The card says what it is and shows the subscriptions it took off, so it reconciles with
        // the admin's transaction report (per booking, no subscription line).
        $cards = (fn () => $this->buildStatisticsCards($summary, 'all'))->call(app(DashboardController::class))['cards'];
        $net = collect($cards)->firstWhere('value', $summary['net_income']);
        $this->assertSame(translate('Net income (after subscriptions)'), $net['label']);
        $this->assertSame(translate('Subscriptions paid').': '.\App\CentralLogics\Helpers::format_currency(50), $net['note']);

        // The dashboard chart's Net income line agrees.
        $trend = (fn () => $this->getServiceProviderDashboardTrend($store, 'all', null, null))->call(app(DashboardController::class));
        $this->assertSame(112.0, (float) collect($trend['net_income'])->sum());
    }

    private function summary(int $store): array
    {
        return (fn () => $this->buildServiceProviderSummary($store, 'all', null, null))->call(app(DashboardController::class));
    }

    private function copyRow(string $table, array $values, mixed $fromId): int
    {
        $row = (array) DB::table($table)->where('id', $fromId)->first();
        unset($row['id']);

        return DB::table($table)->insertGetId(array_merge($row, $values, ['created_at' => now(), 'updated_at' => now()]));
    }
}
