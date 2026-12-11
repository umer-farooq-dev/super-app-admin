<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Vendor;
use App\Services\Payment\WithdrawRequestService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The admin's vendor page, Transactions > Withdraw, lists what the vendor's own Wallet page lists:
 * the withdraw requests and every subscription paid from the wallet, the latter marked as such
 * and without the withdraw-request view link.
 */
class AdminVendorWithdrawTabTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_withdraw_tab_lists_the_vendor_wallets_history(): void
    {
        $service = app(WithdrawRequestService::class);

        // A vendor whose wallet history has both kinds of row, if the dataset has one.
        $vendorIds = DB::table('withdraw_requests')->whereNotNull('vendor_id')->distinct()->orderBy('vendor_id')->limit(50)->pluck('vendor_id');
        $vendor = null;

        foreach ($vendorIds as $id) {
            $rows = collect($service->getVendorWalletHistory((int) $id, ['per_page' => 100, 'page' => 1])->items());

            if ($rows->contains(fn ($row) => $row->type === 'subscription')) {
                $vendor = Vendor::find($id);
                break;
            }
        }

        $vendor ??= $vendorIds->isNotEmpty() ? Vendor::find($vendorIds->first()) : null;

        if (! $vendor) {
            $this->markTestSkipped('needs a vendor with a withdraw request');
        }

        $history = $service->getVendorWalletHistory((int) $vendor->id, ['per_page' => (int) config('default_pagination'), 'page' => 1]);

        $response = $this->asAdmin()->get(route('admin.users.vendor.view', [$vendor->id, 'tab' => 'transactions', 'sub_tab' => 'withdraw']))
            ->assertOk();

        $listed = $response->viewData('transactions');
        $this->assertSame($history->total(), $listed->total(), 'the same number of rows as the vendor wallet');
        $this->assertSame(
            collect($history->items())->map(fn ($row) => [$row->type ?? 'withdraw', $row->id])->all(),
            collect($listed->items())->map(fn ($row) => [$row->type ?? 'withdraw', $row->id])->all(),
            'the same rows, in the same order',
        );
        $this->assertSame($history->total(), $response->viewData('transactionCounts')['withdraw']);

        $html = $response->getContent();
        $subscriptions = collect($listed->items())->where('type', 'subscription');
        $withdraws = collect($listed->items())->reject(fn ($row) => $row->type === 'subscription');

        if ($subscriptions->isNotEmpty()) {
            $this->assertStringContainsString('Subscription payment from wallet', $html);
        }

        // One view link per withdraw request on the page, none for a subscription row.
        $this->assertSame($withdraws->count(), substr_count($html, 'action-btn--view'));
    }

    /** The same tab on a vendor's other sub tabs still counts their rows. */
    public function test_the_other_sub_tabs_keep_their_counts(): void
    {
        $vendor = Vendor::whereIn('id', DB::table('withdraw_requests')->select('vendor_id'))->first()
            ?? $this->markTestSkipped('needs a vendor with a withdraw request');

        $counts = $this->asAdmin()->get(route('admin.users.vendor.view', [$vendor->id, 'tab' => 'transactions', 'sub_tab' => 'cash']))
            ->assertOk()->viewData('transactionCounts');

        $this->assertSame(
            app(WithdrawRequestService::class)->getVendorWalletHistory((int) $vendor->id, ['per_page' => 1, 'page' => 1])->total(),
            $counts['withdraw'],
        );
        $this->assertArrayHasKey('cash', $counts);
        $this->assertArrayHasKey('digital', $counts);
    }

    private function asAdmin(): static
    {
        $admin = Admin::where('role_id', 1)->first() ?? $this->markTestSkipped('needs a master admin');
        $token = $admin->login_remember_token ?: Str::random(40);
        $admin->forceFill(['is_logged_in' => 1, 'login_remember_token' => $token])->save();

        return $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $token]);
    }
}
