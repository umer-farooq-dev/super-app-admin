<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Models\User;
use App\Traits\Order\CartValidationTrait;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Reordering a pharmacy order: a catalogue medicine has no store of its own, so the cart line
 * must take the order's pharmacy. It used to be saved with store_id null (or merged into the
 * same medicine in another pharmacy's cart) and the reorder "succeeded" into an empty cart.
 */
class PharmacyReorderTest extends TestCase
{
    use DatabaseTransactions;

    private array $stores = [];

    protected function setUp(): void
    {
        parent::setUp();

        $first = Store::whereHas('module', fn ($query) => $query->where('module_type', 'pharmacy'))->where('status', 1)->first();
        $this->stores = $first
            ? Store::where('module_id', $first->module_id)->where('status', 1)->limit(2)->get()->all()
            : [];

        if (count($this->stores) < 2 || ! User::query()->exists()) {
            $this->markTestSkipped('two active pharmacy stores and a user must exist');
        }
    }

    private function medicine(array $variations = []): Item
    {
        $item = new Item;
        $item->forceFill([
            'name' => 'zz-reorder-'.uniqid(),
            'module_id' => $this->stores[0]->module_id,
            'store_id' => null,
            'category_id' => DB::table('categories')->where('module_id', $this->stores[0]->module_id)->where('parent_id', 0)->value('id'),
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

        foreach ($this->stores as $store) {
            PharmacyStoreItem::create([
                'item_id' => $item->id, 'store_id' => $store->id, 'price' => 40, 'discount' => 0,
                'discount_type' => 'percent', 'stock' => 50, 'variations' => $variations, 'status' => 1,
            ]);
        }

        return $item;
    }

    private function refill(Item $item, int $userId, int $storeId, string $variation = '[]'): array
    {
        $runner = new class
        {
            use CartValidationTrait;
        };
        $detail = new OrderDetail;
        $detail->forceFill(['item_id' => $item->id, 'quantity' => 2, 'price' => 40, 'variation' => $variation, 'add_on_ids' => '[]', 'add_on_qtys' => '[]']);

        return $runner->processOrderDetailsToCart([$detail], $userId, 0, (int) $item->module_id, $storeId);
    }

    public function test_reorder_puts_the_medicine_in_the_order_pharmacy_cart(): void
    {
        $item = $this->medicine();
        $userId = (int) User::query()->value('id');
        [$other, $ordered] = $this->stores;

        // The same medicine already sits in another pharmacy's cart: it must not absorb the reorder.
        Cart::query()->forceCreate([
            'user_id' => $userId, 'module_id' => $item->module_id, 'store_id' => $other->id, 'item_id' => $item->id,
            'is_guest' => 0, 'add_on_ids' => '[]', 'add_on_qtys' => '[]', 'item_type' => Item::class,
            'price' => 40, 'quantity' => 1, 'variation' => '[]',
        ]);

        $result = $this->refill($item, $userId, $ordered->id);

        $this->assertCount(1, $result['added']);
        $rows = Cart::where('user_id', $userId)->where('item_id', $item->id)->get()->keyBy('store_id');
        $this->assertSame(2, (int) $rows->get($ordered->id)?->quantity);
        $this->assertSame(1, (int) $rows->get($other->id)?->quantity);
        $this->assertFalse($rows->has(''));
    }

    public function test_a_reordered_variation_gets_the_pharmacy_price_and_stock(): void
    {
        $item = $this->medicine([['type' => '10mg', 'price' => 30, 'stock' => 7]]);
        $userId = (int) User::query()->value('id');

        // An order line keeps only the type; the cart line needs the price and stock too.
        $result = $this->refill($item, $userId, $this->stores[1]->id, '[{"type":"10mg"}]');

        $this->assertCount(1, $result['added']);
        $cart = Cart::where('user_id', $userId)->where('item_id', $item->id)->where('store_id', $this->stores[1]->id)->firstOrFail();
        // Stored the way the normal add-to-cart stores it: a JSON string inside the array cast.
        $this->assertSame([['type' => '10mg', 'price' => 30, 'stock' => 7]], json_decode($cart->variation, true));
    }

    public function test_reorder_fails_when_the_pharmacy_no_longer_lists_the_medicine(): void
    {
        $item = $this->medicine();
        $userId = (int) User::query()->value('id');
        PharmacyStoreItem::where('item_id', $item->id)->where('store_id', $this->stores[1]->id)->update(['status' => 0]);

        $result = $this->refill($item, $userId, $this->stores[1]->id);

        $this->assertCount(0, $result['added']);
        $this->assertSame('item_unavailable', $result['unavailable'][0]['code']);
        $this->assertFalse(Cart::where('user_id', $userId)->where('item_id', $item->id)->exists());
    }

    public function test_a_prescription_order_is_reorderable_only_once_it_has_medicine_lines(): void
    {
        $order = new Order;
        $order->forceFill(['order_type' => 'delivery', 'prescription_order' => 1, 'flash_admin_discount_amount' => 0, 'flash_store_discount_amount' => 0]);

        $order->setRelation('details', collect());
        $this->assertFalse($order->can_reorder);

        $order->setRelation('details', collect([(new OrderDetail)->forceFill(['item_id' => 1])]));
        $this->assertTrue($order->can_reorder);
    }
}
