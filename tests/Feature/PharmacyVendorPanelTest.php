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

class PharmacyVendorPanelTest extends TestCase
{
    private ?Store $store = null;

    private array $itemIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::whereHas('module', fn ($query) => $query->where('module_type', 'pharmacy'))
            ->where('status', 1)->first();
    }

    protected function tearDown(): void
    {
        foreach ($this->itemIds as $itemId) {
            app(PharmacyItemService::class)->delete($this->store->module_id, $itemId);
        }

        parent::tearDown();
    }

    private function vendor()
    {
        $vendor = $this->store ? Vendor::find($this->store->vendor_id) : null;

        if (! $vendor) {
            $this->markTestSkipped('an active pharmacy store with a vendor must exist');
        }

        return $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            'vendor_store_id' => $this->store->id,
        ]);
    }

    public function test_the_vendor_item_form_reaches_the_shared_ai_endpoints(): void
    {
        $query = '?requestType=vendor&module_type=pharmacy&store_id='.($this->store?->id ?? 0);

        // No name: the endpoint's own validation answers, so no AI call is made. Before the
        // `shared` flag the admin/* guard redirected the vendor and the form showed
        // "An unexpected error occurred.".
        $this->vendor()->getJson('/admin/product/title-auto-fill'.$query)
            ->assertStatus(422)->assertJsonValidationErrors('name');
        $this->vendor()->getJson('/admin/product/description-auto-fill'.$query)
            ->assertStatus(422)->assertJsonValidationErrors('name');

        // Every other admin/* page stays closed to a vendor.
        $this->vendor()->get('/admin/item/list')->assertRedirect();
    }

    private function approvedItem(): Item
    {
        $item = new Item;
        $item->forceFill([
            'name' => 'zz-vendor-'.uniqid(),
            'module_id' => $this->store->module_id,
            'store_id' => null,
            'category_id' => DB::table('categories')->where('module_id', $this->store->module_id)->value('id'),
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

    public function test_old_vendor_item_urls_serve_the_pharmacy_pages(): void
    {
        $this->vendor()->get('vendor-panel/item/list')->assertStatus(200)->assertSee(route('vendor.item.product_gallery'), false);
        $this->vendor()->get('vendor-panel/item/add-new')->assertStatus(200)->assertSee('Store Pricing');
        $this->vendor()->get('vendor-panel/item/stock-limit-list')->assertStatus(200);
    }

    public function test_gallery_add_edit_status_and_remove(): void
    {
        $item = $this->approvedItem();

        $this->vendor()->get('vendor-panel/item/product-gallery?search='.$item->name)->assertStatus(200)->assertSee($item->name);

        $view = $this->vendor()->getJson('vendor-panel/pharmacy-item/store-item/create/'.$item->id)->assertStatus(200)->json('view');
        $this->assertStringNotContainsString('pharmacy-store-select', $view);

        $this->vendor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('vendor-panel/pharmacy-item/store-item/store/'.$item->id, ['price' => 30, 'stock' => 9, 'discount' => 0, 'discount_type' => 'percent'])
            ->assertStatus(200);

        $storeItem = PharmacyStoreItem::where('item_id', $item->id)->where('store_id', $this->store->id)->firstOrFail();

        $this->vendor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('vendor-panel/pharmacy-item/store-item/store/'.$item->id, ['price' => 30, 'discount' => 0, 'discount_type' => 'percent'])
            ->assertStatus(422);

        $this->vendor()->get('vendor-panel/item/list?search='.$item->name)->assertStatus(200)->assertSee($item->name);
        $this->vendor()->get('vendor-panel/item/view/'.$item->id)->assertStatus(200)->assertSee('My Store Pricing');

        $this->vendor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('vendor-panel/pharmacy-item/store-item/update/'.$storeItem->id, ['price' => 28, 'stock' => 4, 'discount' => 0, 'discount_type' => 'percent'])
            ->assertStatus(200);
        $this->assertSame(28.0, $storeItem->fresh()->price);

        $this->vendor()->getJson('vendor-panel/item/status/'.$item->id.'/0')->assertStatus(200);
        $this->assertFalse($storeItem->fresh()->status);

        $this->vendor()->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson('vendor-panel/item/delete/'.$item->id, ['_method' => 'delete'])
            ->assertStatus(200);
        $this->assertNull(PharmacyStoreItem::find($storeItem->id));
        $this->assertNotNull(Item::storelessQuery()->find($item->id));
    }

    public function test_item_request_with_store_pricing_and_resubmit_after_rejection(): void
    {
        $this->vendor()->get('vendor-panel/item/add-new')->assertStatus(200)->assertSee('Store Pricing');

        $name = 'zz-vendor-request-'.uniqid();
        $this->vendor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('vendor-panel/item/store', [
                'lang' => ['default'],
                'name' => [$name],
                'short_description' => ['Pain relief'],
                'category_id' => DB::table('categories')->where('module_id', $this->store->module_id)->where('parent_id', 0)->value('id'),
                'strength' => '500 mg',
                'price' => 20,
                'discount' => 10,
                'discount_type' => 'percent',
                'current_stock' => 15,
                'image' => UploadedFile::fake()->image('thumb.png'),
            ])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $item = Item::storelessQuery()->where('name', $name)->firstOrFail();
        $this->itemIds[] = $item->id;
        $storeItem = PharmacyStoreItem::where('item_id', $item->id)->where('store_id', $this->store->id)->firstOrFail();
        $this->assertSame([20.0, 15, 10.0], [$storeItem->price, $storeItem->stock, $storeItem->discount]);

        $this->assertSame(0, (int) $item->is_approved);

        $this->vendor()->get('vendor-panel/item/pending/item/list')->assertStatus(200)->assertSee($name);

        app(PharmacyItemService::class)->deny($this->store->module_id, $item->id, 'Fix strength');

        $this->vendor()->get('vendor-panel/item/pending/item/list?approval=rejected')->assertSee('Fix strength');
        $this->vendor()->get('vendor-panel/item/edit/'.$item->id)->assertStatus(200);

        $this->vendor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('vendor-panel/item/update/'.$item->id, [
                'lang' => ['default'],
                'name' => [$name],
                'short_description' => ['Pain relief'],
                'category_id' => $item->category_id,
                'strength' => '650 mg',
                'price' => 22,
                'current_stock' => 5,
            ])
            ->assertStatus(200);

        $item->refresh();
        $this->assertSame(0, (int) $item->pharmacy_item_details->is_rejected);
        $this->assertSame('650 mg', $item->pharmacy_item_details->strength);
        $this->assertSame(22.0, $storeItem->fresh()->price);
    }

    public function test_new_item_button_is_always_submit_request(): void
    {
        $settings = app(\App\Services\System\BusinessSettingService::class);
        $approval = $settings->value('product_approval');
        $datas = $settings->value('product_approval_datas', false);

        try {
            $settings->saveValue('product_approval', 1);
            $settings->saveValue('product_approval_datas', json_encode(['Add_new_product' => 1]));
            $this->vendor()->get('vendor-panel/item/add-new')->assertStatus(200)->assertSee('Submit Request');

            $settings->saveValue('product_approval_datas', json_encode(['Add_new_product' => 0]));
            $this->vendor()->get('vendor-panel/item/add-new')->assertStatus(200)->assertSee('Submit Request');

            $settings->saveValue('product_approval', 0);
            $this->vendor()->get('vendor-panel/item/add-new')->assertStatus(200)->assertSee('Submit Request');
        } finally {
            $settings->saveValue('product_approval', $approval);
            $settings->saveValue('product_approval_datas', $datas);
        }
    }

    // A vendor's medicine request uses the shared pharmacy form. It now carries the AI assistant,
    // and the store id the AI endpoints use to gate and charge that store's AI quota.
    public function test_vendor_item_request_form_has_the_ai_assistant_and_its_store(): void
    {
        $settings = app(\App\Services\System\BusinessSettingService::class);
        $original = \App\CentralLogics\Helpers::get_business_settings('openai_config');

        try {
            $settings->saveValue('openai_config', array_merge((array) $original, ['status' => 1]));
            $html = $this->vendor()->get('vendor-panel/item/add-new')->assertStatus(200)->getContent();

            $this->assertStringContainsString('data-target="#aiAssistantModal"', $html);
            $this->assertStringContainsString('id="request_type" value="vendor"', $html);
            $this->assertMatchesRegularExpression('~id="store_id" value="'.$this->store->id.'"~', $html);
        } finally {
            $settings->saveValue('openai_config', $original);
        }
    }
}
