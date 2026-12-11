<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * `stores/vendor-stores` is cached for ten minutes under the `store` tag. The verified-seller flag
 * lives on StoreConfig, whose saves did not clear that tag, so an admin's toggle showed the old
 * value until the cache ran out.
 */
class VendorStoresVerifiedCacheTest extends TestCase
{
    use DatabaseTransactions;

    public function test_toggling_verified_seller_shows_at_once_on_vendor_stores(): void
    {
        $store = Store::withoutGlobalScopes()->approved()->where('status', 1)->whereNotNull('vendor_id')->orderBy('id')->first()
            ?? $this->markTestSkipped('needs an approved active store');

        $url = '/api/v1/stores/vendor-stores?vendor_id='.$store->vendor_id;
        $headers = ['moduleId' => $store->module_id, 'zoneId' => json_encode([$store->zone_id])];
        $flag = function () use ($url, $headers, $store) {
            $row = collect($this->getJson($url, $headers)->assertOk()->json('content.stores'))->firstWhere('id', $store->id);

            return $row['verified_seller'] ?? null;
        };

        Helpers::toggle_verified_seller($store, 0);
        $before = $flag();

        if ($before === null) {
            $this->markTestSkipped('the store is not listed for its own zone and module today');
        }

        $this->assertSame(0, $before);

        // Cached now; the toggle must reach the next read all the same.
        Helpers::toggle_verified_seller($store, 1);
        $this->assertSame(1, $flag());

        Helpers::toggle_verified_seller($store, 0);
        $this->assertSame(0, $flag());
    }
}
