<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Services\Item\PharmacyItemService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PharmacyCustomerApiTest extends TestCase
{
    private array $stores = [];

    private array $itemIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $first = Store::whereHas('module', fn ($query) => $query->where('module_type', 'pharmacy'))->where('status', 1)->first();

        $this->stores = $first
            ? Store::where('module_id', $first->module_id)->where('zone_id', $first->zone_id)->where('status', 1)->limit(2)->get()->all()
            : [];
    }

    protected function tearDown(): void
    {
        foreach ($this->itemIds as $itemId) {
            app(PharmacyItemService::class)->delete($this->stores[0]->module_id, $itemId);
        }

        parent::tearDown();
    }

    private function headers(): array
    {
        if (count($this->stores) < 2) {
            $this->markTestSkipped('two active pharmacy stores in one zone must exist');
        }

        return [
            'Accept' => 'application/json',
            'moduleId' => (string) $this->stores[0]->module_id,
            'zoneId' => json_encode([$this->stores[0]->zone_id]),
        ];
    }

    private function medicine(): Item
    {
        $item = new Item;
        $item->forceFill([
            'name' => 'zz-customer-'.uniqid(),
            'module_id' => $this->stores[0]->module_id,
            'store_id' => null,
            'category_id' => DB::table('categories')->where('module_id', $this->stores[0]->module_id)->where('parent_id', 0)->where('status', 1)->value('id'),
            'price' => 25,
            'is_approved' => 1,
            'status' => 1,
            'images' => [],
            'variations' => '[]',
            'choice_options' => '[]',
            'attributes' => '[]',
            'add_ons' => '[]',
            'food_variations' => '[]',
        ])->save();

        $this->itemIds[] = $item->id;

        return $item;
    }

    private function listing(Item $item, Store $store, float $price, int $stock): PharmacyStoreItem
    {
        return PharmacyStoreItem::create([
            'item_id' => $item->id,
            'store_id' => $store->id,
            'price' => $price,
            'discount' => 0,
            'discount_type' => 'percent',
            'stock' => $stock,
            'variations' => [],
        ]);
    }

    public function test_search_shows_the_medicine_once_at_the_cheapest_in_stock_price(): void
    {
        $headers = $this->headers();
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5);
        $this->listing($item, $this->stores[1], 30, 2);

        $response = $this->withHeaders($headers)->getJson('/api/v1/items/search?name='.$item->name)->assertOk();

        $this->assertCount(1, $response->json('content.data'));
        $response->assertJsonPath('content.data.0.id', $item->id)
            ->assertJsonPath('content.data.0.price', 30)
            ->assertJsonPath('content.data.0.stock', 7);
    }

    /** Two medicines found by one search word: the shorter name ranks first on relevance alone. */
    private function sortableSearch(): array
    {
        $tag = 'zzsort'.uniqid();
        $dear = $this->medicine();
        $dear->forceFill(['name' => $tag])->save();
        $cheap = $this->medicine();
        $cheap->forceFill(['name' => $tag.' with a much longer name'])->save();

        $this->listing($dear, $this->stores[0], 50, 5);
        // Cheapest of all, but out of stock: the list shows 50, so it must sort and filter as 50.
        $this->listing($dear, $this->stores[1], 1, 0);
        $this->listing($cheap, $this->stores[0], 10, 5);

        return [$tag, $dear->id, $cheap->id];
    }

    private function searchIds(array $headers, array $query): array
    {
        return array_column($this->withHeaders($headers)->getJson('/api/v1/items/search?'.http_build_query($query))->assertOk()->json('content.data'), 'id');
    }

    public function test_list_rows_carry_the_medicine_information(): void
    {
        $headers = $this->headers();
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5);
        $form = \App\Models\MedicineForm::query()->first();
        $condition = \App\Models\CommonCondition::query()->first();
        $item->pharmacy_item_details()->forceCreate(['item_id' => $item->id, 'strength' => '250mg', 'medicine_form_id' => $form?->id, 'common_condition_id' => $condition?->id]);
        $expected = ['250mg', $form?->name, $condition?->name];
        $fields = fn (array $row) => [$row['strength'], $row['medicine_form'], $row['suitable_for']];

        $this->assertSame($expected, $fields($this->withHeaders($headers)->getJson('/api/v1/items/search?name='.$item->name)->assertOk()->json('content.data.0')));
        $this->assertSame($expected, $fields($this->withHeaders($headers)->getJson('/api/v1/get-combined-data?'.http_build_query([
            'name' => $item->name, 'data_type' => 'searched', 'list_type' => 'item', 'offset' => 1, 'limit' => 20,
        ]))->assertOk()->json('content.data.0')));

        // One pharmacy's menu overlays its store_id on the row; the fields must survive that.
        $menu = $this->withHeaders($headers)->getJson('/api/v1/store-categories/items?'.http_build_query([
            'store_id' => $this->stores[0]->id, 'offset' => 1, 'limit' => 100, 'type' => 'all',
        ]))->assertOk()->json('content.category_wise_items');
        $row = collect($menu)->flatten(1)->firstWhere('id', $item->id);
        $this->assertNotNull($row, 'the medicine should be on its pharmacy\'s menu');
        $this->assertSame($expected, $fields($row));
    }

    public function test_a_price_sort_beats_search_relevance_and_follows_the_shown_price(): void
    {
        $headers = $this->headers();
        [$tag, $dear, $cheap] = $this->sortableSearch();

        $this->assertSame([$cheap, $dear], $this->searchIds($headers, ['name' => $tag, 'filter' => 'low']));
        $this->assertSame([$dear, $cheap], $this->searchIds($headers, ['name' => $tag, 'filter' => 'high']));
        // The sort name every other module's search reads.
        $this->assertSame([$cheap, $dear], $this->searchIds($headers, ['name' => $tag, 'sort_by' => 'price_low_to_high']));
    }

    public function test_the_combined_search_follows_sort_by(): void
    {
        $headers = $this->headers();
        [$tag, $dear, $cheap] = $this->sortableSearch();
        $ids = fn (string $sort) => array_column($this->withHeaders($headers)->getJson('/api/v1/get-combined-data?'.http_build_query([
            'name' => $tag, 'data_type' => 'searched', 'list_type' => 'item', 'offset' => 1, 'limit' => 20, 'sort_by' => $sort,
        ]))->assertOk()->json('content.data'), 'id');

        $this->assertSame([$cheap, $dear], $ids('price_low_high'));
        $this->assertSame([$dear, $cheap], $ids('price_high_low'));
    }

    public function test_the_price_range_uses_the_shown_price(): void
    {
        $headers = $this->headers();
        [$tag, , $cheap] = $this->sortableSearch();

        $this->assertSame([$cheap], $this->searchIds($headers, ['name' => $tag, 'max_price' => 20]));
        $this->assertSame([$cheap], $this->searchIds($headers, ['name' => $tag, 'price_max' => 20]));
    }

    public function test_a_medicine_without_an_active_listing_in_the_zone_is_hidden(): void
    {
        $headers = $this->headers();
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5)->update(['status' => 0]);

        $this->withHeaders($headers)->getJson('/api/v1/items/search?name='.$item->name)
            ->assertOk()->assertJsonCount(0, 'content.data');
        $this->withHeaders($headers)->getJson('/api/v1/items/details/'.$item->id)->assertNotFound();
    }

    public function test_details_lists_zone_pharmacies_cheapest_first_then_by_stock(): void
    {
        $headers = $this->headers();
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 20, 0);
        $this->listing($item, $this->stores[1], 35, 4);

        $this->withHeaders($headers)->getJson('/api/v1/items/details/'.$item->id)
            ->assertOk()
            ->assertJsonPath('content.price', 35)
            ->assertJsonPath('content.store_details', null)
            ->assertJsonPath('content.stores.0.store_id', $this->stores[0]->id)
            ->assertJsonPath('content.stores.0.in_stock', false)
            ->assertJsonPath('content.stores.1.store_id', $this->stores[1]->id)
            ->assertJsonPath('content.stores.1.in_stock', true);
    }

    public function test_details_for_one_pharmacy_returns_its_listing(): void
    {
        $headers = $this->headers();
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 20, 3);
        $this->listing($item, $this->stores[1], 35, 4);

        $this->withHeaders($headers)->getJson('/api/v1/items/details/'.$item->id.'?store_id='.$this->stores[1]->id)
            ->assertOk()
            ->assertJsonPath('content.price', 35)
            ->assertJsonPath('content.stock', 4)
            ->assertJsonPath('content.store_id', $this->stores[1]->id)
            ->assertJsonPath('content.store_details.id', $this->stores[1]->id);
    }

    public function test_details_carry_the_seo_data_like_ecommerce(): void
    {
        $headers = $this->headers();
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 20, 3);
        \App\Models\ItemSeoData::create(['item_id' => $item->id, 'title' => 'Napa SEO', 'description' => 'Napa meta', 'meta_data' => ['meta_index' => 'index']]);

        foreach (['', '?store_id='.$this->stores[0]->id] as $query) {
            $this->withHeaders($headers)->getJson('/api/v1/items/details/'.$item->id.$query)
                ->assertOk()
                ->assertJsonPath('content.meta_title', 'Napa SEO')
                ->assertJsonPath('content.meta_description', 'Napa meta')
                ->assertJsonPath('content.meta_data.meta_index', 'index')
                ->assertJsonPath('content.meta_image', null);
        }
    }

    public function test_details_lists_sellable_alternatives(): void
    {
        $headers = $this->headers();
        $item = $this->medicine();
        $alternative = $this->medicine();
        $this->listing($item, $this->stores[0], 20, 3);
        $this->listing($alternative, $this->stores[1], 15, 3);
        $item->alternatives()->sync([$alternative->id]);

        $this->withHeaders($headers)->getJson('/api/v1/items/details/'.$item->id)
            ->assertOk()
            ->assertJsonPath('content.alternatives.0.id', $alternative->id)
            ->assertJsonPath('content.alternatives.0.price', 15);
    }

    public function test_an_alternative_carries_its_medicine_information(): void
    {
        $headers = $this->headers();
        $item = $this->medicine();
        $alternative = $this->medicine();
        $this->listing($item, $this->stores[0], 20, 3);
        $this->listing($alternative, $this->stores[1], 15, 3)->update(['variations' => [['type' => '10-strip', 'price' => 150, 'stock' => 3]]]);
        $form = \App\Models\MedicineForm::query()->first();
        $condition = \App\Models\CommonCondition::query()->first();
        $alternative->pharmacy_item_details()->forceCreate(['item_id' => $alternative->id, 'strength' => '500mg', 'medicine_form_id' => $form?->id, 'common_condition_id' => $condition?->id]);
        $item->alternatives()->sync([$alternative->id]);

        $row = $this->withHeaders($headers)->getJson('/api/v1/items/details/'.$item->id)->assertOk()->json('content.alternatives.0');

        $this->assertSame('500mg', $row['strength']);
        $this->assertSame($form?->name, $row['medicine_form']);
        $this->assertSame($condition?->name, $row['suitable_for']);
        $this->assertArrayHasKey('unit_type', $row);
        $this->assertSame(1, $row['has_variant']);
        $this->assertEquals([['type' => '10-strip', 'price' => 150, 'stock' => 3]], $row['variations']);
    }
}
