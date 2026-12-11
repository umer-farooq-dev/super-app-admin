<?php

namespace Tests\Feature;

use App\Builder\OrderActionsProvider;
use App\Models\Item;
use App\Models\OrderDetail;
use App\Scopes\StoreScope;
use App\Scopes\ZoneScope;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Serving hours are a food setting: a grocery item with leftover time columns must still reorder. */
class BuilderReorderServingHoursTest extends TestCase
{
    use DatabaseTransactions;

    public function test_serving_hours_only_block_a_food_reorder(): void
    {
        $item = Item::withoutGlobalScope(StoreScope::class)->withoutGlobalScope(ZoneScope::class)
            ->whereNotNull('store_id')->where('price', '>', 0)->first();

        if (! $item) {
            $this->markTestSkipped('dataset has no store item');
        }

        // The window seen on real grocery data: ends before it starts, so it is never "open".
        $item->forceFill([
            'status' => 1, 'is_approved' => 1, 'maximum_cart_quantity' => 0,
            'available_time_starts' => '12:00:00', 'available_time_ends' => '11:59:00',
        ])->saveQuietly();

        $detail = (new OrderDetail)->forceFill([
            'item_id' => $item->id, 'quantity' => 1, 'variation' => '[]', 'add_on_ids' => '[]', 'add_on_qtys' => '[]',
        ]);
        $detail->setRelation('item', $item->fresh());

        $plan = fn (string $moduleType) => (fn (...$args) => $this->planReorderLine(...$args))
            ->call(app(OrderActionsProvider::class), $detail, (int) $item->store_id, (int) $item->module_id, $moduleType, false, 0);

        [$ok] = $plan('grocery');
        $this->assertTrue($ok, 'a grocery item must not be refused on serving hours');

        [$ok, , $error] = $plan('food');
        $this->assertFalse($ok);
        $this->assertStringContainsString("isn't available right now", $error);
    }
}
