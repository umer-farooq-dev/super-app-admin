<?php

namespace App\Http\Resources\Vendor\Business;

use App\Http\Resources\BaseResource;
use App\Models\Order;
use App\Services\Vendor\VendorLayoutService;
use Illuminate\Http\Request;
use Modules\Rental\Entities\Trips;
use Modules\Service\Entities\ServiceBooking;

/**
 * A store as the vendor app's Business level shows it — My Stores, Store List, Requested List
 * (multi-store plan, Phase 7): who it is, its module, review state, items and active orders.
 */
class StoreCardResource extends BaseResource
{
    /** Order statuses counted as active on the card. */
    public const ACTIVE_ORDER_STATUSES = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'];

    private ?array $counts = null;

    /**
     * The page's item and active-order counts: one grouped query per kind of store actually present.
     *
     * Not every store keeps its catalogue and its orders in `items` and `orders`: a service store's
     * are services and bookings, a rental provider's vehicles and trips, a pharmacy's items are its
     * `pharmacy_store_items` listings. Counting the two shared tables alone returned 0 (or a stale
     * number) for all of them. Items use the same figure the panel's switcher and store lists print.
     *
     * @return array<int, array{items: int, active_orders: int}> by store id; $stores need `module` loaded.
     */
    public static function countsFor(mixed $stores): array
    {
        $stores = collect($stores);
        $catalogue = app(VendorLayoutService::class)->catalogueCounts($stores);
        $idsOf = fn (string $type) => $stores->filter(fn ($store) => $store->module?->module_type === $type)->pluck('id')->all();
        $grouped = fn ($query, string $column) => $query->selectRaw($column.' as store_id, COUNT(*) as total')->groupBy($column)->pluck('total', 'store_id');

        $serviceIds = service_addon_active() ? $idsOf('service') : [];
        $rentalIds = addon_published_status('Rental') === 1 ? $idsOf('rental') : [];
        $orderIds = array_values(array_diff($stores->pluck('id')->all(), $serviceIds, $rentalIds));

        $active = [];
        if ($orderIds) {
            $active += $grouped(Order::withoutGlobalScopes()->withoutRepeatContainer()->whereIn('store_id', $orderIds)->whereIn('order_status', self::ACTIVE_ORDER_STATUSES), 'store_id')->all();
        }
        if ($serviceIds) {
            // Anything not finished; a repeat booking counts through its occurrences, not its container.
            $active += $grouped(ServiceBooking::withoutGlobalScopes()->withoutRepeatContainer()->whereIn('provider_id', $serviceIds)->whereNotIn('booking_status', ServiceBooking::TERMINAL_STATUSES), 'provider_id')->all();
        }
        if ($rentalIds) {
            // Trips keeps its "deposit not paid yet" global scope: a held trip is not an order yet.
            $active += $grouped(Trips::whereIn('provider_id', $rentalIds)->whereIn('trip_status', ['pending', 'confirmed', 'ongoing']), 'provider_id')->all();
        }

        return $stores->mapWithKeys(fn ($store) => [$store->id => [
            'items' => (int) ($catalogue[$store->id]['count'] ?? 0),
            'active_orders' => (int) ($active[$store->id] ?? 0),
        ]])->all();
    }

    /** The page's cards, with their counts worked out together rather than store by store. */
    public static function renderList(mixed $stores, array $options = []): array
    {
        $stores = collect($stores);
        $counts = self::countsFor($stores);

        return $stores->map(function ($store) use ($counts) {
            $resource = new static($store);
            $resource->counts = $counts[$store->id];

            return $resource->toArray(request());
        })->values()->all();
    }

    public function toArray(Request $request): array
    {
        $store = $this->resource;
        $counts = $this->counts ?? self::countsFor([$store])[$store->id];

        return [
            'id' => (int) $store->id,
            'name' => $store->name,
            'logo_full_url' => $store->logo_full_url,
            'cover_photo_full_url' => $store->cover_photo_full_url,
            'address' => $store->address,
            'phone' => $store->phone,
            'email' => $store->email,
            'module_id' => (int) $store->module_id,
            'module_name' => $store->module?->module_name,
            'module_type' => $store->module?->module_type,
            'zone_id' => (int) $store->zone_id,
            'status' => (int) $store->status,
            'approval_status' => $store->approval_status,
            'rejection_note' => $store->rejection_note,
            // Open/closed is for approved stores only (decision #32).
            'active' => $store->isApproved() ? (bool) $store->active : false,
            'can_toggle_active' => $store->isApproved(),
            // Module switch AND the store's own flag, the same rule the customer apps use.
            'verified_seller' => (int) $store->verified_seller,
            'store_business_model' => $store->store_business_model,
            'needs_plan' => $store->store_business_model === 'none',
            'items_count' => $counts['items'],
            'active_orders_count' => $counts['active_orders'],
            'created_at' => $store->created_at,
        ];
    }
}
