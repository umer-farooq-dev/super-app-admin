<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Item;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The app's cart on a pharmacy medicine: a line must name a pharmacy that lists the medicine and
 * has its listing switched on, and is priced from that listing. Guards the move of that check
 * into CartService::isStorelessMedicine() / withPharmacyListing().
 */
class PharmacyCartApiTest extends TestCase
{
    use DatabaseTransactions;

    /** @var Store[] */
    private array $stores = [];

    private int $guestId;

    protected function setUp(): void
    {
        parent::setUp();

        $first = Store::whereHas('module', fn ($query) => $query->where('module_type', 'pharmacy')->where('status', 1))->where('status', 1)->first();

        $this->stores = $first
            ? Store::active()->where('module_id', $first->module_id)->where('zone_id', $first->zone_id)->orderBy('id')->limit(2)->get()->all()
            : [];

        if (count($this->stores) < 2) {
            $this->markTestSkipped('two active pharmacy stores in one zone must exist');
        }

        $this->guestId = DB::table('guests')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_pharmacy_that_does_not_list_the_medicine_is_refused(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 30);

        $this->add($item, $this->stores[1])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'not_found');

        $this->assertSame(0, Cart::where('user_id', $this->guestId)->where('item_id', $item->id)->count());
    }

    public function test_a_listing_pharmacy_gets_the_line(): void
    {
        $item = $this->medicine();
        $this->listing($item, $this->stores[0], 30);

        $this->add($item, $this->stores[0])->assertStatus(201);

        $this->assertSame($this->stores[0]->id, (int) Cart::where('user_id', $this->guestId)->where('item_id', $item->id)->sole()->store_id);
    }

    public function test_updating_a_line_whose_listing_was_switched_off_is_refused(): void
    {
        $item = $this->medicine();
        $listing = $this->listing($item, $this->stores[0], 30);
        $this->add($item, $this->stores[0])->assertStatus(201);
        $cart = Cart::where('user_id', $this->guestId)->where('item_id', $item->id)->sole();

        $listing->update(['status' => 0]);

        $this->withHeaders($this->headers())->postJson('/api/v1/customer/cart/update', [
            'cart_id' => $cart->id, 'guest_id' => $this->guestId, 'price' => 30, 'quantity' => 2,
            'store_id' => $this->stores[0]->id,
        ])->assertStatus(422)->assertJsonPath('errors.0.code', 'not_found');

        $this->assertSame(1, (int) $cart->fresh()->quantity);
    }

    private function add(Item $item, Store $store): TestResponse
    {
        return $this->withHeaders($this->headers())->postJson('/api/v1/customer/cart/add', [
            'guest_id' => $this->guestId, 'item_id' => $item->id, 'model' => 'Item', 'price' => 30,
            'quantity' => 1, 'store_id' => $store->id,
        ]);
    }

    private function headers(): array
    {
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
            'name' => 'zz-ai-cart-'.uniqid(),
            'module_id' => $this->stores[0]->module_id,
            'store_id' => null,
            'category_id' => DB::table('categories')->where('module_id', $this->stores[0]->module_id)->where('parent_id', 0)->where('status', 1)->value('id'),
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

        return $item;
    }

    private function listing(Item $item, Store $store, float $price): PharmacyStoreItem
    {
        return PharmacyStoreItem::create([
            'item_id' => $item->id,
            'store_id' => $store->id,
            'price' => $price,
            'discount' => 0,
            'discount_type' => 'percent',
            'stock' => 10,
            'variations' => [],
            'status' => 1,
        ]);
    }
}
