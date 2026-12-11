<?php

namespace App\Services\Prescription;

use App\CentralLogics\Helpers;
use App\Events\Prescription\PrescriptionOfferSubmitted;
use App\Models\PharmacyStoreItem;
use App\Models\PrescriptionOffer;
use App\Models\PrescriptionOfferItem;
use App\Models\PrescriptionRequest;
use App\Models\Store;
use App\Services\BaseService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Order\DeliveryChargeService;
use App\Services\Order\EtaService;
use App\Services\Payment\ProCustomerSubscriptionService;
use App\Services\System\MapService;
use App\Services\Zone\SurgePriceService;
use App\Traits\Order\DeliveryFeeTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PrescriptionOfferService extends BaseService
{
    use DeliveryFeeTrait;

    private const SEARCH_LIMIT = 30;

    public function searchMedicines(Store $store, ?string $search, ?int $forItemId = null): array
    {
        $store->loadMissing('discount');
        $alternativeIds = $forItemId
            ? DB::table('item_alternatives')->where('item_id', $forItemId)->pluck('alternative_item_id')->map(fn ($id) => (int) $id)->all()
            : [];

        if (! $search && ! $alternativeIds) {
            return ['alternatives' => [], 'others' => $forItemId ? [] : $this->medicineRows($this->storeListings($store->id, null)->limit(self::SEARCH_LIMIT)->get(), $store)];
        }

        $alternatives = $alternativeIds ? $this->storeListings($store->id, $search)->whereIn('item_id', $alternativeIds)->get() : collect();
        $others = $search ? $this->storeListings($store->id, $search)->whereNotIn('item_id', array_filter([...$alternativeIds, $forItemId]))->limit(self::SEARCH_LIMIT)->get() : collect();

        return [
            'alternatives' => $this->medicineRows($alternatives, $store),
            'others' => $this->medicineRows($others, $store),
        ];
    }

    public function sellsItem(int $storeId, mixed $itemId): bool
    {
        return $this->storeListings($storeId, null)->where('item_id', $itemId)->exists();
    }

    public function listingLine(int $storeId, mixed $itemId, ?string $variant, bool $requireVariant = true): ?array
    {
        $listing = $this->storeListings($storeId, null)->where('item_id', $itemId)->first();

        if (! $listing) {
            return null;
        }

        $variations = collect($listing->variations ?? []);

        if ($requireVariant && $variations->isNotEmpty() && $variant === null) {
            return null;
        }

        $variation = $variant !== null ? $variations->firstWhere('type', $variant) : null;

        if ($variant !== null && ! $variation) {
            return null;
        }

        return [
            'item_id' => $listing->item_id,
            'variant' => $variant,
            'name' => $listing->item?->name,
            'price' => (float) ($variation['price'] ?? $listing->price),
            'discount' => (float) $listing->discount,
            'discount_type' => $listing->discount_type,
            'stock' => (int) ($variation['stock'] ?? $listing->stock),
        ];
    }

    public function submit(PrescriptionRequest $prescriptionRequest, Store $store, array $available, array $unavailable): ?PrescriptionOffer
    {
        $offer = DB::transaction(function () use ($prescriptionRequest, $store, $available, $unavailable) {
            $locked = PrescriptionRequest::whereKey($prescriptionRequest->id)
                ->with(['offers' => fn ($offers) => $offers->where('store_id', $store->id)])
                ->lockForUpdate()
                ->first();

            if (! $locked || app(PrescriptionRequestService::class)->offerBlockedReason($locked, $store)) {
                return null;
            }

            if ($shortage = $this->stockShortage($store->id, array_merge($available, ...array_column($unavailable, 'alternatives')))) {
                throw ValidationException::withMessages(['available' => $shortage]);
            }

            $offer = PrescriptionOffer::create([
                'prescription_request_id' => $prescriptionRequest->id,
                'store_id' => $store->id,
                'status' => PrescriptionOffer::STATUS_SUBMITTED,
                'stock_reserved' => true,
            ]);

            foreach ($available as $line) {
                $this->createLine($offer, PrescriptionOfferItem::TYPE_AVAILABLE, $line);
            }

            foreach ($unavailable as $line) {
                $parent = $this->createLine($offer, PrescriptionOfferItem::TYPE_UNAVAILABLE, $line);

                foreach ($line['alternatives'] as $alternative) {
                    $this->createLine($offer, PrescriptionOfferItem::TYPE_ALTERNATIVE, $alternative, $parent->id);
                }
            }

            $this->moveStock($store->id, $offer->load('lines')->lines, 1);

            return $offer;
        });

        if ($offer) {
            $distance = $this->roadDistanceKm($store, $prescriptionRequest);
            $offer->update(['distance' => $distance, 'delivery_fee' => $this->deliveryFee($prescriptionRequest, $store, $distance)]);
            PrescriptionOfferSubmitted::dispatch($offer);
        }

        return $offer;
    }

    public function orderLines(int $userId, int $storeId, mixed $offerId, array $lineIds): ?Collection
    {
        $offer = PrescriptionOffer::with('lines')
            ->whereKey($offerId)
            ->where('store_id', $storeId)
            ->where('status', PrescriptionOffer::STATUS_SUBMITTED)
            ->whereHas('prescriptionRequest', fn ($request) => $request->where('user_id', $userId)
                ->whereIn('status', [PrescriptionRequest::STATUS_PENDING, PrescriptionRequest::STATUS_ASSIGNED]))
            ->first();

        $lineIds = array_unique(array_map('intval', $lineIds));
        $lines = $offer?->lines->whereIn('id', $lineIds)->whereIn('type', [PrescriptionOfferItem::TYPE_AVAILABLE, PrescriptionOfferItem::TYPE_ALTERNATIVE]);

        return $lines && $lines->isNotEmpty() && $lines->count() === count($lineIds) ? $lines->values() : null;
    }

    public function checkoutItems(int $userId, int $storeId, mixed $offerId, array $lineIds, ?Store $store = null): array
    {
        $lines = $this->orderLines(userId: $userId, storeId: $storeId, offerId: $offerId, lineIds: $lineIds);

        if (! $lines) {
            return [];
        }

        $lines->load(['item.storage', 'item.unit', 'item.pharmacy_item_details']);

        return $lines->map(fn (PrescriptionOfferItem $line) => $this->lineRow($line, $store))->all();
    }

    public function approveForOrder(mixed $offerId, Collection $orderedLines): bool
    {
        $offer = PrescriptionOffer::with('lines')->find($offerId);
        $prescriptionRequest = $offer
            ? PrescriptionRequest::whereKey($offer->prescription_request_id)->lockForUpdate()->first()
            : null;

        if (! $prescriptionRequest || ! in_array($prescriptionRequest->status, [PrescriptionRequest::STATUS_PENDING, PrescriptionRequest::STATUS_ASSIGNED], true)) {
            return false;
        }

        $prescriptionRequest->update(['status' => PrescriptionRequest::STATUS_APPROVED]);
        $offer->update(['status' => PrescriptionOffer::STATUS_APPROVED]);
        $this->releaseStock($offer, $offer->lines->whereNotIn('id', $orderedLines->pluck('id')));

        $otherOffers = PrescriptionOffer::with('lines')
            ->where('prescription_request_id', $prescriptionRequest->id)
            ->whereKeyNot($offer->id)
            ->where('status', PrescriptionOffer::STATUS_SUBMITTED)
            ->get();

        foreach ($otherOffers as $otherOffer) {
            $otherOffer->update(['status' => PrescriptionOffer::STATUS_NOT_ACCEPTED]);
            $this->releaseStock($otherOffer);
        }

        return true;
    }

    public function labelOrderLines(iterable $details): void
    {
        $details = collect($details);
        $ids = $details->pluck('prescription_offer_item_id')->filter()->unique();

        if ($ids->isEmpty()) {
            return;
        }

        $lines = PrescriptionOfferItem::with(['parent.item', 'item.pharmacy_item_details.medicine_form.translations'])->whereKey($ids)->get()->keyBy('id');
        $seen = [];

        foreach ($details as $detail) {
            $line = $lines->get($detail->prescription_offer_item_id);

            if (! $line) {
                continue;
            }

            // The order-time copy of the item: its variations are the store's, as sold.
            $snapshot = is_array($detail->item_details) ? $detail->item_details : (json_decode((string) $detail->item_details, true) ?: []);
            $variations = is_array($snapshot['variations'] ?? null) ? $snapshot['variations'] : [];

            $detail->setAttribute('prescription_line', [
                'type' => $line->type,
                'alternative_for' => $line->parent ? ($line->parent->name ?? $line->parent->item?->name) : null,
                'first' => ! isset($seen[$line->type]),
                'strength' => $line->item?->pharmacy_item_details?->strength,
                'medicine_form' => $line->item?->pharmacy_item_details?->medicine_form?->name,
                'unit_type' => $snapshot['unit_type'] ?? null,
                'has_variant' => count($variations),
                'variations' => $variations,
            ]);
            $seen[$line->type] = true;
        }
    }

    public function requestCoverage(mixed $offerId, mixed $latitude = null, mixed $longitude = null): array
    {
        $offer = PrescriptionOffer::with(['prescriptionRequest', 'store'])->find($offerId);
        $prescriptionRequest = $offer?->prescriptionRequest;
        $address = $prescriptionRequest?->address ?? [];

        $moved = $prescriptionRequest && is_numeric($latitude) && is_numeric($longitude)
            && (abs((float) $latitude - (float) $prescriptionRequest->latitude) > 0.0001 || abs((float) $longitude - (float) $prescriptionRequest->longitude) > 0.0001);

        if ($moved) {
            $relocated = $prescriptionRequest->replicate();
            $relocated->latitude = $latitude;
            $relocated->longitude = $longitude;
        }

        return array_filter([
            'distance' => $moved ? $this->roadDistanceKm($offer->store, $relocated) : $offer?->distance,
            'area_id' => $moved ? null : ($address['area_id'] ?? null),
            'zip_code_id' => $moved ? null : ($address['zip_code_id'] ?? null),
            'delivery_instruction' => $address['delivery_instruction'] ?? null,
        ]);
    }

    public function orderAttachments(mixed $offerId): array
    {
        $images = PrescriptionOffer::with('prescriptionRequest')->find($offerId)?->prescriptionRequest?->images ?? [];

        return collect($images)
            ->filter(fn (array $image) => Storage::disk($image['storage'] ?? 'public')->exists(PrescriptionRequest::IMAGE_DIR.'/'.$image['img']))
            ->map(function (array $image) {
                $disk = $image['storage'] ?? 'public';
                $name = now()->toDateString().'-'.uniqid().'.'.pathinfo($image['img'], PATHINFO_EXTENSION);
                Storage::disk($disk)->copy(PrescriptionRequest::IMAGE_DIR.'/'.$image['img'], 'order/'.$name);

                return ['img' => $name, 'storage' => $disk];
            })
            ->values()
            ->all();
    }

    public function releaseStock(PrescriptionOffer $offer, ?iterable $lines = null): void
    {
        if (! $offer->stock_reserved) {
            return;
        }

        $this->moveStock($offer->store_id, $lines ?? $offer->lines, -1);
        $offer->update(['stock_reserved' => false]);
    }

    private function stockShortage(int $storeId, array $lines): ?string
    {
        $needed = [];

        foreach ($lines as $line) {
            $key = $line['item_id'].'|'.($line['variant'] ?? '');
            $needed[$key] = ($needed[$key] ?? 0) + (int) $line['quantity'];
        }

        $listings = PharmacyStoreItem::with('item')
            ->where('store_id', $storeId)
            ->whereIn('item_id', array_map(fn ($key) => (int) explode('|', $key)[0], array_keys($needed)))
            ->lockForUpdate()
            ->get()
            ->keyBy('item_id');

        foreach ($needed as $key => $quantity) {
            [$itemId, $variant] = explode('|', $key, 2);
            $listing = $listings->get((int) $itemId);
            $stock = $variant !== ''
                ? (int) (collect($listing?->variations ?? [])->firstWhere('type', $variant)['stock'] ?? 0)
                : (int) ($listing?->stock ?? 0);

            if ($quantity > $stock) {
                return translate('messages.Quantity is more than your stock').': '.($listing?->item?->name ?? $itemId).' ('.$stock.')';
            }
        }

        return null;
    }

    public function offerDetails(PrescriptionOffer $offer, PrescriptionRequest $prescriptionRequest, ?float $distanceKm = null): array
    {
        $offer->loadMissing(['store.storage', 'store.discount', 'lines.item.unit', 'lines.item.pharmacy_item_details']);
        $lines = $offer->lines;
        $available = $lines->where('type', PrescriptionOfferItem::TYPE_AVAILABLE)->values();
        $subtotal = $this->availableSubtotal($offer);
        $deliveryFee = $this->customerDeliveryFee($offer, $prescriptionRequest, $distanceKm);

        return array_merge($this->offerSummary($offer, $prescriptionRequest, $distanceKm), [
            'available_items' => $available->map(fn (PrescriptionOfferItem $line) => $this->lineRow($line, $offer->store))->all(),
            'unavailable_items' => $lines->where('type', PrescriptionOfferItem::TYPE_UNAVAILABLE)->values()->map(fn (PrescriptionOfferItem $line) => array_merge($this->lineRow($line, $offer->store), [
                'alternatives' => $lines->where('parent_id', $line->id)->values()->map(fn (PrescriptionOfferItem $alternative) => $this->lineRow($alternative, $offer->store))->all(),
            ]))->all(),
            'subtotal' => $subtotal,
            'total' => round($subtotal + ($deliveryFee ?? 0), 2),
        ]);
    }

    public function offerSummary(PrescriptionOffer $offer, PrescriptionRequest $prescriptionRequest, ?float $distanceKm = null): array
    {
        $store = $offer->store;
        [$minDelivery, $maxDelivery] = app(EtaService::class)->parseDeliveryTime($store?->delivery_time);

        return [
            'id' => $offer->id,
            'status' => $offer->status,
            'store' => [
                'id' => $store?->id,
                'name' => $store?->name,
                'logo_full_url' => $store?->logo_full_url,
                'avg_rating' => $this->averageRating($store),
                'rating_count' => (int) ($store?->rating_count ?? 0),
            ],
            'delivery_fee' => $this->customerDeliveryFee($offer, $prescriptionRequest, $distanceKm),
            'delivery_time' => $store?->delivery_time,
            'min_delivery_time' => (int) $minDelivery,
            'max_delivery_time' => (int) $maxDelivery,
            'available_count' => $offer->lines->where('type', PrescriptionOfferItem::TYPE_AVAILABLE)->count(),
            'unavailable_count' => $offer->lines->where('type', PrescriptionOfferItem::TYPE_UNAVAILABLE)->count(),
            'alternative_count' => $offer->lines->where('type', PrescriptionOfferItem::TYPE_ALTERNATIVE)->count(),
            'created_at' => $offer->created_at?->toDateTimeString(),
        ];
    }

    private function customerDeliveryFee(PrescriptionOffer $offer, PrescriptionRequest $prescriptionRequest, ?float $distanceKm): ?float
    {
        $fee = $this->deliveryFee($prescriptionRequest, $offer->store, $offer->distance ?? $distanceKm);

        if ($fee === null) {
            return null;
        }

        $subtotal = $this->availableSubtotal($offer);
        $effective = $this->effectiveFee($fee, $offer->store, $subtotal);

        if ($effective['is_free']) {
            return 0.0;
        }

        $proService = app(ProCustomerSubscriptionService::class);
        $moduleType = $offer->store?->module_type;
        $proDelivery = $proService->applyProCustomerDeliveryFee(
            proOffer: $proService->getProCustomerOffer(userId: $prescriptionRequest->user_id, moduleType: $moduleType),
            deliveryCharge: $effective['fee'],
            totalPrice: $subtotal,
            moduleType: $moduleType,
        );

        return round($proDelivery['delivery_charge'], 2);
    }

    private function availableSubtotal(PrescriptionOffer $offer): float
    {
        $storeWide = app(PharmacyStoreItemService::class)->storeWideRunning($offer->store);

        return round($offer->lines->where('type', PrescriptionOfferItem::TYPE_AVAILABLE)->sum(fn (PrescriptionOfferItem $line) => $this->linePrice($line, $storeWide) * $line->quantity), 2);
    }

    public function deliveryFee(PrescriptionRequest $prescriptionRequest, ?Store $store, ?float $distanceKm): ?float
    {
        if (! $store || $prescriptionRequest->order_type === 'take_away') {
            return 0.0;
        }

        if ($distanceKm === null) {
            return null;
        }

        $store->loadMissing('zone');
        $moduleZone = $store->zone?->modules()->where('modules.id', $store->module_id)->first();

        if ($store->sub_self_delivery != 1 && ! $moduleZone) {
            return 0.0;
        }

        $quote = app(DeliveryChargeService::class)->quote([
            'order_type' => 'delivery',
            'distance' => $distanceKm,
            'store' => $store,
            'module_zone_pivot' => $moduleZone?->pivot,
            'area_id' => $prescriptionRequest->address['area_id'] ?? null,
            'zip_code_id' => $prescriptionRequest->address['zip_code_id'] ?? null,
            'surge' => app(SurgePriceService::class)->resolve($store->zone_id, $store->module_id, now()),
        ]);

        return round((float) $quote['delivery_charge'], 2);
    }

    private function roadDistanceKm(Store $store, PrescriptionRequest $prescriptionRequest): ?float
    {
        if ($prescriptionRequest->order_type === 'take_away') {
            return null;
        }

        $route = app(MapService::class)->routeMatrix(
            ['lat' => (float) $store->latitude, 'lng' => (float) $store->longitude],
            ['lat' => (float) $prescriptionRequest->latitude, 'lng' => (float) $prescriptionRequest->longitude],
            'DRIVE',
        );

        $metres = $route['distanceMeters'] ?? Store::withoutGlobalScopes()->whereKey($store->id)
            ->selectRaw('ST_Distance_Sphere(point(longitude, latitude), point(?, ?)) as straight_line', [(float) $prescriptionRequest->longitude, (float) $prescriptionRequest->latitude])
            ->value('straight_line');

        return is_numeric($metres) ? round($metres / 1000, 3) : null;
    }

    private function moveStock(int $storeId, iterable $lines, int $sign): void
    {
        foreach ($lines as $line) {
            if ($line->item_id && $line->type !== PrescriptionOfferItem::TYPE_UNAVAILABLE) {
                app(PharmacyStoreItemService::class)->adjustStock($storeId, $line->item_id, $line->variant, $sign * $line->quantity);
            }
        }
    }

    private function createLine(PrescriptionOffer $offer, string $type, array $line, ?int $parentId = null): PrescriptionOfferItem
    {
        $snapshot = isset($line['item_id'])
            ? $this->listingLine($offer->store_id, $line['item_id'], $line['variant'] ?? null, requireVariant: $type !== PrescriptionOfferItem::TYPE_UNAVAILABLE)
            : null;

        return PrescriptionOfferItem::create([
            'prescription_offer_id' => $offer->id,
            'parent_id' => $parentId,
            'type' => $type,
            'item_id' => $snapshot['item_id'] ?? null,
            'variant' => $snapshot['variant'] ?? null,
            'name' => $snapshot['name'] ?? $line['name'] ?? null,
            'quantity' => $type === PrescriptionOfferItem::TYPE_UNAVAILABLE ? null : $line['quantity'],
            'price' => $snapshot['price'] ?? null,
            'discount' => $snapshot['discount'] ?? 0,
            'discount_type' => $snapshot['discount_type'] ?? 'percent',
        ]);
    }

    private function linePrice(PrescriptionOfferItem $line, bool $storeWide): ?float
    {
        return $storeWide ? $line->price : $line->discountedPrice();
    }

    private function lineRow(PrescriptionOfferItem $line, ?Store $store): array
    {
        $item = $line->item;
        $storeWide = app(PharmacyStoreItemService::class)->storeWideRunning($store);
        $price = $this->linePrice($line, $storeWide);

        return [
            'id' => $line->id,
            'item_id' => $line->item_id,
            'name' => $line->name,
            'image_full_url' => $item?->image_full_url,
            'unit_type' => $item?->unit?->unit,
            'strength' => $item?->pharmacy_item_details?->strength,
            'variant' => $line->variant,
            'quantity' => $line->quantity,
            'base_price' => $line->price,
            'discount' => $storeWide ? 0 : $line->discount,
            'discount_type' => $line->discount_type,
            'price' => $price,
            'discounted_price' => $price,
        ];
    }

    private function storeListings(int $storeId, ?string $search): Builder
    {
        return PharmacyStoreItem::withoutGlobalScopes()
            ->with(['item' => fn ($item) => $item->with(['unit', 'pharmacy_item_details', 'generic'])])
            ->where('pharmacy_store_items.store_id', $storeId)
            ->where('pharmacy_store_items.status', 1)
            ->whereHas('item', fn ($item) => $item->where('status', 1)->where('is_approved', 1)
                ->when($search, fn ($query) => $query->search($search, ['translations' => 'value', 'generic' => 'generic_name'], 'name', false)));
    }

    private function medicineRows(Collection $listings, Store $store): array
    {
        $storeWide = app(PharmacyStoreItemService::class)->storeWideRunning($store);

        return $listings->flatMap(function (PharmacyStoreItem $listing) use ($store, $storeWide) {
            $item = $listing->item;
            $base = [
                'item_id' => $listing->item_id,
                'name' => $item?->name,
                'image_full_url' => $item?->image_full_url,
                'subtitle' => collect([$item?->pharmacy_item_details?->strength, $item?->generic->first()?->generic_name])->filter()->implode(' · '),
                'unit_type' => $item?->unit?->unit,
                'discount' => $storeWide ? 0.0 : (float) $listing->discount,
                'discount_type' => $listing->discount_type,
            ];

            $variations = $listing->variations ?: [['type' => null, 'price' => $listing->price, 'stock' => $listing->stock]];

            return array_map(function (array $variation) use ($base, $store) {
                $discounted = app(PharmacyStoreItemService::class)->discountedPrice((float) $variation['price'], $base['discount'], $base['discount_type'], $store);

                return array_merge($base, [
                    'variant' => $variation['type'],
                    'price' => (float) $variation['price'],
                    'price_label' => Helpers::format_currency((float) $variation['price']),
                    'discounted_price' => $discounted,
                    'discounted_price_label' => $discounted < (float) $variation['price'] ? Helpers::format_currency($discounted) : null,
                    'stock' => (int) $variation['stock'],
                ]);
            }, $variations);
        })->values()->all();
    }

    private function averageRating(?Store $store): float
    {
        $counts = $store?->rating ?? [];
        $total = array_sum($counts);

        if (! $total) {
            return 0.0;
        }

        return round((5 * $counts[0] + 4 * $counts[1] + 3 * $counts[2] + 2 * $counts[3] + $counts[4]) / $total, 1);
    }
}
