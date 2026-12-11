<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A store under review that never got a plan is put on commission and can open its item pages. */
class VendorNoPlanPendingStoreTest extends TestCase
{
    use DatabaseTransactions;

    private const PLAN_ERROR = 'Please chose a business plan to continue your services';

    protected function tearDown(): void
    {
        StoreContext::forget();
        parent::tearDown();
    }

    /** A no-plan store of an active vendor, with the given approval for the test. */
    private function noPlanStore(string $approval): int
    {
        $id = DB::table('stores as s')->join('vendors as v', 'v.id', '=', 's.vendor_id')
            ->where('s.store_business_model', 'none')->where('v.status', 1)->value('s.id');

        if (! $id) {
            $this->markTestSkipped('no no-plan store of an active vendor');
        }

        DB::table('stores')->where('id', $id)->update(['approval_status' => $approval]);

        return (int) $id;
    }

    /** Opens the add-item page as the store's owner; returns the last toast message. */
    private function openAddItem(int $storeId): ?string
    {
        $vendor = Vendor::find(DB::table('stores')->where('id', $storeId)->value('vendor_id'));
        $vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        StoreContext::forget();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            StoreContext::SESSION_KEY => $storeId,
        ])->get('vendor-panel/item/add-new');

        $toasts = session('toastr::messages');

        return $toasts ? end($toasts)['message'] : null;
    }

    public function test_a_pending_store_without_a_plan_goes_on_commission_and_opens_add_item(): void
    {
        $id = $this->noPlanStore(Store::APPROVAL_PENDING);

        $this->assertNotSame(self::PLAN_ERROR, $this->openAddItem($id));
        $this->assertSame('commission', DB::table('stores')->where('id', $id)->value('store_business_model'));
    }

    public function test_an_approved_store_without_a_plan_is_still_asked_to_choose_one(): void
    {
        $id = $this->noPlanStore(Store::APPROVAL_APPROVED);

        $this->assertSame(self::PLAN_ERROR, $this->openAddItem($id));
        $this->assertSame('none', DB::table('stores')->where('id', $id)->value('store_business_model'));
    }
}
