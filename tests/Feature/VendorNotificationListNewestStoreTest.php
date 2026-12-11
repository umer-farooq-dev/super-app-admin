<?php

namespace Tests\Feature;

use App\Models\StoreNotificationSetting;
use App\Models\Vendor;
use App\Services\Vendor\VendorSettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

// The Business notification page read the vendor's newest store of a kind; a store with no rows yet
// (rows are seeded on its first notification) made that kind's list come up empty.
class VendorNotificationListNewestStoreTest extends TestCase
{
    use DatabaseTransactions;

    public function test_service_list_is_filled_when_the_newest_service_store_has_no_rows_yet(): void
    {
        $vendor = Vendor::find(223);
        if (! $vendor) {
            $this->markTestSkipped('Vendor 223 (service stores 232 with rows, 507 without) is not in this database.');
        }

        StoreNotificationSetting::where('store_id', 507)->delete();

        $list = app(VendorSettingsService::class)->notificationList($vendor);

        $this->assertGreaterThan(0, $list->get('service')->count());
    }

    public function test_a_kind_with_no_rows_anywhere_gets_seeded(): void
    {
        $vendor = Vendor::find(223);
        if (! $vendor) {
            $this->markTestSkipped('Vendor 223 is not in this database.');
        }

        StoreNotificationSetting::whereIn('store_id', [232, 506, 507])->where('module_type', 'service')->delete();

        $list = app(VendorSettingsService::class)->notificationList($vendor);

        $this->assertGreaterThan(0, $list->get('service')->count());
    }
}
