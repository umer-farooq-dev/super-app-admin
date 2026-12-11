<?php

namespace Tests\Feature;

use App\Models\Module;
use App\Models\Store;
use App\Services\Store\StoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `GET api/v1/stores/search` must only return stores from the customer's zones unless the module
 * serves every zone. The zone filter in StoreService::buildSearchQuery() used to sit after an
 * early return, so search answered with stores from zones that cannot serve the customer.
 */
class StoreSearchZoneScopeTest extends TestCase
{
    use DatabaseTransactions;

    private Store $store;

    private Module $module;

    private int $otherZoneId;

    private string $keyword;

    protected function setUp(): void
    {
        parent::setUp();

        $candidates = Store::query()->active()->weekday()
            ->whereNotNull('zone_id')->whereNotNull('module_id')
            ->orderBy('id')->limit(50)->get(['id', 'zone_id', 'module_id']);

        foreach ($candidates as $store) {
            $module = Module::query()->where('status', 1)->find($store->module_id);
            if (! $module) {
                continue;
            }

            $zoneIds = DB::table('module_zone')->where('module_id', $module->id)->pluck('zone_id')->all();
            if (! in_array($store->zone_id, $zoneIds) || count($zoneIds) < 2) {
                continue;
            }

            $this->store = $store;
            $this->module = $module;
            $this->otherZoneId = (int) collect($zoneIds)->first(fn ($id) => (int) $id !== (int) $store->zone_id);
            break;
        }

        if (! isset($this->store)) {
            $this->markTestSkipped('Needs an active store in a module served by at least two zones.');
        }

        $this->keyword = 'zzsearchzone'.Str::lower(Str::random(8));
        DB::table('stores')->where('id', $this->store->id)->update(['name' => $this->keyword]);
    }

    public function test_search_finds_the_store_in_its_own_zone(): void
    {
        $this->assertContains($this->store->id, $this->searchIds([$this->store->zone_id], false));
    }

    public function test_search_hides_a_store_from_another_zone(): void
    {
        $this->assertNotContains($this->store->id, $this->searchIds([$this->otherZoneId], false));
    }

    public function test_all_zone_service_module_ignores_the_zone(): void
    {
        $this->assertContains($this->store->id, $this->searchIds([$this->otherZoneId], true));
    }

    /**
     * The category list carried the same dead zone filter. A category the store sells must find
     * it from its own zone and not from another one.
     */
    public function test_category_store_list_is_scoped_to_the_zone(): void
    {
        $categoryId = DB::table('items')->where('store_id', $this->store->id)->whereNotNull('category_id')->value('category_id');
        if (! $categoryId) {
            $this->markTestSkipped('The fixture store sells nothing with a category.');
        }

        $this->useModule(false);
        $list = fn (int $zoneId) => collect(app(StoreService::class)->getStoresForCategories(
            [$categoryId], json_encode([$zoneId]), 100, 1, 'all'
        )['stores'])->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->assertContains($this->store->id, $list($this->store->zone_id));
        $this->assertNotContains($this->store->id, $list($this->otherZoneId));
    }

    /**
     * The discounted list carried the same dead zone filter. Whatever it returns for a zone must
     * belong to that zone.
     */
    public function test_discounted_store_list_is_scoped_to_the_zone(): void
    {
        $this->useModule(false);

        foreach ([$this->store->zone_id, $this->otherZoneId] as $zoneId) {
            $result = app(StoreService::class)->getDiscountedList(['zone_id' => json_encode([$zoneId])], ['limit' => 100, 'offset' => 1]);
            $ids = collect($result['stores'] ?? $result['data'] ?? [])->pluck('id')->all();
            $zones = DB::table('stores')->whereIn('id', $ids)->distinct()->pluck('zone_id')->map(fn ($id) => (int) $id)->all();

            $this->assertEmpty(array_diff($zones, [(int) $zoneId]), "Discounted stores from other zones leaked into zone {$zoneId}.");
        }
    }

    private function searchIds(array $zoneIds, bool $allZoneService): array
    {
        $this->useModule($allZoneService);

        $result = app(StoreService::class)->searchList(
            ['name' => $this->keyword, 'zone_id' => json_encode($zoneIds)],
            ['limit' => 50, 'offset' => 1]
        );

        return collect($result['stores'] ?? $result['data'] ?? [])->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function useModule(bool $allZoneService): void
    {
        $module = clone $this->module;
        $module->all_zone_service = $allZoneService ? 1 : 0;
        Config::set('module.current_module_data', $module);
    }
}
