<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\DeliveryManWallet;
use App\Models\StoreWallet;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AccountTransactionBalanceDisplayTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Admin::where('role_id', 1)->first();

        if (! $admin) {
            $this->markTestSkipped('dataset needs the master admin');
        }

        $this->admin = $admin;
    }

    public function test_vendor_account_data_uses_the_vendor_wallet_and_reports_lifetime_earning(): void
    {
        $vendor = Vendor::first();

        if (! $vendor) {
            $this->markTestSkipped('dataset needs a vendor');
        }

        StoreWallet::updateOrCreate(['vendor_id' => $vendor->id], $this->walletValues());

        $this->asAdmin()
            ->get(route('admin.transactions.account-transaction.account-data', ['vendor', $vendor->id]))
            ->assertOk()
            ->assertJson($this->expectedAccountData());
    }

    public function test_deliveryman_account_data_reports_lifetime_total_earning(): void
    {
        $deliveryman = DeliveryMan::withoutGlobalScopes()->where('is_delivery', 1)->first();

        if (! $deliveryman) {
            $this->markTestSkipped('dataset needs a deliveryman');
        }

        $this->setDeliveryWallet($deliveryman);

        $this->asAdmin()
            ->get(route('admin.transactions.account-transaction.account-data', ['deliveryman', $deliveryman->id]))
            ->assertOk()
            ->assertJson($this->expectedAccountData());
    }

    public function test_rider_account_data_reports_lifetime_total_earning(): void
    {
        $rider = DeliveryMan::withoutGlobalScopes()->where('is_ride', 1)->first();

        if (! $rider) {
            $this->markTestSkipped('dataset needs a rider');
        }

        $this->setDeliveryWallet($rider);

        $this->asAdmin()
            ->get(route('admin.transactions.account-transaction.account-data', ['rider', $rider->id]))
            ->assertOk()
            ->assertJson($this->expectedAccountData());
    }

    public function test_collect_cash_form_uses_explicit_formatted_totals_and_ignores_stale_requests(): void
    {
        $view = file_get_contents(resource_path('views/admin-views/account/index.blade.php'));

        $this->assertStringContainsString("route('admin.transactions.account-transaction.account-data'", $view);
        $this->assertStringContainsString('data.cash_in_hand_formatted', $view);
        $this->assertStringContainsString('data.total_earning_formatted', $view);
        $this->assertStringContainsString('accountInfoRequest.abort()', $view);
        $this->assertStringContainsString("$('#reset_btn').on('click', resetAccountInfo)", $view);
        $this->assertStringContainsString('requestSequence === accountInfoSequence', $view);
        $this->assertStringContainsString("status !== 'abort'", $view);
        $this->assertStringNotContainsString('data.earning_balance', $view);
        $this->assertStringNotContainsString('/admin/store/get-account-data/', $view);
    }

    private function walletValues(): array
    {
        return [
            'collected_cash' => 123.45,
            'total_earning' => 987.65,
            'total_withdrawn' => 100,
            'pending_withdraw' => 50,
        ];
    }

    private function expectedAccountData(): array
    {
        return [
            'cash_in_hand' => 123.45,
            'total_earning' => 987.65,
            'cash_in_hand_formatted' => Helpers::format_currency(123.45),
            'total_earning_formatted' => Helpers::format_currency(987.65),
        ];
    }

    private function setDeliveryWallet(DeliveryMan $deliveryman): void
    {
        $wallet = DeliveryManWallet::firstOrNew(['delivery_man_id' => $deliveryman->id]);
        $wallet->forceFill($this->walletValues());
        $wallet->save();
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'admin_login' => $this->admin->id,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }
}
