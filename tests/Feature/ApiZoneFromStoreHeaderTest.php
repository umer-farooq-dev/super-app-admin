<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The vendor app calls the shared catalogue endpoints (`/brand`, ...) with a `storeId` header and
 * no `zoneId`. Those used to fall back to the platform's default zone, which can lack the store's
 * module and then refuse with "module unavailable". The store's own zone is used instead.
 */
class ApiZoneFromStoreHeaderTest extends TestCase
{
    public function test_brand_list_uses_the_stores_zone_when_no_zone_header_is_sent(): void
    {
        $default = Zone::where('status', 1)->where('is_default', 1)->first() ?? Zone::first();
        $defaultModules = $default ? DB::table('module_zone')->where('zone_id', $default->id)->pluck('module_id')->all() : [];

        // A store in another active zone whose module the default zone does not carry: the case
        // that was refused.
        $store = Store::withoutGlobalScopes()
            ->whereNotNull('module_id')
            ->where('zone_id', '!=', $default?->id)
            ->whereNotIn('module_id', $defaultModules)
            ->whereIn('zone_id', Zone::where('status', 1)->pluck('id'))
            ->whereExists(fn ($q) => $q->from('module_zone')->whereColumn('module_zone.zone_id', 'stores.zone_id')->whereColumn('module_zone.module_id', 'stores.module_id'))
            ->first();

        if (! $store) {
            $this->markTestSkipped('needs a store in a non-default zone whose module the default zone lacks');
        }

        $byStore = $this->getJson('/api/v1/brand?module_id='.$store->module_id, [
            'moduleId' => $store->module_id,
            'storeId' => $store->id,
        ])->assertOk();

        $byZone = $this->getJson('/api/v1/brand?module_id='.$store->module_id, [
            'moduleId' => $store->module_id,
            'zoneId' => json_encode([$store->zone_id]),
        ])->assertOk();

        $this->assertSame($byZone->json('content'), $byStore->json('content'));
    }

    public function test_a_sent_zone_header_still_wins_over_the_store(): void
    {
        $store = Store::withoutGlobalScopes()->whereNotNull('zone_id')->whereNotNull('module_id')->first();
        $other = Zone::where('status', 1)->where('id', '!=', $store?->zone_id)
            ->whereExists(fn ($q) => $q->from('module_zone')->whereColumn('module_zone.zone_id', 'zones.id')->where('module_zone.module_id', $store?->module_id))
            ->first();

        if (! $store || ! $other) {
            $this->markTestSkipped('needs a second active zone carrying the store\'s module');
        }

        $both = $this->getJson('/api/v1/brand?module_id='.$store->module_id, [
            'moduleId' => $store->module_id,
            'storeId' => $store->id,
            'zoneId' => json_encode([$other->id]),
        ])->assertOk();

        $zoneOnly = $this->getJson('/api/v1/brand?module_id='.$store->module_id, [
            'moduleId' => $store->module_id,
            'zoneId' => json_encode([$other->id]),
        ])->assertOk();

        $this->assertSame($zoneOnly->json('content'), $both->json('content'));
    }
}
