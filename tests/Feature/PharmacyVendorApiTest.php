<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Store;
use App\Models\PharmacyStoreItem;
use App\Models\Vendor;
use App\Services\Item\PharmacyItemService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PharmacyVendorApiTest extends TestCase
{
    private ?Store $store = null;

    private array $itemIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::whereHas('module', fn ($query) => $query->where('module_type', 'pharmacy'))
            ->whereHas('vendor', fn ($query) => $query->whereNotNull('auth_token'))
            ->first();
    }

    protected function tearDown(): void
    {
        foreach ($this->itemIds as $itemId) {
            app(PharmacyItemService::class)->delete($this->store->module_id, $itemId);
        }

        parent::tearDown();
    }

    private function headers(): array
    {
        if (! $this->store) {
            $this->markTestSkipped('a pharmacy store with a tokened vendor must exist');
        }

        return [
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.Vendor::find($this->store->vendor_id)->auth_token,
            'vendorType' => 'owner',
            'storeId' => (string) $this->store->id,
            'moduleId' => (string) $this->store->module_id,
            'zoneId' => json_encode([$this->store->zone_id]),
        ];
    }

    private function approvedItem(): Item
    {
        $item = new Item;
        $item->forceFill([
            'name' => 'zz-api-'.uniqid(),
            'module_id' => $this->store->module_id,
            'store_id' => null,
            'category_id' => DB::table('categories')->where('module_id', $this->store->module_id)->value('id'),
            'price' => 25,
            'is_approved' => 1,
            'status' => 1,
            'images' => [],
            'variations' => json_encode([['type' => '10strip', 'price' => 25, 'stock' => 0]]),
            'choice_options' => '[]',
            'attributes' => '[]',
            'add_ons' => '[]',
            'food_variations' => '[]',
        ])->save();

        $this->itemIds[] = $item->id;

        return $item;
    }

    public function test_gallery_add_list_details_update_stock_status_and_remove(): void
    {
        $headers = $this->headers();
        $item = $this->approvedItem();

        $this->withHeaders($headers)->getJson('/api/v1/vendor/item/gallery?name='.$item->name)
            ->assertOk()->assertJsonPath('content.data.0.id', $item->id);
        $this->withHeaders($headers)->getJson('/api/v1/vendor/item/details/'.$item->id)
            ->assertOk()->assertJsonPath('content.variations.0.type', '10strip');

        $this->withHeaders($headers)->postJson('/api/v1/vendor/item/store', ['item_id' => $item->id, 'product_gellary' => 1, 'discount' => 0])
            ->assertStatus(422)->assertJsonStructure(['errors' => [['code', 'message']]]);

        $this->withHeaders($headers)->postJson('/api/v1/vendor/item/store', [
            'item_id' => $item->id,
            'product_gellary' => 1,
            'discount' => 5,
            'discount_type' => 'percent',
            'price_10strip' => 24,
            'stock_10strip' => 7,
        ])->assertStatus(201);

        $storeItem = PharmacyStoreItem::where('item_id', $item->id)->where('store_id', $this->store->id)->firstOrFail();
        $this->assertSame(7, $storeItem->stock);

        $this->withHeaders($headers)->getJson('/api/v1/vendor/get-items-list?search='.$item->name)
            ->assertOk()->assertJsonPath('content.data.0.id', $item->id)->assertJsonPath('content.data.0.stock', 7);
        $this->withHeaders($headers)->getJson('/api/v1/vendor/item/details/'.$item->id)
            ->assertOk()->assertJsonPath('content.price', 24.0)->assertJsonPath('content.store_id', $this->store->id);

        $this->withHeaders($headers)->putJson('/api/v1/vendor/item/update', ['id' => $item->id, 'discount' => 0, 'discount_type' => 'percent', 'price_10strip' => 22, 'stock_10strip' => 5])
            ->assertOk();
        $this->assertSame(22.0, $storeItem->fresh()->price);

        $this->withHeaders($headers)->putJson('/api/v1/vendor/item/stock-update', ['product_id' => $item->id, 'current_stock' => 0, 'type' => ['10strip'], 'stock_0_10strip' => 3])
            ->assertOk();
        $this->assertSame(3, $storeItem->fresh()->stock);

        $this->withHeaders($headers)->getJson('/api/v1/vendor/item/status?id='.$item->id.'&status=0')->assertOk();
        $this->assertFalse($storeItem->fresh()->status);

        $this->withHeaders($headers)->getJson('/api/v1/vendor/item/stock-limit-list')->assertOk();
        $this->withHeaders($headers)->deleteJson('/api/v1/vendor/item/delete', ['id' => $item->id])->assertOk();
        $this->assertNull(PharmacyStoreItem::find($storeItem->id));
        $this->assertNotNull(Item::storelessQuery()->find($item->id));
    }

    public function test_item_request_create_list_view_and_resubmit_through_old_endpoints(): void
    {
        $headers = $this->headers();
        $name = 'zz-api-request-'.uniqid();

        $this->withHeaders($headers)->post('/api/v1/vendor/item/store', [
            'translations' => json_encode([
                ['locale' => 'en', 'key' => 'name', 'value' => $name],
                ['locale' => 'en', 'key' => 'short_description', 'value' => 'Pain relief'],
                ['locale' => 'en', 'key' => 'description', 'value' => 'Long text'],
            ]),
            'category_id' => DB::table('categories')->where('module_id', $this->store->module_id)->where('parent_id', 0)->value('id'),
            'strength' => '500 mg',
            'price' => 20,
            'current_stock' => 12,
            'image' => UploadedFile::fake()->image('thumb.png'),
        ])->assertStatus(201);

        $item = Item::storelessQuery()->where('name', $name)->firstOrFail();
        $this->itemIds[] = $item->id;
        $this->assertSame(12, PharmacyStoreItem::where('item_id', $item->id)->value('stock'));
        $this->assertSame('Pain relief', $item->getRawOriginal('short_description'));

        $this->withHeaders($headers)->post('/api/v1/vendor/item/store', ['translations' => '[]'])
            ->assertStatus(422)->assertJsonPath('identical_code', 'unprocessable_entity_422');

        $this->assertSame(0, (int) $item->is_approved);

        $this->withHeaders($headers)->getJson('/api/v1/vendor/item/pending/item/list')
            ->assertOk()->assertJsonPath('content.data.0.id', $item->id);
        $this->withHeaders($headers)->getJson('/api/v1/vendor/item/requested/item/view/'.$item->id)
            ->assertOk()->assertJsonPath('content.stock', 12)->assertJsonPath('content.strength', '500 mg');

        app(PharmacyItemService::class)->deny($this->store->module_id, $item->id, 'Fix strength');
        $this->withHeaders($headers)->getJson('/api/v1/vendor/item/pending/item/list?status=rejected')
            ->assertOk()->assertJsonPath('content.data.0.note', 'Fix strength');

        $this->withHeaders($headers)->put('/api/v1/vendor/item/update', [
            'id' => $item->id,
            'translations' => json_encode([
                ['locale' => 'en', 'key' => 'name', 'value' => $name],
                ['locale' => 'en', 'key' => 'short_description', 'value' => 'Pain relief'],
            ]),
            'category_id' => $item->category_id,
            'strength' => '650 mg',
            'price' => 22,
            'current_stock' => 5,
        ])->assertOk();

        $this->assertSame('650 mg', $item->fresh()->pharmacy_item_details->strength);
        $this->assertSame(0, (int) $item->fresh()->pharmacy_item_details->is_rejected);
    }

    public function test_a_variant_type_with_a_dot_is_priced_by_its_underscore_key(): void
    {
        $headers = $this->headers();
        $item = $this->approvedItem();
        $item->forceFill(['variations' => json_encode([['type' => '2.5mg', 'price' => 10, 'stock' => 0]])])->save();

        $this->withHeaders($headers)->postJson('/api/v1/vendor/item/store', [
            'item_id' => $item->id, 'product_gellary' => 1, 'discount' => 0, 'price_2_5mg' => 9, 'stock_2_5mg' => 4,
        ])->assertStatus(201);

        $storeItem = PharmacyStoreItem::where('item_id', $item->id)->where('store_id', $this->store->id)->firstOrFail();
        $this->assertEquals([['type' => '2.5mg', 'price' => 9, 'stock' => 4]], $storeItem->variations);
        $this->assertSame(4, $storeItem->stock);
    }

    public function test_non_pharmacy_stores_keep_the_old_item_endpoints(): void
    {
        $store = Store::whereHas('module', fn ($query) => $query->where('module_type', 'grocery'))
            ->whereHas('vendor', fn ($query) => $query->whereNotNull('auth_token'))->first();

        if (! $store) {
            $this->markTestSkipped('a grocery store with a tokened vendor must exist');
        }

        $this->withHeaders([
            'Accept' => 'application/json',
            'Authorization' => 'Bearer '.Vendor::find($store->vendor_id)->auth_token,
            'vendorType' => 'owner',
            'storeId' => (string) $store->id,
            'moduleId' => (string) $store->module_id,
            'zoneId' => json_encode([$store->zone_id]),
        ])->getJson('/api/v1/vendor/item/gallery')->assertStatus(403)->assertJsonPath('errors.0.code', 'pharmacy-only');
    }
}
