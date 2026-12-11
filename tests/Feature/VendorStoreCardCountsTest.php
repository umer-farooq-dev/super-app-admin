<?php

namespace Tests\Feature;

use App\Http\Resources\Vendor\Business\StoreCardResource;
use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Vendor app `business/my-stores` cards: `items_count` and `active_orders_count` were read from the `items` and
 * `orders` tables alone, so service, rental and pharmacy stores showed 0 or a stale number.
 */
class VendorStoreCardCountsTest extends TestCase
{
    use DatabaseTransactions;

    private function card(int $storeId): array
    {
        $store = Store::withoutGlobalScopes()->with(['module:id,module_name,module_type', 'translations', 'storage'])->findOrFail($storeId);

        return StoreCardResource::renderList([$store])[0];
    }

    public function test_a_service_store_counts_its_services_and_unfinished_bookings(): void
    {
        $row = DB::table('service_bookings')->whereNotIn('booking_status', ['completed', 'canceled'])
            ->where(fn ($q) => $q->where('booking_type', '!=', 'repeat')->orWhereNotNull('parent_booking_id'))
            ->selectRaw('provider_id, COUNT(*) as n')->groupBy('provider_id')->orderByDesc('n')->first();
        $row ?: $this->markTestSkipped('no unfinished service bookings');

        $card = $this->card($row->provider_id);

        $this->assertSame((int) $row->n, $card['active_orders_count']);
        $this->assertSame(DB::table('services')->where('store_id', $row->provider_id)->count(), $card['items_count']);
    }

    public function test_a_rental_provider_counts_its_vehicles_and_open_trips(): void
    {
        $row = DB::table('trips')->whereIn('trip_status', ['pending', 'confirmed', 'ongoing'])->where('awaiting_deposit', 0)
            ->selectRaw('provider_id, COUNT(*) as n')->groupBy('provider_id')->orderByDesc('n')->first();
        $row ?: $this->markTestSkipped('no open rental trips');

        $card = $this->card($row->provider_id);

        $this->assertSame((int) $row->n, $card['active_orders_count']);
        $this->assertSame(DB::table('vehicles')->where('provider_id', $row->provider_id)->count(), $card['items_count']);
    }

    public function test_a_pharmacy_counts_its_store_listings_not_the_master_items(): void
    {
        $row = DB::table('pharmacy_store_items')->selectRaw('store_id, COUNT(*) as n')->groupBy('store_id')->orderByDesc('n')->first();
        $row ?: $this->markTestSkipped('no pharmacy listings');

        $this->assertSame((int) $row->n, $this->card($row->store_id)['items_count']);
    }

    public function test_a_food_store_is_counted_as_before(): void
    {
        $row = DB::table('orders')->join('stores', 'stores.id', '=', 'orders.store_id')->join('modules', 'modules.id', '=', 'stores.module_id')
            ->where('modules.module_type', 'food')->whereIn('orders.order_status', StoreCardResource::ACTIVE_ORDER_STATUSES)
            ->where(fn ($q) => $q->whereNull('orders.repeat_type')->orWhereNotNull('orders.parent_order_id'))
            ->selectRaw('orders.store_id, COUNT(*) as n')->groupBy('orders.store_id')->orderByDesc('n')->first();
        $row ?: $this->markTestSkipped('no active food orders');

        $card = $this->card($row->store_id);

        $this->assertSame(DB::table('items')->where('store_id', $row->store_id)->count(), $card['items_count']);
        $this->assertSame((int) $row->n, $card['active_orders_count']);
    }
}
