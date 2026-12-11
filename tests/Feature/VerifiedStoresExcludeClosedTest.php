<?php

namespace Tests\Feature;

use App\Services\Store\StoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `getVerifiedList()` only filtered on `verified_seller` -- a closed store (`active = 0`) still
 * showed up, unlike every sibling store listing (latest/popular/recommended/top-offer), which all
 * exclude or deprioritize closed stores. Reported from the storefront: a closed, empty rental
 * provider ranked first in "Verified Providers".
 */
class VerifiedStoresExcludeClosedTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_closed_store_is_excluded_from_the_verified_list(): void
    {
        $moduleId = DB::table('modules')->insertGetId([
            'module_name' => 'Verified test', 'module_type' => 'food', 'status' => 1, 'stores_count' => 0,
            'all_zone_service' => 1, 'slug' => 'verified-test-'.Str::random(6), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $base = (array) DB::table('stores')->where('status', 1)->first();
        unset($base['id']);
        DB::table('module_zone')->insert(['module_id' => $moduleId, 'zone_id' => $base['zone_id']]);
        $base = ['module_id' => $moduleId, 'store_business_model' => 'commission'] + $base;

        $openStore = DB::table('stores')->insertGetId(['name' => 'Open Verified', 'slug' => 'open-verified-'.Str::random(6), 'phone' => '0171'.random_int(1000000, 9999999), 'active' => 1] + $base);
        $closedStore = DB::table('stores')->insertGetId(['name' => 'Closed Verified', 'slug' => 'closed-verified-'.Str::random(6), 'phone' => '0172'.random_int(1000000, 9999999), 'active' => 0] + $base);

        foreach ([$openStore, $closedStore] as $storeId) {
            DB::table('store_configs')->updateOrInsert(['store_id' => $storeId], ['verified_seller' => 1]);
        }

        config(['module.current_module_data' => ['id' => $moduleId, 'all_zone_service' => 1]]);

        $ids = collect(app(StoreService::class)->getVerifiedList(['longitude' => 0, 'latitude' => 0])['stores'])->pluck('id');

        $this->assertTrue($ids->contains($openStore));
        $this->assertFalse($ids->contains($closedStore));
    }
}
