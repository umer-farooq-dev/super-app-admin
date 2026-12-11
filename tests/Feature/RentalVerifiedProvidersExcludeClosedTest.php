<?php

namespace Tests\Feature;

use App\Services\Store\StoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * `getProviderVerifiedList()` (GET /api/v1/rental/provider/verified) filtered only on
 * `verified_seller`, so a provider temporarily closed by its vendor (`stores.active = 0`) still
 * showed up -- unlike `StoreService::getVerifiedList()`, its non-Rental sibling, which already
 * excludes closed stores.
 */
class RentalVerifiedProvidersExcludeClosedTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        DB::table('business_settings')->updateOrInsert(['key' => 'verified_seller_badge'], ['value' => 1]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
    }

    public function test_a_temporarily_closed_provider_is_excluded_from_the_verified_list(): void
    {
        DB::table('module_zone')->updateOrInsert(['module_id' => $this->moduleId, 'zone_id' => $this->zoneId]);
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], ['verified_seller' => 1]);

        $closedStore = (array) DB::table('stores')->where('id', $this->storeId)->first();
        unset($closedStore['id']);
        $closedStore['active'] = 0;
        $closedStore['name'] = 'Closed Verified Provider';
        $closedStore['phone'] = '0171'.random_int(1000000, 9999999);
        $closedStoreId = DB::table('stores')->insertGetId($closedStore);
        DB::table('store_configs')->updateOrInsert(['store_id' => $closedStoreId], ['verified_seller' => 1]);

        config(['module.current_module_data' => ['id' => $this->moduleId, 'all_zone_service' => 1]]);

        $ids = collect(app(StoreService::class)->getProviderVerifiedList(['longitude' => $this->lng, 'latitude' => $this->lat])['stores'])->pluck('id');

        $this->assertTrue($ids->contains($this->storeId));
        $this->assertFalse($ids->contains($closedStoreId));
    }
}
