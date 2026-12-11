<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\Item;
use App\Models\Store;
use App\Models\PharmacyStoreItem;
use App\Services\Item\PharmacyItemService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PharmacyCatalogPagesTest extends TestCase
{
    private ?int $moduleId = null;

    private ?Item $item = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moduleId = DB::table('modules')->where('module_type', 'pharmacy')->orderBy('id')->value('id');
    }

    protected function tearDown(): void
    {
        if ($this->item) {
            app(PharmacyItemService::class)->delete($this->moduleId, $this->item->id);
        }

        parent::tearDown();
    }

    private function actor()
    {
        $admin = Admin::find(1);

        if (! $admin || ! $this->moduleId) {
            $this->markTestSkipped('admin id 1 and a pharmacy module must exist');
        }

        return $this->actingAs($admin, 'admin')->withSession([
            'login_remember_token' => $admin->login_remember_token,
            'current_module' => $this->moduleId,
        ]);
    }

    private function makeItem(array $attributes = []): Item
    {
        $item = new Item;
        $item->forceFill(array_merge([
            'name' => 'zz-catalog-'.uniqid(),
            'module_id' => $this->moduleId,
            'store_id' => null,
            'category_id' => DB::table('categories')->where('module_id', $this->moduleId)->value('id'),
            'price' => 25,
            'is_approved' => 1,
            'status' => 1,
            'images' => [],
            'variations' => '[]',
            'choice_options' => '[]',
            'attributes' => '[]',
            'add_ons' => '[]',
            'food_variations' => '[]',
        ], $attributes))->save();

        return $this->item = $item;
    }

    private function storeId(): int
    {
        $storeId = Store::where('module_id', $this->moduleId)->value('id');

        if (! $storeId) {
            $this->markTestSkipped('a pharmacy store must exist');
        }

        return $storeId;
    }

    public function test_old_urls_serve_the_pharmacy_pages(): void
    {
        $this->actor()->get('admin/report/stock-report')->assertStatus(200)->assertSee('pharmacy-stock-modal', false);
        $this->actor()->get('admin/item/product-gallery')->assertStatus(200)->assertSee('pharmacy-sort-link', false);
    }

    public function test_low_stock_lists_store_items_and_updates_variant_stock(): void
    {
        $item = $this->makeItem();
        $storeItem = PharmacyStoreItem::create([
            'item_id' => $item->id,
            'store_id' => $this->storeId(),
            'price' => 30,
            'stock' => 0,
            'variations' => [['type' => '10strip', 'price' => 25, 'stock' => 0], ['type' => '20strip', 'price' => 45, 'stock' => 0]],
        ]);

        $this->actor()->get('admin/report/stock-report?search='.$item->name)
            ->assertStatus(200)
            ->assertSee($item->name);

        $view = $this->actor()->getJson('admin/item/get-stock?id='.$storeItem->id)->assertStatus(200)->json('view');
        $this->assertStringContainsString('variation_stock[20strip]', $view);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/stock-update', ['product_id' => $storeItem->id, 'variation_stock' => ['10strip' => 5, '20strip' => 7]])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $storeItem->refresh();
        $this->assertSame(12, $storeItem->stock);
        $this->assertSame(7, $storeItem->variations[1]['stock']);

        $this->actor()->get('admin/transactions/report/stock-wise-report-search?type=csv')->assertStatus(200)->assertDownload('LowStockList.csv');
    }

    public function test_details_page_lists_stores_and_a_store_can_be_removed(): void
    {
        $item = $this->makeItem();
        $storeId = $this->storeId();
        $storeItem = PharmacyStoreItem::create(['item_id' => $item->id, 'store_id' => $storeId, 'price' => 30, 'discount' => 10, 'stock' => 8]);

        $this->actor()->get('admin/item/list')->assertStatus(200)
            ->assertSee(route('admin.item.view', [$item->id]), false)
            ->assertSee('datatableFilterSidebar', false);

        $this->actor()->get('admin/item/view/'.$item->id)->assertStatus(200)
            ->assertSee($item->name)
            ->assertSee('pharmacy-store-item-delete-'.$storeItem->id, false);

        $this->actor()->get('admin/item/view/'.$item->id.'?sort=price&direction=asc')->assertStatus(200)->assertSee('sorting_asc', false);

        $export = $this->actor()->get('admin/pharmacy-item/store-item/export/'.$item->id.'/csv')->assertStatus(200)->assertDownload('ItemStores.csv');
        $csv = file_get_contents($export->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString($item->name, $csv);
        $this->assertStringContainsString('Short Description', $csv);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson('admin/pharmacy-item/store-item/delete/'.$storeItem->id, ['_method' => 'delete'])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $this->assertNull(PharmacyStoreItem::find($storeItem->id));
    }

    public function test_store_drawer_adds_and_edits_a_store_with_variants(): void
    {
        $item = $this->makeItem(['variations' => json_encode([['type' => '10strip', 'price' => 25, 'stock' => 0], ['type' => '20strip', 'price' => 45, 'stock' => 0]])]);
        $storeId = $this->storeId();

        $view = $this->actor()->getJson('admin/pharmacy-item/store-item/create/'.$item->id)->assertStatus(200)->json('view');
        $this->assertStringContainsString('variants[20strip][enabled]', $view);
        $this->assertStringContainsString('pharmacy-store-select', $view);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/pharmacy-item/store-item/store/'.$item->id, ['store_id' => $storeId, 'discount' => 0, 'discount_type' => 'percent'])
            ->assertStatus(422);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/pharmacy-item/store-item/store/'.$item->id, ['store_id' => $storeId, 'price' => 30, 'stock' => 6, 'discount' => 0, 'discount_type' => 'percent'])
            ->assertStatus(200);
        $plain = PharmacyStoreItem::where('item_id', $item->id)->where('store_id', $storeId)->firstOrFail();
        $this->assertSame([30.0, 6, []], [$plain->price, $plain->stock, $plain->variations]);
        $plain->delete();

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/pharmacy-item/store-item/store/'.$item->id, [
                'store_id' => $storeId,
                'discount' => 5,
                'discount_type' => 'percent',
                'maximum_cart_quantity' => 3,
                'variants' => [
                    '10strip' => ['enabled' => 1, 'price' => 24, 'stock' => 10],
                    '20strip' => ['enabled' => 0, 'price' => 44, 'stock' => 4],
                ],
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $storeItem = PharmacyStoreItem::where('item_id', $item->id)->where('store_id', $storeId)->firstOrFail();
        $this->assertEquals([['type' => '10strip', 'price' => 24, 'stock' => 10]], $storeItem->variations);
        $this->assertSame(10, $storeItem->stock);
        $this->assertSame(24.0, $storeItem->price);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/pharmacy-item/store-item/store/'.$item->id, [
                'store_id' => $storeId, 'discount' => 0, 'discount_type' => 'percent',
                'variants' => ['10strip' => ['enabled' => 1, 'price' => 24, 'stock' => 1]],
            ])
            ->assertStatus(422);

        $edit = $this->actor()->getJson('admin/pharmacy-item/store-item/edit/'.$storeItem->id)->assertStatus(200)->json('view');
        $this->assertStringContainsString('Edit Item', $edit);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/pharmacy-item/store-item/update/'.$storeItem->id, [
                'discount' => 2,
                'discount_type' => 'amount',
                'variants' => [
                    '10strip' => ['enabled' => 1, 'price' => 24, 'stock' => 10],
                    '20strip' => ['enabled' => 1, 'price' => 40, 'stock' => 5],
                ],
            ])
            ->assertStatus(200);

        $storeItem->refresh();
        $this->assertSame(15, $storeItem->stock);
        $this->assertCount(2, $storeItem->variations);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/pharmacy-item/store-item/update/'.$storeItem->id, [
                'discount' => 30,
                'discount_type' => 'amount',
                'variants' => ['10strip' => ['enabled' => 1, 'price' => 24, 'stock' => 10]],
            ])
            ->assertStatus(422);
    }

    public function test_store_category_is_required_when_the_store_has_categories(): void
    {
        if (! Helpers::storeCategoryStatus()) {
            $this->markTestSkipped('store categories must be on');
        }

        $item = $this->makeItem();
        $storeId = $this->storeId();
        $categoryId = DB::table('store_categories')->insertGetId([
            'store_id' => $storeId, 'module_id' => $this->moduleId, 'name' => 'zz-cat-'.uniqid(), 'slug' => 'zz-cat-'.uniqid(),
            'priority' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        \Closure::bind(fn () => \App\Services\Store\StoreCategoryService::$existsMemo = [], null, \App\Services\Store\StoreCategoryService::class)();

        try {
            $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
                ->post('admin/pharmacy-item/store-item/store/'.$item->id, ['store_id' => $storeId, 'price' => 10, 'discount' => 0, 'discount_type' => 'percent'])
                ->assertStatus(422);

            $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
                ->post('admin/pharmacy-item/store-item/store/'.$item->id, ['store_id' => $storeId, 'store_category_id' => $categoryId, 'price' => 10, 'discount' => 0, 'discount_type' => 'percent'])
                ->assertStatus(200);

            $storeItem = PharmacyStoreItem::where('item_id', $item->id)->firstOrFail();
            $this->assertSame($categoryId, $storeItem->store_category_id);

            $edit = $this->actor()->getJson('admin/pharmacy-item/store-item/edit/'.$storeItem->id)->json('view');
            $this->assertStringContainsString('value="'.$categoryId.'" selected', $edit);
        } finally {
            PharmacyStoreItem::where('item_id', $item->id)->delete();
            DB::table('store_categories')->where('id', $categoryId)->delete();
            \Closure::bind(fn () => \App\Services\Store\StoreCategoryService::$existsMemo = [], null, \App\Services\Store\StoreCategoryService::class)();
        }
    }

    public function test_requests_can_be_approved_and_denied(): void
    {
        if (! Helpers::get_business_settings('product_approval')) {
            $this->markTestSkipped('product approval must be on');
        }

        $item = $this->makeItem(['is_approved' => 0]);
        DB::table('pharmacy_item_details')->insert(['item_id' => $item->id, 'created_at' => now(), 'updated_at' => now()]);
        PharmacyStoreItem::create(['item_id' => $item->id, 'store_id' => $this->storeId(), 'price' => 30, 'stock' => 3]);

        $this->actor()->get('admin/item/new/item/list')->assertStatus(200)->assertSee($item->name);

        config(['module.current_module_type' => 'pharmacy']);
        \App\Services\Admin\AdminSidebarCountService::flush($this->moduleId);
        $this->assertSame(
            app(PharmacyItemService::class)->countPending($this->moduleId),
            \App\Services\Admin\AdminSidebarCountService::get($this->moduleId, false)['count_new_items']
        );
        $this->actor()->get('admin/item/list')->assertDontSee($item->name);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->get('admin/item/product_denied?id='.$item->id.'&note=Missing+strength')
            ->assertStatus(200);
        $this->assertSame(1, (int) $item->fresh()->pharmacy_item_details->is_rejected);
        $this->actor()->get('admin/item/new/item/list?approval=rejected')->assertSee('Missing strength');

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->get('admin/item/approved?id='.$item->id)
            ->assertStatus(200);
        $item->refresh();
        $this->assertSame(1, (int) $item->is_approved);
        $this->assertSame(0, (int) $item->pharmacy_item_details->is_rejected);
        $this->assertNull($item->pharmacy_item_details->note);
    }
}
