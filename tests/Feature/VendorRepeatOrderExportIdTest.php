<?php

namespace Tests\Feature;

use App\Exports\OrderExport;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/**
 * The vendor's Repeat order export printed each row's plain database id, so a series showed up as
 * unrelated numbers instead of the ids the panel uses: 103338 for the series, 103338-A for its
 * first delivery. The export now prints the repeat id, falling back to the plain id for orders that
 * have none. Runs in a transaction; the series is copied from an existing order row.
 */
class VendorRepeatOrderExportIdTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_repeat_export_prints_the_repeat_ids(): void
    {
        $row = DB::table('orders')->whereNotNull('store_id')->whereNull('repeat_type')->where('is_guest', 0)
            ->whereIn('store_id', Store::withoutGlobalScopes()->where('status', 1)->whereHas('vendor')->pluck('id'))
            ->orderByDesc('id')->first() ?? $this->markTestSkipped('needs an order of an active store');

        $store = Store::withoutGlobalScopes()->find($row->store_id);
        $vendor = Vendor::find($store->vendor_id);
        $copy = fn (array $overrides) => DB::table('orders')->insertGetId(array_merge((array) $row, ['id' => null, 'display_id' => null], $overrides));

        $rootId = $copy(['repeat_type' => 'weekly', 'parent_order_id' => null, 'order_status' => 'confirmed']);
        $childId = $copy(['repeat_type' => 'weekly', 'parent_order_id' => $rootId, 'order_status' => 'pending', 'schedule_at' => now()->addDay()]);
        DB::table('orders')->where('id', $rootId)->update(['display_id' => (string) $rootId]);
        DB::table('orders')->where('id', $childId)->update(['display_id' => $rootId.'-A']);

        Excel::fake();

        $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => $store->id])
            ->get(route('vendor.order.export', ['file_type' => 'excel', 'status' => 'repeat', 'type' => 'all']))
            ->assertOk();

        Excel::assertDownloaded('Orders.xlsx', function (OrderExport $export) use ($rootId, $childId) {
            $html = $export->view()->render();

            $this->assertStringContainsString('<td>'.$rootId.'-A</td>', $html, 'the delivery carries its series id');
            $this->assertStringNotContainsString('<td>'.$childId.'</td>', $html, 'not its plain database id');

            return true;
        });
    }
}
