<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cart rows saved without a store_id are grouped under their item's store. The store lookup used
 * only cart store_ids, so those groups fell back to `$cart->store` -- a lazy load that 500'd
 * get-all once a guest had two such rows.
 */
class CartGroupedByStoreTest extends TestCase
{
    use DatabaseTransactions;

    public function test_get_all_groups_store_less_rows_under_their_item_store(): void
    {
        $item = DB::table('items')->join('stores', 'stores.id', '=', 'items.store_id')
            ->where('items.status', 1)
            ->select('items.id', 'items.module_id', 'items.store_id', 'items.price', 'stores.name as store_name')
            ->first();

        if (! $item) {
            $this->markTestSkipped('No active item with a store.');
        }

        $guestId = DB::table('guests')->insertGetId(['created_at' => now(), 'updated_at' => now()]);

        foreach ([1, 2] as $quantity) {
            DB::table('carts')->insert([
                'user_id' => $guestId, 'is_guest' => 1, 'module_id' => $item->module_id, 'store_id' => null,
                'item_id' => $item->id, 'item_type' => 'App\Models\Item', 'price' => $item->price,
                'quantity' => $quantity, 'variation' => '[]', 'add_on_ids' => '[]', 'add_on_qtys' => '[]',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $response = $this->withHeaders(['moduleId' => $item->module_id, 'zoneId' => '[1]'])
            ->getJson('/api/v1/customer/cart/get-all?guest_id='.$guestId)
            ->assertOk();

        $this->assertSame($item->store_id, $response->json('content.0.store.id'));
        $this->assertSame($item->store_name, $response->json('content.0.store.name'));
        $this->assertSame(2, $response->json('content.0.store.item_count'));
    }
}
