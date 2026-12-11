<?php

namespace App\Services\Prescription;

use App\CentralLogics\Helpers;
use App\Events\Prescription\PrescriptionRequestAssigned;
use App\Events\Prescription\PrescriptionRequestCancelled;
use App\Events\Prescription\PrescriptionRequestCreated;
use App\Models\PrescriptionOffer;
use App\Models\PrescriptionOfferItem;
use App\Models\PrescriptionRequest;
use App\Models\Store;
use App\Models\UserFile;
use App\Models\Zone;
use App\Services\BaseService;
use App\Services\Customer\UserFileService;
use App\Services\Item\PharmacyStoreItemService;
use App\Support\Storage\FileStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PrescriptionRequestService extends BaseService
{
    public const MAX_IMAGES = 5;

    public const ORDER_TYPES = ['delivery', 'take_away'];

    public const EXPORT_LIMIT = 10000;

    public function create(int $userId, int $moduleId, int $zoneId, array $data): PrescriptionRequest
    {
        $images = array_merge(
            array_map(fn ($file) => ['img' => FileStorage::upload(PrescriptionRequest::IMAGE_DIR.'/', $file), 'storage' => FileStorage::getDisk()], $data['images']),
            $this->copySavedImages($userId, $data['saved_images']),
        );

        $prescriptionRequest = PrescriptionRequest::create([
            'user_id' => $userId,
            'module_id' => $moduleId,
            'zone_id' => $zoneId,
            'order_type' => $data['order_type'],
            'images' => $images,
            'instructions' => $data['instructions'],
            'address' => $data['address'],
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'status' => PrescriptionRequest::STATUS_PENDING,
        ]);

        PrescriptionRequestCreated::dispatch($prescriptionRequest);

        return $prescriptionRequest;
    }

    public function getCustomerList(int $userId, array $paginate = []): LengthAwarePaginator
    {
        return PrescriptionRequest::where('user_id', $userId)
            ->whereNotIn('status', [PrescriptionRequest::STATUS_CANCELLED, PrescriptionRequest::STATUS_APPROVED])
            ->with(['offers.store.storage', 'offers.store.store_sub', 'offers.store.discount', 'offers.lines'])
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function findForCustomer(int $userId, mixed $id): ?PrescriptionRequest
    {
        return PrescriptionRequest::where('user_id', $userId)
            ->with(['offers.store.storage', 'offers.store.store_sub', 'offers.store.discount', 'offers.lines'])
            ->find($id);
    }

    public function cancel(PrescriptionRequest $prescriptionRequest): void
    {
        DB::transaction(function () use ($prescriptionRequest) {
            PrescriptionRequest::whereKey($prescriptionRequest->id)->lockForUpdate()->first()?->update([
                'status' => PrescriptionRequest::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ]);

            PrescriptionOffer::with('lines')
                ->where('prescription_request_id', $prescriptionRequest->id)
                ->where('status', PrescriptionOffer::STATUS_SUBMITTED)
                ->get()
                ->each(fn (PrescriptionOffer $offer) => app(PrescriptionOfferService::class)->releaseStock($offer));
        });

        $prescriptionRequest->refresh();

        PrescriptionRequestCancelled::dispatch($prescriptionRequest);
    }

    public function eligibleStores(PrescriptionRequest $prescriptionRequest): Builder
    {
        return Store::where('module_id', $prescriptionRequest->module_id)
            ->where('zone_id', $prescriptionRequest->zone_id)
            ->where('status', 1)
            ->where('prescription_order', 1)
            ->where($prescriptionRequest->order_type === 'take_away' ? 'take_away' : 'delivery', 1);
    }

    public function getStoreList(Store $store, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storeQuery($store)
            ->with(['customer.storage', 'offers' => fn ($offers) => $offers->where('store_id', $store->id)])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereHas('customer', fn ($customer) => $customer->search($search, [], ['f_name', 'l_name', 'phone'], false)))
            ->when($filters['status'] ?? null, fn ($query, $status) => $this->filterByStoreStatus($query, $store, $status))
            ->when(in_array($filters['order_type'] ?? null, self::ORDER_TYPES, true), fn ($query) => $query->where('prescription_requests.order_type', $filters['order_type']))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('prescription_requests.created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('prescription_requests.created_at', '<=', $to))
            ->latest('prescription_requests.id')
            ->paginate($this->pageSize($paginate), ['prescription_requests.*'], 'page', $this->pageNumber($paginate));
    }

    public function getStoreExportRows(Store $store, array $filters = []): Collection
    {
        $store->loadMissing('discount');
        $requests = $this->getStoreList($store, $filters, ['per_page' => self::EXPORT_LIMIT, 'page' => 1])->getCollection();
        $requests->load(['offers' => fn ($offers) => $offers->where('store_id', $store->id)->with('lines')]);

        return $requests->values()->map(function (PrescriptionRequest $prescriptionRequest, int $index) use ($store) {
            $offer = $this->storeOffer($prescriptionRequest, $store->id);
            $available = $offer?->lines->where('type', PrescriptionOfferItem::TYPE_AVAILABLE);

            return array_merge($this->exportBaseRow($prescriptionRequest, $index), [
                translate('messages.Status') => $this->statusLabel($this->storeStatus($prescriptionRequest, $store->id)),
                translate('Status Date') => $this->exportDate($this->storeStatusDate($prescriptionRequest, $store->id)),
                translate('Available Items') => $offer ? $available->count() : '',
                translate('Unavailable Items') => $offer ? $offer->lines->where('type', PrescriptionOfferItem::TYPE_UNAVAILABLE)->count() : '',
                translate('Alternative Items') => $offer ? $offer->lines->where('type', PrescriptionOfferItem::TYPE_ALTERNATIVE)->count() : '',
                translate('Offer Subtotal') => $offer ? Helpers::format_currency($available->sum(fn (PrescriptionOfferItem $line) => app(PharmacyStoreItemService::class)->discountedPrice((float) $line->price, (float) $line->discount, $line->discount_type, $store) * $line->quantity)) : '',
            ]);
        });
    }

    public function findForStore(Store $store, mixed $id): ?PrescriptionRequest
    {
        return $this->storeQuery($store)
            ->with(['customer.storage', 'offers' => fn ($offers) => $offers->where('store_id', $store->id)->with('lines.item')])
            ->find($id);
    }

    public function storeStatus(PrescriptionRequest $prescriptionRequest, int $storeId): string
    {
        $offer = $this->storeOffer($prescriptionRequest, $storeId);

        return match (true) {
            $prescriptionRequest->status === PrescriptionRequest::STATUS_CANCELLED => PrescriptionRequest::STATUS_CANCELLED,
            $offer !== null => $offer->status,
            $prescriptionRequest->assigned_store_id === $storeId => PrescriptionRequest::STATUS_ASSIGNED,
            default => PrescriptionRequest::STATUS_PENDING,
        };
    }

    public function storeStatusDate(PrescriptionRequest $prescriptionRequest, int $storeId): ?Carbon
    {
        return match ($this->storeStatus($prescriptionRequest, $storeId)) {
            PrescriptionRequest::STATUS_CANCELLED => $prescriptionRequest->cancelled_at,
            PrescriptionRequest::STATUS_ASSIGNED => $prescriptionRequest->assigned_at,
            PrescriptionRequest::STATUS_PENDING => null,
            default => $this->storeOffer($prescriptionRequest, $storeId)?->updated_at,
        };
    }

    public function storeOffer(PrescriptionRequest $prescriptionRequest, int $storeId): ?PrescriptionOffer
    {
        return $prescriptionRequest->offers->firstWhere('store_id', $storeId);
    }

    public function offerBlockedReason(PrescriptionRequest $prescriptionRequest, Store $store): ?string
    {
        return match (true) {
            $prescriptionRequest->status === PrescriptionRequest::STATUS_CANCELLED => translate('messages.The customer cancelled this prescription request'),
            $this->storeOffer($prescriptionRequest, $store->id) !== null => translate('messages.You have already sent an offer for this request'),
            $prescriptionRequest->status === PrescriptionRequest::STATUS_ASSIGNED && $prescriptionRequest->assigned_store_id !== $store->id => translate('messages.The admin assigned this request to another pharmacy'),
            $prescriptionRequest->status === PrescriptionRequest::STATUS_APPROVED => translate('messages.The customer already chose an offer for this request'),
            default => null,
        };
    }

    public function storeRow(PrescriptionRequest $prescriptionRequest, Store $store): array
    {
        $customer = $prescriptionRequest->customer;

        return [
            'id' => $prescriptionRequest->id,
            'images' => $prescriptionRequest->imageUrls(),
            'order_type' => $prescriptionRequest->order_type,
            'created_at' => $prescriptionRequest->created_at?->toDateTimeString(),
            'customer' => [
                'id' => $customer?->id,
                'name' => trim(($customer?->f_name ?? '').' '.($customer?->l_name ?? '')),
                'phone' => $customer?->phone,
                'image_full_url' => $customer?->image_full_url,
            ],
            'status' => $this->storeStatus($prescriptionRequest, $store->id),
            'status_date' => $this->storeStatusDate($prescriptionRequest, $store->id)?->toDateTimeString(),
        ];
    }

    public function storeDetail(PrescriptionRequest $prescriptionRequest, Store $store): array
    {
        $offer = $this->storeOffer($prescriptionRequest, $store->id);
        $blockedReason = $this->offerBlockedReason($prescriptionRequest, $store);

        return array_merge($this->storeRow($prescriptionRequest, $store), [
            'instructions' => $prescriptionRequest->instructions,
            'address' => $prescriptionRequest->address,
            'can_submit_offer' => $blockedReason === null,
            'offer_blocked_reason' => $blockedReason,
            'offer' => $offer ? app(PrescriptionOfferService::class)->offerDetails($offer, $prescriptionRequest) : null,
        ]);
    }

    public function getAdminList(int $moduleId, ?int $adminZoneId, array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->adminQuery($moduleId, $adminZoneId)
            ->with('customer.storage')
            ->withCount('offers')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->whereHas('customer', fn ($customer) => $customer->search($search, [], ['f_name', 'l_name', 'phone'], false)))
            ->when(in_array($filters['status'] ?? null, [PrescriptionRequest::STATUS_PENDING, PrescriptionRequest::STATUS_ASSIGNED, PrescriptionRequest::STATUS_APPROVED, PrescriptionRequest::STATUS_CANCELLED], true), fn ($query) => $query->where('status', $filters['status']))
            ->when(is_numeric($filters['zone_id'] ?? null), fn ($query) => $query->where('zone_id', $filters['zone_id']))
            ->when(in_array($filters['order_type'] ?? null, self::ORDER_TYPES, true), fn ($query) => $query->where('order_type', $filters['order_type']))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->latest('id')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getAdminExportRows(int $moduleId, ?int $adminZoneId, array $filters = []): Collection
    {
        $requests = $this->getAdminList($moduleId, $adminZoneId, $filters, ['per_page' => self::EXPORT_LIMIT, 'page' => 1])->getCollection();
        $requests->load(['zone', 'assignedStore', 'offers.store']);

        return $requests->values()->map(fn (PrescriptionRequest $prescriptionRequest, int $index) => array_merge($this->exportBaseRow($prescriptionRequest, $index), [
            translate('messages.Zone') => $prescriptionRequest->zone?->name,
            translate('Offered By Stores') => $prescriptionRequest->offers_count,
            translate('Offer Stores') => $prescriptionRequest->offers->map(fn (PrescriptionOffer $offer) => $offer->store?->name.' ('.$this->statusLabel($offer->status).')')->implode(', '),
            translate('Assigned Store') => $prescriptionRequest->assignedStore?->name,
            translate('Assigned Date') => $this->exportDate($prescriptionRequest->assigned_at),
            translate('messages.Status') => $this->statusLabel($prescriptionRequest->status),
            translate('Cancelled Date') => $this->exportDate($prescriptionRequest->cancelled_at),
        ]));
    }

    public function adminCount(int $moduleId, ?int $adminZoneId): int
    {
        return $this->adminQuery($moduleId, $adminZoneId)->count();
    }

    public function storeCount(Store $store): int
    {
        return $this->storeQuery($store)->count();
    }

    public function filterCount(array $filters): int
    {
        return count(array_filter([
            $filters['status'] ?? null,
            $filters['order_type'] ?? null,
            $filters['zone_id'] ?? null,
            ($filters['from'] ?? null) ?: ($filters['to'] ?? null),
        ], fn ($value) => $value !== null && $value !== ''));
    }

    public function exportFilterInfo(array $filters, bool $withZone = false): array
    {
        $info = [
            translate('messages.Status') => ($filters['status'] ?? null) ? $this->statusLabel($filters['status']) : translate('messages.All'),
            translate('Order Type') => in_array($filters['order_type'] ?? null, self::ORDER_TYPES, true) ? $this->orderTypeLabel($filters['order_type']) : translate('messages.All'),
        ];

        if ($withZone) {
            $info[translate('messages.Zone')] = is_numeric($filters['zone_id'] ?? null) ? (Zone::whereKey($filters['zone_id'])->value('name') ?? translate('messages.All')) : translate('messages.All');
        }

        $info[translate('Date Range')] = ($filters['from'] ?? null) || ($filters['to'] ?? null)
            ? ($filters['from'] ?? translate('N/A')).' - '.($filters['to'] ?? translate('N/A'))
            : translate('N/A');

        return $info;
    }

    public function statusLabel(string $status): string
    {
        return translate(ucwords(str_replace('_', ' ', $status)));
    }

    public function orderTypeLabel(string $orderType): string
    {
        return $orderType === 'take_away' ? translate('messages.Take away') : translate('messages.Home delivery');
    }

    private function exportBaseRow(PrescriptionRequest $prescriptionRequest, int $index): array
    {
        return [
            translate('messages.SL') => $index + 1,
            translate('Request ID') => $prescriptionRequest->id,
            translate('Request Date') => $this->exportDate($prescriptionRequest->created_at),
            translate('messages.Customer') => trim(($prescriptionRequest->customer?->f_name ?? '').' '.($prescriptionRequest->customer?->l_name ?? '')),
            translate('messages.Phone') => $prescriptionRequest->customer?->phone,
            translate('Order Type') => $this->orderTypeLabel($prescriptionRequest->order_type),
            translate('Delivery Address') => $prescriptionRequest->order_type === 'delivery' ? ($prescriptionRequest->address['address'] ?? '') : '',
            translate('Instructions') => $prescriptionRequest->instructions,
            translate('Prescription Images') => count($prescriptionRequest->images ?? []),
        ];
    }

    private function exportDate(?Carbon $date): string
    {
        return $date ? $date->format('d M Y, h:i A') : '';
    }

    public function findForAdmin(int $moduleId, ?int $adminZoneId, mixed $id): ?PrescriptionRequest
    {
        return $this->adminQuery($moduleId, $adminZoneId)
            ->with(['customer.storage', 'assignedStore.storage', 'offers.store.storage', 'offers.store.discount', 'offers.lines.item.unit', 'offers.lines.item.pharmacy_item_details'])
            ->find($id);
    }

    public function assign(PrescriptionRequest $prescriptionRequest, int $storeId): ?string
    {
        $error = DB::transaction(function () use ($prescriptionRequest, $storeId) {
            $locked = PrescriptionRequest::whereKey($prescriptionRequest->id)->withCount('offers')->lockForUpdate()->first();

            $error = match (true) {
                ! $locked || $locked->status !== PrescriptionRequest::STATUS_PENDING => translate('messages.Only a pending prescription request can be assigned'),
                $locked->offers_count > 0 => translate('messages.This request already has an offer, so it cannot be assigned'),
                ! $this->eligibleStores($locked)->whereKey($storeId)->exists() => translate('messages.Choose a pharmacy in this zone that accepts prescription requests'),
                default => null,
            };

            if ($error === null) {
                $locked->update([
                    'status' => PrescriptionRequest::STATUS_ASSIGNED,
                    'assigned_store_id' => $storeId,
                    'assigned_at' => now(),
                ]);
            }

            return $error;
        });

        if ($error === null) {
            PrescriptionRequestAssigned::dispatch($prescriptionRequest->refresh());
        }

        return $error;
    }

    public function unseenAssigned(Store $store, int $lastSeenAt): ?PrescriptionRequest
    {
        return PrescriptionRequest::where('assigned_store_id', $store->id)
            ->where('status', PrescriptionRequest::STATUS_ASSIGNED)
            ->where('assigned_at', '>', Carbon::createFromTimestamp($lastSeenAt, config('app.timezone')))
            ->whereDoesntHave('offers', fn ($offers) => $offers->where('store_id', $store->id))
            ->latest('assigned_at')
            ->first(['id', 'assigned_at']);
    }

    public function unseenPending(Store $store, int $lastSeenAt): ?PrescriptionRequest
    {
        return $this->storeQuery($store)
            ->where('status', PrescriptionRequest::STATUS_PENDING)
            ->where('created_at', '>', Carbon::createFromTimestamp($lastSeenAt, config('app.timezone')))
            ->whereDoesntHave('offers', fn ($offers) => $offers->where('store_id', $store->id))
            ->latest('created_at')
            ->first(['id', 'created_at']);
    }

    public function savedImageExists(int $userId, string $fileName): bool
    {
        $savedFile = UserFile::where('user_id', $userId)->where('type', UserFileService::PRESCRIPTION_TYPE)->where('file_name', $fileName)->first();

        return $savedFile !== null && Storage::disk($savedFile->storage ?? FileStorage::getDisk())->exists('order/saved_files/'.$savedFile->file_name);
    }

    public function hasEligibleStores(int $moduleId, int $zoneId, string $orderType): bool
    {
        return $this->eligibleStores(new PrescriptionRequest(['module_id' => $moduleId, 'zone_id' => $zoneId, 'order_type' => $orderType]))->exists();
    }

    private function adminQuery(int $moduleId, ?int $adminZoneId): Builder
    {
        return PrescriptionRequest::where('module_id', $moduleId)
            ->when($adminZoneId, fn ($query) => $query->where('zone_id', $adminZoneId));
    }

    private function storeQuery(Store $store): Builder
    {
        $supportedTypes = array_keys(array_filter(['delivery' => $store->delivery, 'take_away' => $store->take_away]));

        return PrescriptionRequest::query()->where(fn ($query) => $query
            ->whereHas('offers', fn ($offers) => $offers->where('store_id', $store->id))
            ->orWhere('assigned_store_id', $store->id)
            ->when($store->status && $store->prescription_order && $supportedTypes, fn ($open) => $open->orWhere(fn ($pending) => $pending
                ->where('status', PrescriptionRequest::STATUS_PENDING)
                ->where('module_id', $store->module_id)
                ->where('zone_id', $store->zone_id)
                ->whereIn('order_type', $supportedTypes))));
    }

    private function filterByStoreStatus(Builder $query, Store $store, string $status): Builder
    {
        $hasOffer = fn ($offers) => $offers->where('store_id', $store->id);

        return match ($status) {
            PrescriptionRequest::STATUS_CANCELLED => $query->where('status', PrescriptionRequest::STATUS_CANCELLED),
            PrescriptionRequest::STATUS_ASSIGNED => $query->where('status', '!=', PrescriptionRequest::STATUS_CANCELLED)->where('assigned_store_id', $store->id)->whereDoesntHave('offers', $hasOffer),
            PrescriptionRequest::STATUS_PENDING => $query->where('status', PrescriptionRequest::STATUS_PENDING)->whereDoesntHave('offers', $hasOffer),
            default => $query->where('status', '!=', PrescriptionRequest::STATUS_CANCELLED)->whereHas('offers', fn ($offers) => $hasOffer($offers)->where('status', $status)),
        };
    }

    private function copySavedImages(int $userId, array $fileNames): array
    {
        $copied = [];

        foreach (array_unique($fileNames) as $fileName) {
            $savedFile = app(UserFileService::class)->findByName($userId, $fileName);
            $disk = $savedFile?->storage ?? FileStorage::getDisk();
            $source = 'order/saved_files/'.$savedFile?->file_name;

            if (! $savedFile || ! Storage::disk($disk)->exists($source)) {
                continue;
            }

            $newName = Carbon::now()->toDateString().'-'.uniqid().'.'.pathinfo($savedFile->file_name, PATHINFO_EXTENSION);
            Storage::disk($disk)->copy($source, PrescriptionRequest::IMAGE_DIR.'/'.$newName);
            $copied[] = ['img' => $newName, 'storage' => $disk];
        }

        return $copied;
    }
}
