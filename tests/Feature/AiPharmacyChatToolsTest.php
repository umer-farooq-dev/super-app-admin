<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Item;
use App\Models\PharmacyItemDetails;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Modules\AI\app\Agents\AiResponseContext;
use Modules\AI\app\Agents\Tools\AddToCartTool;
use Modules\AI\app\Agents\Tools\GetBestDealsTool;
use Modules\AI\app\Agents\Tools\GetCartItemsTool;
use Modules\AI\app\Agents\Tools\GetPopularItemsTool;
use Modules\AI\app\Agents\Tools\RemoveFromCartTool;
use Modules\AI\app\Agents\Tools\SearchProductsTool;
use Modules\AI\app\Agents\Tools\SearchStoresTool;
use Modules\AI\app\Agents\Tools\UpdateCartQuantityTool;
use Tests\TestCase;

/**
 * The chat tools on a pharmacy module: a medicine is one catalogue row sold by many pharmacies,
 * each at its own listing price and stock, so the tools must find it through the listings, price
 * it from them, and put a cart line on one named pharmacy -- the same rules the app's cart keeps.
 */
class AiPharmacyChatToolsTest extends TestCase
{
    use DatabaseTransactions;

    /** @var Store[] */
    private array $stores = [];

    private int $moduleId = 0;

    private int $zoneId = 0;

    private string $guestId;

    protected function setUp(): void
    {
        parent::setUp();

        $first = Store::whereHas('module', fn ($query) => $query->where('module_type', 'pharmacy')->where('status', 1))->where('status', 1)->first();

        if ($first) {
            $this->moduleId = (int) $first->module_id;
            $this->zoneId = (int) $first->zone_id;
            // The stores PharmacyStoreItem::sellableIn() accepts, so a listing on them is sellable.
            $this->stores = Store::active()
                ->where('module_id', $this->moduleId)
                ->where('zone_id', $this->zoneId)
                ->whereHas('zone.modules', fn ($modules) => $modules->where('modules.id', $this->moduleId))
                ->orderBy('id')
                ->limit(3)
                ->get()
                ->all();
        }

        if (count($this->stores) < 3) {
            $this->markTestSkipped('three active, sellable pharmacy stores in one zone must exist');
        }

        $this->guestId = (string) random_int(900000000, 999999999);
    }

    public function test_search_shows_the_medicine_once_at_the_cheapest_in_stock_price(): void
    {
        $item = $this->medicine(prescription: true);
        $this->listing($item, $this->stores[0], 40, 5);
        $this->listing($item, $this->stores[1], 30, 2);

        $context = new AiResponseContext;
        $reply = $this->searchTool($context)->handle($this->searchRequest($item->name));

        $products = collect($context->getProducts())->where('id', $item->id)->values();
        $this->assertCount(1, $products, $reply);
        $this->assertSame(30.0, $products[0]['discounted_price']);
        $this->assertSame($this->stores[1]->id, $products[0]['store_id']);
        $this->assertSame(2, $products[0]['store_count']);
        $this->assertTrue($products[0]['prescription_required']);
        $this->assertSame($this->stores[1]->id, $products[0]['cheapest_store']['store_id']);
        $this->assertStringContainsString('(at 2 pharmacies)', $reply);
        $this->assertStringContainsString('[prescription required]', $reply);
    }

    public function test_a_medicine_with_only_an_inactive_listing_is_not_found(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5, ['status' => 0]);

        $context = new AiResponseContext;
        $this->searchTool($context)->handle($this->searchRequest($item->name));

        $this->assertSame([], collect($context->getProducts())->where('id', $item->id)->all());
    }

    public function test_popular_includes_a_much_ordered_medicine(): void
    {
        $item = $this->medicine(['order_count' => 2000000000]);
        $this->listing($item, $this->stores[0], 12, 5);

        $context = new AiResponseContext;
        (new GetPopularItemsTool($context, $this->moduleId, [$this->zoneId], 'pharmacy'))
            ->handle(new Request(['veg_only' => null, 'limit' => 10]));

        $product = collect($context->getProducts())->firstWhere('id', $item->id);
        $this->assertNotNull($product);
        $this->assertSame(12.0, $product['discounted_price']);
    }

    public function test_deals_price_from_the_discounted_listing(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 50, 5, ['discount' => 10]);
        $this->listing($item, $this->stores[1], 40, 5);

        $context = new AiResponseContext;
        (new GetBestDealsTool($context, $this->moduleId, [$this->zoneId], 'pharmacy'))
            ->handle(new Request(['veg_only' => null, 'limit' => 10]));

        $product = collect($context->getProducts())->firstWhere('id', $item->id);
        $this->assertNotNull($product);
        $this->assertSame(10.0, $product['discount']);
        $this->assertSame(45.0, $product['discounted_price']);
        $this->assertSame($this->stores[0]->id, $product['store_id']);
    }

    public function test_two_pharmacies_and_no_choice_lists_them_and_writes_nothing(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5);
        $this->listing($item, $this->stores[1], 30, 2);

        $context = new AiResponseContext;
        $before = $this->cartCount();
        $reply = $this->addTool($context)->handle($this->addRequest($item->id));

        $this->assertSame($before, $this->cartCount());
        $this->assertStringContainsString('NOT added yet', $reply);
        $this->assertStringContainsString($this->stores[0]->name, $reply);
        $this->assertStringContainsString($this->stores[1]->name, $reply);
        $this->assertCount(2, $context->getPharmacyOptions()[0]['stores']);
        $this->assertSame($item->id, $context->getPharmacyOptions()[0]['item_id']);
    }

    public function test_a_chosen_pharmacy_gets_the_line_at_its_listing_price(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5);
        $this->listing($item, $this->stores[1], 30, 2);

        $before = $this->cartCount();
        $reply = $this->addTool(new AiResponseContext)->handle($this->addRequest($item->id, storeId: $this->stores[1]->id));

        $this->assertStringContainsString('Added', $reply);
        $this->assertSame($before + 1, $this->cartCount());
        $line = Cart::where('user_id', $this->guestId)->where('item_id', $item->id)->sole();
        $this->assertSame($this->stores[1]->id, (int) $line->store_id);
        $this->assertSame(30.0, (float) $line->price);
    }

    public function test_a_pharmacy_named_by_its_exact_name_gets_the_line(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5);
        $this->listing($item, $this->stores[1], 30, 2);

        $this->addTool(new AiResponseContext)->handle($this->addRequest($item->id, storeName: $this->stores[0]->name));

        $line = Cart::where('user_id', $this->guestId)->where('item_id', $item->id)->first();
        $this->assertNotNull($line, 'the named pharmacy did not get the line');
        $this->assertSame($this->stores[0]->id, (int) $line->store_id);
    }

    public function test_the_pharmacy_already_in_the_cart_is_chosen(): void
    {
        $first = $this->medicine();
        $this->listing($first, $this->stores[1], 10, 5);
        $second = $this->medicine();
        $this->listing($second, $this->stores[0], 20, 5);
        $this->listing($second, $this->stores[1], 25, 5);

        $tool = $this->addTool(new AiResponseContext);
        $tool->handle($this->addRequest($first->id));
        $reply = $tool->handle($this->addRequest($second->id));

        $this->assertStringContainsString('Added', $reply);
        $line = Cart::where('user_id', $this->guestId)->where('item_id', $second->id)->sole();
        $this->assertSame($this->stores[1]->id, (int) $line->store_id);
    }

    public function test_the_only_pharmacy_selling_it_is_chosen(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5);

        $this->addTool(new AiResponseContext)->handle($this->addRequest($item->id));

        $this->assertSame($this->stores[0]->id, (int) Cart::where('user_id', $this->guestId)->where('item_id', $item->id)->sole()->store_id);
    }

    public function test_a_pharmacy_that_does_not_sell_it_is_refused(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5);

        $before = $this->cartCount();
        $reply = $this->addTool(new AiResponseContext)->handle($this->addRequest($item->id, storeId: $this->stores[2]->id));

        $this->assertSame($before, $this->cartCount());
        $this->assertStringContainsString('does not sell', $reply);
    }

    public function test_more_than_the_listing_stock_is_refused(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 2);

        $before = $this->cartCount();
        $reply = $this->addTool(new AiResponseContext)->handle($this->addRequest($item->id, quantity: 5));

        $this->assertSame($before, $this->cartCount());
        $this->assertStringContainsString('Only 2 unit(s)', $reply);
    }

    public function test_more_than_the_listing_cart_limit_is_refused(): void
    {
        $item = $this->medicine(['maximum_cart_quantity' => 50]);
        $this->listing($item, $this->stores[0], 40, 10, ['maximum_cart_quantity' => 3]);

        $before = $this->cartCount();
        $reply = $this->addTool(new AiResponseContext)->handle($this->addRequest($item->id, quantity: 4));

        $this->assertSame($before, $this->cartCount());
        $this->assertStringContainsString('maximum allowed per cart is 3', $reply);
    }

    public function test_updating_the_quantity_checks_the_listing_stock(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 40, 5);
        $this->addTool(new AiResponseContext)->handle($this->addRequest($item->id));

        $update = new UpdateCartQuantityTool(new AiResponseContext, null, $this->moduleId, $this->guestId, 'pharmacy');
        $request = fn (int $quantity) => new Request(['item_id' => $item->id, 'item_name' => null, 'quantity' => $quantity, 'variation_type' => null, 'store_id' => null]);

        $this->assertStringContainsString('Updated', $update->handle($request(3)));
        $this->assertStringContainsString('Only 5 unit(s)', $update->handle($request(9)));
        $this->assertSame(3, (int) Cart::where('user_id', $this->guestId)->where('item_id', $item->id)->value('quantity'));
    }

    public function test_the_cart_applies_the_listing_discount(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 100, 5, ['discount' => 10]);
        $this->addTool(new AiResponseContext)->handle($this->addRequest($item->id, quantity: 2));

        $context = new AiResponseContext;
        (new GetCartItemsTool($context, null, $this->moduleId, $this->guestId))->handle(new Request([]));

        $line = collect($context->getCartItems())->firstWhere('item_id', $item->id);
        $this->assertSame(90.0, $line['unit_price']);
        $this->assertSame(180.0, $line['line_total']);
    }

    public function test_removing_a_line_reprices_what_is_left_from_its_listing(): void
    {
        $kept = $this->medicine();
        $this->listing($kept, $this->stores[0], 100, 5, ['discount' => 10]);
        $removed = $this->medicine();
        $this->listing($removed, $this->stores[0], 30, 5);
        $add = $this->addTool(new AiResponseContext);
        $add->handle($this->addRequest($kept->id));
        $add->handle($this->addRequest($removed->id));

        $context = new AiResponseContext;
        (new RemoveFromCartTool($context, null, $this->moduleId, $this->guestId))
            ->handle(new Request(['item_id' => $removed->id, 'item_name' => null, 'clear_all' => null, 'store_id' => null]));

        $lines = collect($context->getCartItems());
        $this->assertNull($lines->firstWhere('item_id', $removed->id));
        $this->assertSame(90.0, $lines->firstWhere('item_id', $kept->id)['unit_price']);
    }

    public function test_a_store_name_matching_several_pharmacies_lists_them(): void
    {
        $item = $this->medicine();
        $prefix = 'zz-ai-pharmacy-'.uniqid();
        foreach ([0, 1] as $i) {
            // Store::name reads a translation when there is one, so both are renamed.
            DB::table('stores')->where('id', $this->stores[$i]->id)->update(['name' => $prefix.'-'.$i]);
            DB::table('translations')->where(['translationable_type' => Store::class, 'translationable_id' => $this->stores[$i]->id, 'key' => 'name'])
                ->update(['value' => $prefix.'-'.$i]);
            $this->listing($item, $this->stores[$i], 40 + $i, 5);
        }
        $this->listing($item, $this->stores[2], 50, 5);

        $context = new AiResponseContext;
        $before = $this->cartCount();
        $reply = $this->addTool($context)->handle($this->addRequest($item->id, storeName: $prefix));

        $this->assertSame($before, $this->cartCount());
        $this->assertStringContainsString('matches 2 pharmacies', $reply);
        $this->assertSame(
            [$this->stores[0]->id, $this->stores[1]->id],
            collect($context->getPharmacyOptions()[0]['stores'])->pluck('store_id')->sort()->values()->all(),
        );
    }

    public function test_store_search_finds_a_pharmacy_by_a_medicine_it_lists(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[1], 40, 5);

        $context = new AiResponseContext;
        (new SearchStoresTool($context, $this->moduleId, [$this->zoneId], null, null, null, 'pharmacy'))
            ->handle(new Request(['query' => $item->name, 'featured' => null, 'limit' => 10]));

        $store = collect($context->getStores())->firstWhere('id', $this->stores[1]->id);
        $this->assertNotNull($store, 'the pharmacy listing the medicine was not found');
        // Store::getItemsCountAttribute() adds the active listings to the store's own items.
        $this->assertSame(
            DB::table('items')->where('store_id', $this->stores[1]->id)->count()
                + DB::table('pharmacy_store_items')->where('store_id', $this->stores[1]->id)->where('status', 1)->count(),
            $store['items_count'],
        );
    }

    private function medicine(array $attributes = [], bool $prescription = false): Item
    {
        $item = new Item;
        $item->forceFill($attributes + [
            'name' => 'zz-ai-med-'.uniqid(),
            'module_id' => $this->moduleId,
            'store_id' => null,
            'category_id' => DB::table('categories')->where('module_id', $this->moduleId)->where('parent_id', 0)->where('status', 1)->value('id'),
            'price' => 25,
            'stock' => 0,
            'is_approved' => 1,
            'status' => 1,
            'images' => [],
            'variations' => '[]',
            'choice_options' => '[]',
            'attributes' => '[]',
            'add_ons' => '[]',
            'food_variations' => '[]',
        ])->save();

        PharmacyItemDetails::updateOrCreate(['item_id' => $item->id], ['is_prescription_required' => (int) $prescription]);

        return $item;
    }

    private function listing(Item $item, Store $store, float $price, int $stock, array $extra = []): PharmacyStoreItem
    {
        return PharmacyStoreItem::create($extra + [
            'item_id' => $item->id,
            'store_id' => $store->id,
            'price' => $price,
            'discount' => 0,
            'discount_type' => 'percent',
            'stock' => $stock,
            'variations' => [],
            'status' => 1,
        ]);
    }

    private function searchTool(AiResponseContext $context): SearchProductsTool
    {
        return new SearchProductsTool($context, $this->moduleId, [$this->zoneId], 'pharmacy');
    }

    private function searchRequest(string $query): Request
    {
        return new Request(['query' => $query, 'category_id' => null, 'max_price' => null, 'veg_only' => null, 'limit' => null]);
    }

    private function addTool(AiResponseContext $context): AddToCartTool
    {
        return new AddToCartTool($context, null, $this->moduleId, $this->guestId, 'pharmacy', [$this->zoneId]);
    }

    private function addRequest(int $itemId, int $quantity = 1, ?int $storeId = null, ?string $storeName = null): Request
    {
        return new Request([
            'item_id' => $itemId, 'item_name' => null, 'quantity' => $quantity, 'variation_type' => null,
            'store_id' => $storeId, 'store_name' => $storeName,
        ]);
    }

    private function cartCount(): int
    {
        return Cart::where('user_id', $this->guestId)->where('is_guest', 1)->count();
    }
}
