<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Store;
use App\Services\Item\ItemService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `GET /items/suggested` for a Service provider used to answer with `items` rows saved under it --
 * stray rows customers saw as "services that are not the provider's" -- and ignored
 * `recommended=1` everywhere (the service read a misspelt filter key). A Rental or Service
 * provider can no longer create such rows.
 */
class ItemSuggestedProviderTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_service_provider_gets_its_services_not_item_rows(): void
    {
        if (! addon_published_status('Service')) {
            $this->markTestSkipped('the Service addon is not published');
        }

        // A provider the Service module itself lists services for.
        [$store, $expected] = $this->firstListed(
            Store::withoutGlobalScopes()->approved()->withModuleType('service')->where('status', 1)->orderBy('id')->limit(30)->get(),
            fn (Store $store) => '/api/v1/service/suggested?store_id='.$store->id.'&offset=1&limit=50',
            'content.services',
        );

        // A stray item row under the provider, as on the test server.
        $template = Item::withoutGlobalScopes()->orderBy('id')->first() ?? $this->markTestSkipped('needs an item to copy');
        $stray = $template->replicate(['slug']);
        $stray->slug = 'stray-'.uniqid();
        $stray->store_id = $store->id;
        $stray->module_id = $store->module_id;
        $stray->status = 1;
        $stray->is_approved = 1;
        $stray->save();

        $response = $this->getJson('/api/v1/items/suggested?store_id='.$store->id.'&offset=1&limit=50&type=service', $this->headers($store))
            ->assertOk();

        $this->assertSame(collect($expected)->pluck('id')->all(), collect($response->json('content.data'))->pluck('id')->all(),
            'the same services as service/suggested, and no item row');
        $this->assertEmpty(array_diff(
            collect($response->json('content.data'))->pluck('id')->all(),
            DB::table('services')->where('store_id', $store->id)->pluck('id')->all(),
        ), 'every row is one of this provider\'s services');
        $this->assertSame(count($expected), $response->json('content.pagination.total'));
    }

    public function test_recommended_one_lists_recommended_items_only(): void
    {
        $candidates = Store::withoutGlobalScopes()->approved()->where('status', 1)
            ->whereHas('module', fn ($module) => $module->whereNotIn('module_type', ['rental', 'service', 'pharmacy']))
            ->whereIn('id', Item::withoutGlobalScopes()->select('store_id')->groupBy('store_id')->havingRaw('COUNT(*) >= 2'))
            ->orderBy('id')->limit(30)->get();

        [$store, $rows] = $this->firstListed($candidates, fn (Store $store) => '/api/v1/items/suggested?store_id='.$store->id.'&offset=1&limit=100', 'content.data', 2);

        // One listed item recommended, the rest not.
        $ids = collect($rows)->pluck('id');
        Item::withoutGlobalScopes()->whereIn('id', $ids)->update(['recommended' => 0]);
        Item::withoutGlobalScopes()->whereKey($ids->first())->update(['recommended' => 1]);

        $listed = $this->getJson('/api/v1/items/suggested?store_id='.$store->id.'&offset=1&limit=100&recommended=1', $this->headers($store))
            ->assertOk()->json('content.data');

        $this->assertSame([$ids->first()], collect($listed)->pluck('id')->all());
    }

    /** The first store whose list at $url has at least $min rows, with those rows. */
    private function firstListed(iterable $stores, \Closure $url, string $path, int $min = 1): array
    {
        foreach ($stores as $store) {
            $rows = $this->getJson($url($store), $this->headers($store))->json($path) ?? [];

            if (count($rows) >= $min) {
                return [$store, $rows];
            }
        }

        $this->markTestSkipped("needs a store that lists at least {$min} rows today");
    }

    private function headers(Store $store): array
    {
        return ['moduleId' => $store->module_id, 'zoneId' => json_encode([$store->zone_id])];
    }

    public function test_a_rental_or_service_provider_cannot_create_an_item(): void
    {
        $tested = 0;

        foreach (['rental' => 'Rental', 'service' => 'Service'] as $type => $addon) {
            $store = addon_published_status($addon)
                ? Store::withoutGlobalScopes()->withModuleType($type)->orderBy('id')->first()
                : null;

            if (! $store) {
                continue;
            }

            $before = Item::withoutGlobalScopes()->where('store_id', $store->id)->count();
            $result = app(ItemService::class)->createForStore(['translations' => [['value' => 'Stray']]], $store);

            $this->assertSame(403, $result['status_code'] ?? null, "a {$type} provider is refused");
            $this->assertSame($before, Item::withoutGlobalScopes()->where('store_id', $store->id)->count());
            $tested++;
        }

        if (! $tested) {
            $this->markTestSkipped('needs a Rental or Service provider');
        }
    }
}
