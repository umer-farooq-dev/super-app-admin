<?php

namespace App\Services\Marketing;

use App\Events\Store\AdvertisementRequested;
use App\Support\Cache\ApiCache;
use Modules\Service\Services\ServiceAdvertisementService;
use App\Http\Resources\Common\Store\StoreListResource;
use App\CentralLogics\Helpers;
use App\Models\Advertisement;
use App\Services\System\TranslationService;
use App\Services\BaseService;
use App\Traits\Store\StoreDataTrait;
use App\Traits\System\TranslationsTrait;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Traits\Customer\PersonalizationTrait;
use App\Services\System\ModuleService;
use App\Support\Storage\FileStorage;
use Illuminate\Support\Facades\Log;

class AdvertisementService extends BaseService
{
    use PersonalizationTrait;
    use StoreDataTrait;
    use TranslationsTrait;
    private const ATTACHMENT_DIR = 'advertisement/';
    private const CREATED_BY_TYPE = 'App\Models\Vendor';
    private const STORE_PROMOTION = 'store_promotion';
    private const VIDEO_PROMOTION = 'video_promotion';
    private const CUSTOMER_COLUMNS = [
        'id', 'store_id', 'add_type', 'title', 'description', 'priority',
        'is_rating_active', 'is_review_active',
        'cover_image', 'profile_image', 'video_attachment',
    ];
    private const VENDOR_COLUMNS = [
        'id', 'store_id', 'add_type', 'title', 'description', 'start_date', 'end_date',
        'status', 'priority', 'pause_note', 'cancellation_note',
        'is_rating_active', 'is_review_active', 'is_paid', 'is_updated',
        'cover_image', 'profile_image', 'video_attachment', 'created_at',
    ];
    public function validStoreIds(): array
    {
        return ApiCache::remember(
            'advertised_store_ids',
            date('Y-m-d'),
            fn () => Advertisement::valid()->distinct()->pluck('store_id')->map(fn ($id) => (int) $id)->all()
        );
    }

    public function getValidStoreIds(array $filters = []): array
    {
        return Advertisement::valid()
            ->when(($filters['store_ids'] ?? null) !== null, fn ($query) => $query->whereIn('store_id', $filters['store_ids']))
            ->when(($filters['module_id'] ?? null) !== null, fn ($query) => $query->where('module_id', $filters['module_id']))
            ->whereHas('store', function ($query) use ($filters) {
                $query->Active();

                if ($filters['apply_zones'] ?? false) {
                    $query->whereIn('zone_id', $filters['zone_ids'] ?? []);
                }
            })
            ->pluck('store_id')
            ->unique()
            ->values()
            ->all();
    }
    public function getList(
        array $filters = [],
        array $with = [],
        array $withCount = [],
        bool $withTrashed = false,
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->buildQuery($filters, $with, $withCount)
            ->paginate($this->pageSize($paginate), self::VENDOR_COLUMNS, 'page', $this->pageNumber($paginate));
    }
    public function getRunningPaginatedList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->paginateCollection($this->getRunningList($filters), $paginate);
    }
    public function getServiceModulePaginatedList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->paginateCollection($this->getServiceModuleList($filters), $paginate);
    }
    /**
     * The vendor panel's advertisement list.
     *
     * Deliberately not `getList()`. Two differences that matter and would be invisible if shared:
     * this screen **hides pending advertisements** unless the pending tab is open, and it orders
     * `latest()` — `buildQuery()` does neither, because the API pages through everything in id
     * order. The tab is read from either `type` or `ads_type`, as the screen's own links do.
     */
    public function getStorePanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $tab = $filters['ads_type'] ?? null;
        $pendingTab = ($filters['type'] ?? null) === 'pending' || $tab === 'pending';
        $terms = explode(' ', (string) ($filters['search'] ?? ''));

        return Advertisement::where('store_id', $filters['store_id'] ?? null)
            ->when($pendingTab, fn ($query) => $query->where('status', 'pending'))
            ->when(! $pendingTab, fn ($query) => $query->whereNot('status', 'pending'))
            ->when($tab === 'denied', fn ($query) => $query->where('status', 'denied'))
            ->when($tab === 'running', fn ($query) => $query->valid())
            ->when($tab === 'approved', fn ($query) => $query->approved())
            ->when($tab === 'expired', fn ($query) => $query->expired())
            ->when($filters['search'] ?? null, function ($query) use ($terms) {
                foreach ($terms as $term) {
                    $query->where('id', 'like', "%{$term}%");
                }
            })
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** Every advertisement the store has ever had, for the tab counter. */
    public function countForStore(mixed $storeId): int
    {
        return Advertisement::where('store_id', $storeId)->count();
    }

    /**
     * The next and previous advertisement ids within the list the detail page was opened from.
     *
     * `$pageType` mirrors the tab, so the arrows walk the same subset the vendor was looking at
     * rather than jumping to a row that tab does not show.
     *
     * @return array{next: mixed, previous: mixed}
     */
    public function neighbourIds(mixed $storeId, mixed $id, ?string $pageType = null): array
    {
        $scoped = fn () => Advertisement::where('store_id', $storeId)
            ->when($pageType === 'update-requests', fn ($query) => $query->where('is_updated', 1)->whereNotIn('status', ['pending']))
            ->when($pageType === 'denied-requests', fn ($query) => $query->whereIn('status', ['denied']))
            ->when($pageType === 'pending-requests', fn ($query) => $query->where('is_updated', 0)->whereIn('status', ['pending']));

        return [
            'next' => $scoped()->where('id', '>', $id)->min('id'),
            'previous' => $scoped()->where('id', '<', $id)->max('id'),
        ];
    }

    /**
     * One of the store's advertisements with everything the detail and edit screens render.
     *
     * Separate from `find()`, which selects `VENDOR_COLUMNS` for the API resource; these screens
     * read the whole row plus the store's logo.
     */
    public function findForPanelOrFail(mixed $id, mixed $storeId): Advertisement
    {
        return Advertisement::where('store_id', $storeId)
            ->where('id', $id)
            ->withStorage()
            ->with('store.storage')
            ->withoutGlobalScope('translate')
            ->with('translations')
            ->firstOrFail();
    }

    public function statusStatistics(array $filters = []): array
    {
        $today = date('Y-m-d');

        $counts = Advertisement::withoutGlobalScope('translate')
            ->where('store_id', $filters['store_id'] ?? null)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN status = 'denied' THEN 1 ELSE 0 END) as denied")
            ->selectRaw("SUM(CASE WHEN status = 'paused' THEN 1 ELSE 0 END) as paused")
            ->selectRaw("SUM(CASE WHEN status = 'approved' AND start_date <= ? AND end_date >= ? THEN 1 ELSE 0 END) as running", [$today, $today])
            ->selectRaw("SUM(CASE WHEN status = 'approved' AND start_date > ? AND end_date >= ? THEN 1 ELSE 0 END) as approved", [$today, $today])
            ->selectRaw("SUM(CASE WHEN status = 'approved' AND end_date < ? THEN 1 ELSE 0 END) as expired", [$today])
            ->first();

        return [
            'all' => (int) ($counts->total ?? 0),
            'running' => (int) ($counts->running ?? 0),
            'pending' => (int) ($counts->pending ?? 0),
            'denied' => (int) ($counts->denied ?? 0),
            'paused' => (int) ($counts->paused ?? 0),
            'approved' => (int) ($counts->approved ?? 0),
            'expired' => (int) ($counts->expired ?? 0),
        ];
    }
    public function find(mixed $id, array $with = [], array $filters = []): ?Advertisement
    {
        return $this->ownedQuery($id, $filters, array_merge([
            'translations' => fn ($query) => $query->select(TRANSLATION_RELATION_COLUMNS),
            'storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS),
        ], $with))->first(self::VENDOR_COLUMNS);
    }
    public function create(array $data): Advertisement
    {
        $advertisement = DB::transaction(function () use ($data) {
            $advertisement = new Advertisement();
            $advertisement->store_id = $data['store_id'];
            $advertisement->add_type = $data['advertisement_type'];
            $advertisement->title = $data['title'];
            $advertisement->description = $data['description'];
            $advertisement->start_date = $data['start_date'];
            $advertisement->end_date = $data['end_date'];
            $advertisement->priority = null;
            $advertisement->is_rating_active = $data['is_rating_active'];
            $advertisement->is_review_active = $data['is_review_active'];
            $advertisement->is_paid = 0;
            [$advertisement->created_by_type, $advertisement->created_by_id] = $this->creator($data);
            $advertisement->status = 'pending';
            $advertisement->cover_image = $this->uploadAttachment($data, 'cover_image', self::STORE_PROMOTION);
            $advertisement->profile_image = $this->uploadAttachment($data, 'profile_image', self::STORE_PROMOTION);
            $advertisement->video_attachment = $this->uploadAttachment($data, 'video_attachment', self::VIDEO_PROMOTION);
            $advertisement->save();

            $module = $this->storeModule($data['store_id']);
            $advertisement->module_id = $module?->id;
            $advertisement->module_type = $module?->module_type;
            $advertisement->save();

            $this->insertTranslations($advertisement, $data['translations']);

            return $advertisement;
        });

        $advertisement = $this->find($advertisement->id, filters: ['store_id' => $data['store_id']]);

        if ($advertisement) {
            AdvertisementRequested::dispatch($advertisement, isUpdate: false);
        }

        return $advertisement;
    }
    public function update(mixed $id, array $data): ?Advertisement
    {
        $advertisement = DB::transaction(function () use ($id, $data) {
            $advertisement = $this->ownedQuery($id, $data, withoutTranslate: false)->first();

            if (! $advertisement) {
                return null;
            }

            $advertisement->title = $data['title'];
            $advertisement->description = $data['description'];
            $advertisement->start_date = $data['start_date'];
            $advertisement->end_date = $data['end_date'];
            $advertisement->is_rating_active = $data['is_rating_active'];
            $advertisement->is_review_active = $data['is_review_active'];
            $advertisement->is_updated = $advertisement->status == 'pending' ? 0 : 1;
            $advertisement->status = 'pending';

            if ($advertisement->add_type != $data['advertisement_type']) {
                $this->purgeAttachmentsOnTypeChange($advertisement, $data['advertisement_type']);
            }

            $advertisement->add_type = $data['advertisement_type'];
            $advertisement->cover_image = $this->replaceAttachment($advertisement, $data, 'cover_image', self::STORE_PROMOTION);
            $advertisement->profile_image = $this->replaceAttachment($advertisement, $data, 'profile_image', self::STORE_PROMOTION);
            $advertisement->video_attachment = $this->replaceAttachment($advertisement, $data, 'video_attachment', self::VIDEO_PROMOTION);
            $advertisement->save();

            $this->syncTranslations($advertisement, $data['translations']);

            return $advertisement;
        });

        if ($advertisement) {
            $advertisement = $this->find($id, filters: ['store_id' => $data['store_id'] ?? null]);
            AdvertisementRequested::dispatch($advertisement, isUpdate: true);
        }

        return $advertisement;
    }
    /**
     * Who is recorded as having asked for the advertisement.
     *
     * The API only ever creates as the store's owner, which is why this was a hardcoded constant.
     * The vendor panel can be driven by a `VendorEmployee`, and the panel has always attributed the
     * request to whichever of the two is signed in — so a caller may say. Omitting the keys keeps
     * the previous behaviour exactly.
     *
     * @return array{0: string, 1: mixed} created_by_type, created_by_id
     */
    private function creator(array $data): array
    {
        return [
            $data['created_by_type'] ?? self::CREATED_BY_TYPE,
            $data['created_by_id'] ?? $data['vendor_id'] ?? null,
        ];
    }

    /**
     * The status change a **store** may make to its own advertisement.
     *
     * Deliberately not `updateStatus()`: that one accepts `approved` from any state, which for a
     * store would wave an advertisement past review. A store may pause a running advertisement and
     * resume one it paused — nothing else — and that restriction is the panel's, written when the
     * hole was closed. It also records `cancellation_note`, which `updateStatus()` does not.
     *
     * Anything outside those two transitions leaves `status` alone rather than failing, which is
     * how the screen has always behaved.
     */
    public function updateStoreStatus(mixed $id, array $data = []): ?Advertisement
    {
        $advertisement = $this->ownedQuery($id, $data)->first(['id', 'status', 'pause_note', 'cancellation_note']);

        if (! $advertisement) {
            return null;
        }

        $requested = $data['status'] ?? null;
        $allowed = $requested === 'paused'
            || ($requested === 'approved' && $advertisement->status === 'paused');

        $advertisement->status = $allowed ? $requested : $advertisement->status;
        $advertisement->pause_note = $data['pause_note'] ?? null;
        $advertisement->cancellation_note = $data['cancellation_note'] ?? null;
        $advertisement->save();

        return $advertisement;
    }

    public function delete(mixed $id, array $filters = []): bool
    {
        return DB::transaction(function () use ($id, $filters) {
            $advertisement = $this->ownedQuery($id, $filters)
                ->first(['id', 'module_id', 'cover_image', 'profile_image', 'video_attachment']);

            if (! $advertisement) {
                return false;
            }

            foreach (['cover_image', 'profile_image', 'video_attachment'] as $key) {
                if ($advertisement->{$key}) {
                    FileStorage::delete(self::ATTACHMENT_DIR, $advertisement->{$key});
                }
            }

            $advertisement->translations()?->delete();
            $moduleId = $advertisement->module_id;
            $advertisement->delete();

            $this->resequencePriorities($moduleId);

            return true;
        });
    }
    public function updateStatus(mixed $id, string $status, array $data = []): ?Advertisement
    {
        $advertisement = $this->ownedQuery($id, $data)->first(['id', 'status', 'pause_note']);

        if (! $advertisement) {
            return null;
        }

        $advertisement->status = in_array($status, ['paused', 'approved']) ? $status : $advertisement->status;
        $advertisement->pause_note = $data['pause_note'] ?? null;
        $advertisement->save();

        return $this->find($id, filters: ['store_id' => $data['store_id'] ?? null]);
    }
    public function copy(mixed $sourceId, array $data): ?Advertisement
    {
        $source = $this->ownedQuery($sourceId, $data, ['storage', 'store:id,name'])
            ->first(['id', 'store_id', 'cover_image', 'profile_image', 'video_attachment']);

        if (! $source) {
            return null;
        }

        $advertisement = DB::transaction(function () use ($source, $data) {
            $advertisement = new Advertisement();
            $advertisement->store_id = $data['store_id'];
            $advertisement->add_type = $data['advertisement_type'];
            $advertisement->title = $data['title'];
            $advertisement->description = $data['description'];
            $advertisement->start_date = $data['start_date'];
            $advertisement->end_date = $data['end_date'];
            $advertisement->priority = null;
            $advertisement->is_rating_active = $data['is_rating_active'];
            $advertisement->is_review_active = $data['is_review_active'];
            $advertisement->is_paid = 0;
            [$advertisement->created_by_type, $advertisement->created_by_id] = $this->creator($data);
            $advertisement->status = 'pending';

            if ($data['advertisement_type'] === self::STORE_PROMOTION) {
                $advertisement->cover_image = $data['cover_image']
                    ? FileStorage::upload(dir: self::ATTACHMENT_DIR, image: $data['cover_image'])
                    : $this->copyAttachment($source, 'cover_image');

                $advertisement->profile_image = $data['profile_image']
                    ? FileStorage::upload(dir: self::ATTACHMENT_DIR, image: $data['profile_image'])
                    : $this->copyAttachment($source, 'profile_image');
            }

            if ($data['advertisement_type'] === self::VIDEO_PROMOTION) {
                $advertisement->video_attachment = $data['video_attachment']
                    ? FileStorage::upload(dir: self::ATTACHMENT_DIR, image: $data['video_attachment'])
                    : $this->copyAttachment($source, 'video_attachment');
            }

            $advertisement->save();

            $module = $this->storeModule($data['store_id']);
            $advertisement->module_id = $module?->id;
            $advertisement->module_type = $module?->module_type;
            $advertisement->save();

            $this->insertTranslations($advertisement, $data['translations']);

            return $advertisement;
        });

        $advertisement = $this->find($advertisement->id, filters: ['store_id' => $data['store_id']]);

        AdvertisementRequested::dispatch($advertisement, isUpdate: false);

        return $advertisement;
    }
    public function attachmentErrors(mixed $id, array $data): array
    {
        $advertisement = $this->ownedQuery($id, $data)->first(['id', 'add_type']);

        if (! $advertisement || $advertisement->add_type == $data['advertisement_type']) {
            return [];
        }

        if ($data['advertisement_type'] === self::VIDEO_PROMOTION && ! $data['video_attachment']) {
            return ['file_required' => [translate('messages.You must need to add a promotional video file')]];
        }

        if ($data['advertisement_type'] === self::STORE_PROMOTION && (! $data['cover_image'] || ! $data['profile_image'])) {
            return ['file_required' => [translate('messages.You must need to add cover & profile image')]];
        }

        return [];
    }
    private function ownedQuery(mixed $id, array $filters, array $relations = [], bool $withoutTranslate = true): mixed
    {
        return Advertisement::when($withoutTranslate, fn ($query) => $query->withoutGlobalScope('translate'))
            ->with($relations)
            ->where('id', $id)
            ->where('store_id', $filters['store_id'] ?? null);
    }
    private function getRunningList(array $filters = []): Collection
    {
        $zoneIds = $filters['zone_ids'] ?? [];
        $moduleId = $filters['module_id'] ?? null;

        $advertisements = ApiCache::remember(
            'advertisement',
            [$zoneIds, $moduleId ?? 'default', $filters['locale'] ?? null],
            fn () => $this->buildRunningQuery($zoneIds, $moduleId)
        );

        if (! empty($filters['customer_id'])) {
            $advertisements = $this->reorderByPreference(
                $advertisements,
                $filters['customer_id'],
                'store_id',
                'store'
            );
        }

        $this->attachStoreFormatting($advertisements);

        return $advertisements;
    }
    private function getServiceModuleList(array $filters = []): Collection
    {
        $zoneIds = $filters['zone_ids'] ?? [];
        $moduleId = $filters['module_id'] ?? null;

        return ApiCache::remember(
            'advertisement_service',
            [$zoneIds, $moduleId ?? 'default', $filters['locale'] ?? app()->getLocale()],
            fn () => app(ServiceAdvertisementService::class)->running($zoneIds, $moduleId)
        );
    }
    private function attachStoreFormatting(Collection $advertisements): void
    {
        if ($advertisements->isEmpty()) {
            return;
        }

        $storeIds = $advertisements->pluck('store.id')->filter()->unique()->values()->all();
        $topItemsByStore = $this->topItemRows($storeIds, 3);
        $itemsCountByStore = $this->itemCountsByStore($storeIds);
        $categoriesByStore = $this->topCategories($storeIds, 5);
        $offersByStore = $this->offersByStore($storeIds);

        $advertisements->each(function ($advertisement) use ($topItemsByStore, $itemsCountByStore, $categoriesByStore, $offersByStore) {
            $store = $advertisement->store;

            if (! $store) {
                return;
            }

            $itemCount = (int) ($itemsCountByStore[(int) $store->id] ?? 0);

            $formattedStore = (new StoreListResource($store))->withOptions([
                'top_items' => $topItemsByStore[(int) $store->id] ?? [],
                'with_items' => true,
                'items_count' => $itemCount,
                'offers' => $offersByStore[(int) $store->id] ?? [],
                'category_data' => $categoriesByStore[(int) $store->id] ?? [],
            ])->render();
            $formattedStore['item_count'] = $itemCount;

            $advertisement->unsetRelation('store');
            $advertisement->setAttribute('store', $formattedStore);
        });
    }
    private function buildQuery(array $filters = [], array $with = [], array $withCount = []): Builder
    {
        return Advertisement::translateOnly(['title', 'description'])
            ->with(array_merge([
                'storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS),
            ], $with))
            ->withCount($withCount)
            ->where('store_id', $filters['store_id'] ?? null)
            ->when(($filters['ads_type'] ?? null) === 'pending', fn ($query) => $query->where('status', 'pending'))
            ->when(($filters['ads_type'] ?? null) === 'denied', fn ($query) => $query->where('status', 'denied'))
            ->when(($filters['ads_type'] ?? null) === 'paused', fn ($query) => $query->where('status', 'paused'))
            ->when(($filters['ads_type'] ?? null) === 'running', fn ($query) => $query->valid())
            ->when(($filters['ads_type'] ?? null) === 'approved', fn ($query) => $query->approved())
            ->when(($filters['ads_type'] ?? null) === 'expired', fn ($query) => $query->expired())
            ->when(! empty($filters['search']), function ($query) use ($filters) {
                foreach (explode(' ', $filters['search']) as $value) {
                    $query->where(fn ($query) => $query->where('id', 'like', "%{$value}%"));
                }
            });
    }
    private function buildRunningQuery(array $zoneIds, mixed $moduleId): Collection
    {
        $advertisements = Advertisement::translateOnly(['title', 'description'])
            ->valid()
            ->when($moduleId, fn ($query) => $query->where('module_id', $moduleId))
            ->with([
                'storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS),
                'store' => fn ($query) => $query
                    ->withCount(['reviews_comments as ad_comments_count'])
                    ->withAvg('reviews as ad_rating_avg', 'rating'),
                'store.storage',
                'store.module',
                'store.schedules',
            ])
            ->whereHas('store', function ($query) use ($zoneIds) {
                if (! empty($zoneIds)) {
                    $query->whereIn('zone_id', $zoneIds);
                }
                $query->active();
            })
            ->orderByRaw('ISNULL(priority), priority ASC')
            ->get(self::CUSTOMER_COLUMNS);

        $this->attachStoreRatings($advertisements);

        return $advertisements;
    }
    private function attachStoreRatings(Collection $advertisements): void
    {
        $advertisements->each(function ($advertisement) {
            $store = $advertisement->store;

            $advertisement->reviews_comments_count = (int) ($store?->ad_comments_count ?? 0);
            $advertisement->average_rating = (float) ($store?->ad_rating_avg ?? 0);
        });
    }
    private function uploadAttachment(array $data, string $key, string $requiredType): ?string
    {
        if (! $data[$key] || $data['advertisement_type'] !== $requiredType) {
            return null;
        }

        return FileStorage::upload(dir: self::ATTACHMENT_DIR, image: $data[$key]);
    }
    private function replaceAttachment(Advertisement $advertisement, array $data, string $key, string $requiredType): ?string
    {
        if (! $data[$key] || $data['advertisement_type'] !== $requiredType) {
            return $advertisement->{$key};
        }

        return FileStorage::update(
            dir: self::ATTACHMENT_DIR,
            old_image: $advertisement->{$key},
            image: $data[$key]
        );
    }
    private function purgeAttachmentsOnTypeChange(Advertisement $advertisement, string $newType): void
    {
        if ($newType === self::VIDEO_PROMOTION) {
            foreach (['cover_image', 'profile_image'] as $key) {
                if ($advertisement->{$key}) {
                    FileStorage::delete(self::ATTACHMENT_DIR, $advertisement->{$key});
                }
            }
        }

        if ($newType === self::STORE_PROMOTION && $advertisement->video_attachment) {
            FileStorage::delete(self::ATTACHMENT_DIR, $advertisement->video_attachment);
        }
    }
    private function storeModule(mixed $storeId): mixed
    {
        return app(ModuleService::class)->findForStore($storeId);
    }
    private function resequencePriorities(mixed $moduleId): void
    {
        $ids = Advertisement::withoutGlobalScope('translate')
            ->whereNotNull('priority')
            ->where('module_id', $moduleId)
            ->orderByRaw('ISNULL(priority), priority ASC')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        $cases = $ids->map(fn ($id, $index) => 'WHEN ' . (int) $id . ' THEN ' . ($index + 1))->implode(' ');

        Advertisement::whereIn('id', $ids)->update([
            'priority' => DB::raw("CASE id {$cases} END"),
        ]);
    }
    private function copyAttachment(Advertisement $source, string $fileKeyName): ?string
    {
        $oldDisk = 'public';

        if ($source->storage && count($source->storage) > 0) {
            foreach ($source->storage as $value) {
                if ($value['key'] == $fileKeyName) {
                    $oldDisk = $value['value'];
                }
            }
        }

        $oldPath = self::ATTACHMENT_DIR . $source->{$fileKeyName};
        $newFileName = Carbon::now()->toDateString() . '-' . uniqid() . '.' . explode('.', (string) $source->{$fileKeyName})[1];
        $newPath = self::ATTACHMENT_DIR . $newFileName;
        $newDisk = FileStorage::getDisk();

        try {
            if (Storage::disk($oldDisk)->exists($oldPath)) {
                if (! Storage::disk($newDisk)->exists(self::ATTACHMENT_DIR)) {
                    Storage::disk($newDisk)->makeDirectory(self::ATTACHMENT_DIR);
                }

                Storage::disk($newDisk)->put($newPath, Storage::disk($oldDisk)->get($oldPath));
            }
        } catch (\Exception $e) {
            Log::warning('marketing.advertisement_service.copy_attachment_failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);
        }

        return $newFileName ?? null;
    }

    // =======================================================================================
    // The admin screens (doc section 65).
    //
    // Kept apart from the methods above, which are the **vendor panel's**: those run through
    // `ownedQuery()`, which hard-filters `store_id`, and `create()` there writes
    // `status = 'pending'` with `is_paid = 0` because a vendor's advertisement needs approving and
    // paying for. The admin sees every store's advertisements within the selected module and
    // creates them already `approved` and `is_paid = 1`. Same table, different rules (D15).
    // =======================================================================================

    /**
     * The module filter the admin screens all share -- ten copies of it in the controller.
     *
     * `CurrentModule` falls back to the first active module when none is chosen, so on an admin
     * request this is in practice always applied; the `is_numeric` guard is kept because that is
     * what the controller did and a non-numeric value must not become `where module_id = null`.
     */
    private function adminModuleScoped(mixed $query): mixed
    {
        $moduleId = config('module')['current_module_id'] ?? null;

        return $query->when(is_numeric($moduleId), fn ($q) => $q->where('module_id', $moduleId));
    }

    /** Matches an id, or a store name, against every word the admin typed. */
    private function adminSearched(mixed $query, ?string $search): mixed
    {
        return $query->when($search, function ($query) use ($search) {
            foreach (explode(' ', $search) as $value) {
                $query->where(function ($query) use ($value) {
                    $query->where('id', 'like', "%{$value}%")
                        ->orWhereHas('store', fn ($q) => $q->where('name', 'like', "%{$value}%"));
                });
            }
        });
    }

    /** The live list: everything decided, newest priority first, nulls last. */
    public function adminList(?string $adsType, ?string $search, array $paginate = []): LengthAwarePaginator
    {
        $query = Advertisement::withStorage()->with('store.storage')->where('is_updated', 0);

        return $this->adminSearched($this->adminModuleScoped($query), $search)
            ->whereNotIn('status', ['pending', 'denied'])
            ->when($adsType === 'running', fn ($q) => $q->valid())
            ->when($adsType === 'approved', fn ($q) => $q->approved())
            ->when($adsType === 'expired', fn ($q) => $q->expired())
            ->when($adsType === 'paused', fn ($q) => $q->where('status', 'paused'))
            ->orderByRaw('ISNULL(priority), priority ASC')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The requests list, in its three tabs.
     *
     * The controller repeated the search block once per tab; it is applied once here. The tabs
     * differ only in which rows they select, which is what the match below says.
     */
    public function adminRequestList(?string $type, ?string $search, array $paginate = []): LengthAwarePaginator
    {
        $query = $this->adminModuleScoped(
            Advertisement::withStorage()->with('store.storage')
        );

        $query = match ($type) {
            'update-requests' => $query->where('is_updated', 1)->whereIn('status', ['pending']),
            'denied-requests' => $query->whereIn('status', ['denied']),
            default => $query->where('is_updated', 0)->whereIn('status', ['pending']),
        };

        return $this->adminSearched($query, $search)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** Pending and denied together — the badge on the requests tab. */
    public function adminRequestCount(): int
    {
        return $this->adminModuleScoped(
            Advertisement::whereIn('status', ['pending', 'denied'])
        )->count();
    }

    /** The next free priority: one past however many are already ordered. */
    public function adminNextPriority(): int
    {
        return $this->adminModuleScoped(Advertisement::whereNotNull('priority'))->count() + 1;
    }

    public function adminCount(): int
    {
        return $this->adminModuleScoped(Advertisement::query())->count();
    }

    /**
     * The next and previous ids for the details screen's arrows.
     *
     * Not `neighbourIds()`: that one scopes to one store. This scopes to the module and reads the
     * same three request tabs the list does.
     *
     * @return array{next: mixed, previous: mixed}
     */
    public function adminNeighbourIds(mixed $id, ?string $pageType = null): array
    {
        $scoped = fn () => $this->adminModuleScoped(Advertisement::query())
            ->when($pageType === 'update-requests', fn ($q) => $q->where('is_updated', 1)->whereNotIn('status', ['pending']))
            ->when($pageType === 'denied-requests', fn ($q) => $q->whereIn('status', ['denied']))
            ->when($pageType === 'pending-requests', fn ($q) => $q->where('is_updated', 0)->whereIn('status', ['pending']));

        return [
            'next' => $scoped()->where('id', '>', $id)->min('id'),
            'previous' => $scoped()->where('id', '<', $id)->max('id'),
        ];
    }

    /** One advertisement for the details screen, with its translations. */
    public function adminFindOrFail(mixed $id): Advertisement
    {
        return Advertisement::where('id', $id)
            ->withStorage()
            ->with('store.storage')
            ->withoutGlobalScope('translate')
            ->with('translations')
            ->firstOrFail();
    }

    /** The plain lookup the status, paid and priority screens share, with no scoping of its own. */
    public function adminFind(mixed $id, array $relations = []): ?Advertisement
    {
        return Advertisement::with($relations)->where('id', $id)->first();
    }

    /**
     * `m/d/Y - m/d/Y` as the screens post it, widened to cover whole days.
     *
     * @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon}
     */
    public function parseAdminDateRange(string $range): array
    {
        [$start, $end] = explode(' - ', $range);

        return [
            Carbon::createFromFormat('m/d/Y', trim($start))->startOfDay(),
            Carbon::createFromFormat('m/d/Y', trim($end))->endOfDay(),
        ];
    }

    /**
     * Applies an admin status decision and answers the word the notification uses.
     *
     * The four outcomes are not one per status: `approved` means "resumed" when it is reinstating a
     * paused advertisement and "approved" when the admin is deciding a request, which is what the
     * `approved` flag in the form distinguishes. A status outside the three allowed is ignored and
     * the row keeps what it had -- preserved, including that it still reports "approved".
     */
    public function adminSetStatus(Advertisement $advertisement, ?string $status, ?string $pauseNote, ?string $cancellationNote, mixed $approvedFlag): string
    {
        $advertisement->status = in_array($status, ['paused', 'approved', 'denied'])
            ? $status
            : $advertisement->status;
        $advertisement->pause_note = $pauseNote;
        $advertisement->cancellation_note = $cancellationNote;
        $advertisement->is_updated = 0;
        $advertisement->save();

        return match (true) {
            $status === 'paused' => 'paused',
            $status === 'approved' && $approvedFlag === null => 'resumed',
            $status === 'denied' => 'denied',
            default => 'approved',
        };
    }

    public function adminTogglePaid(Advertisement $advertisement): void
    {
        $advertisement->is_paid = $advertisement->is_paid == 1 ? 0 : 1;
        $advertisement->save();
    }

    /**
     * Moves one advertisement in the order, shifting whatever it displaces.
     *
     * Three cases, and they are not symmetric: coming from no priority at all pushes everything at
     * or after the new slot down; moving up pulls the block between the slots down; moving down
     * pulls it up. `lockForUpdate()` is kept -- two admins reordering at once would otherwise both
     * read the same old positions. The whole module is then renumbered 1..n so the gaps a delete or
     * a cleared priority left do not accumulate.
     */
    private function adminShiftPriorities(mixed $oldPriority, mixed $newPriority): void
    {
        if ($oldPriority == $newPriority) {
            return;
        }

        if ($oldPriority === null) {
            $this->adminModuleScoped(Advertisement::where('priority', '>=', $newPriority))
                ->lockForUpdate()->increment('priority');

            return;
        }

        if ($newPriority === null) {
            return;
        }

        if ($newPriority < $oldPriority) {
            $this->adminModuleScoped(Advertisement::whereBetween('priority', [$newPriority, $oldPriority - 1]))
                ->lockForUpdate()->increment('priority');
        } elseif ($newPriority > $oldPriority) {
            $this->adminModuleScoped(Advertisement::whereBetween('priority', [$oldPriority + 1, $newPriority]))
                ->lockForUpdate()->decrement('priority');
        }
    }

    public function adminSetPriority(Advertisement $advertisement, mixed $newPriority): void
    {
        $this->adminShiftPriorities($advertisement->priority, $newPriority);

        $advertisement->priority = $newPriority;
        $advertisement->save();

        // Reuses the existing resequencePriorities(), which renumbers one module in a single CASE
        // update. It takes a module id, where the controller's loop applied the `is_numeric` config
        // filter -- so a non-numeric current_module_id would have renumbered across every module
        // there and renumbers only this one here. `CurrentModule` never yields a non-numeric id on
        // an admin request, so that branch is unreachable; collapsing it is recorded, not assumed.
        $this->resequencePriorities(config('module')['current_module_id'] ?? null);
    }

    /** False when the range is backwards, which the screen reports rather than storing. */
    public function adminSetDates(Advertisement $advertisement, string $startDate, string $endDate): bool
    {
        $start = Carbon::createFromFormat('m/d/Y', trim($startDate))->startOfDay();
        $end = Carbon::createFromFormat('m/d/Y', trim($endDate))->endOfDay();

        if ($end < $start) {
            return false;
        }

        $advertisement->start_date = $start;
        $advertisement->end_date = $end;
        $advertisement->save();

        return true;
    }

    /**
     * Deletes an advertisement, its files and its translations, then closes the gap it left.
     *
     * The renumbering here scopes to the **deleted row's own module**, not to the module the admin
     * has selected — which is what the controller did, and is the right scope: the row being
     * removed may belong to a module other than the one on screen.
     */
    public function adminDelete(?Advertisement $advertisement): void
    {
        if (! $advertisement) {
            return;
        }

        foreach (['cover_image', 'profile_image', 'video_attachment'] as $field) {
            if ($advertisement->{$field}) {
                Helpers::check_and_delete('advertisement/', $advertisement->{$field});
            }
        }

        $advertisement->translations()?->delete();
        $moduleId = $advertisement->module_id;
        $advertisement->delete();

        $this->resequencePriorities($moduleId);
    }

    /**
     * An advertisement the admin created: already `approved` and `is_paid = 1`.
     *
     * Not the vendor `create()` above, which writes `pending` and `is_paid = 0` because a vendor's
     * needs deciding and paying for. The module is taken from the chosen store afterwards, in a
     * second save, because it is only knowable once the store relation can be read.
     */
    public function adminCreate(array $data, array $files = []): Advertisement
    {
        [$startDate, $endDate] = $this->parseAdminDateRange($data['dates']);
        $newPriority = $data['priority'] ?? null;

        if ($newPriority > 0) {
            $this->adminModuleScoped(Advertisement::where('priority', '>=', $newPriority))->increment('priority');
        }

        $advertisement = new Advertisement();
        $this->fillAdminColumns($advertisement, $data, $startDate, $endDate, $newPriority);
        $advertisement->is_paid = 1;
        $advertisement->created_by_id = auth('admin')->id();
        $advertisement->created_by_type = 'App\Models\Admin';
        $advertisement->status = 'approved';

        foreach (self::ADMIN_ATTACHMENTS as $field => $forType) {
            $advertisement->{$field} = isset($files[$field]) && $data['advertisement_type'] == $forType
                ? Helpers::upload(dir: 'advertisement/', format: $files[$field]->getClientOriginalExtension(), image: $files[$field])
                : null;
        }

        $advertisement->save();
        $this->stampAdminModule($advertisement);

        return $advertisement;
    }

    /**
     * The module is only knowable once the store relation can be read, so it is a second save.
     * Both create and copy do it; copy lost it once and the probe caught it (doc section 65).
     */
    private function stampAdminModule(Advertisement $advertisement): void
    {
        $advertisement->module_id = $advertisement->store?->module?->id;
        $advertisement->module_type = $advertisement->store?->module?->module_type;
        $advertisement->save();
    }

    /**
     * The admin's edit. Answers the `file_required` message when the type changed and the file the
     * new type needs was not sent, which is the screen's own contract, not a validation error.
     *
     * The priorities shift here but are **not** renumbered afterwards -- `adminSetPriority()` does
     * renumber. That difference is the controller's and is preserved.
     *
     * @return array{file_required?: int, message: string}
     */
    public function adminUpdate(Advertisement $advertisement, array $data, array $files = []): array
    {
        [$startDate, $endDate] = $this->parseAdminDateRange($data['dates']);
        $type = $data['advertisement_type'];

        if ($advertisement->add_type != $type) {
            if ($type === 'video_promotion' && ! isset($files['video_attachment'])) {
                return ['file_required' => 1, 'message' => translate('You must need to add a promotional video file')];
            }

            if ($type === 'store_promotion' && (! isset($files['cover_image']) || ! isset($files['profile_image']))) {
                return ['file_required' => 1, 'message' => translate('You must need to add cover & profile image')];
            }

            // The attachments the old type used and the new one cannot.
            foreach (self::ADMIN_ATTACHMENTS as $field => $forType) {
                if ($advertisement->{$field} && $type !== $forType) {
                    Helpers::check_and_delete('advertisement/', $advertisement->{$field});
                }
            }
        }

        $this->adminShiftPriorities($advertisement->priority, $data['priority'] ?? null);

        $this->fillAdminColumns($advertisement, $data, $startDate, $endDate, $data['priority'] ?? null);
        $advertisement->is_updated = 0;
        $advertisement->status = 'approved';
        $advertisement->add_type = $type;

        foreach (self::ADMIN_ATTACHMENTS as $field => $forType) {
            $advertisement->{$field} = isset($files[$field]) && $type == $forType
                ? Helpers::update(dir: 'advertisement/', old_image: $advertisement->{$field}, format: $files[$field]->getClientOriginalExtension(), image: $files[$field])
                : $advertisement->{$field};
        }

        $advertisement->save();

        return ['message' => translate('Updated successfully')];
    }

    /**
     * A new advertisement built from an existing one.
     *
     * Where a file was not re-uploaded, the source's is **copied** rather than shared, so deleting
     * either advertisement cannot take the other's image with it. `copyAttachment()` already
     * existed for the vendor side and is reused as is.
     */
    public function adminCopy(Advertisement $source, array $data, array $files = []): Advertisement
    {
        [$startDate, $endDate] = $this->parseAdminDateRange($data['dates']);
        $newPriority = $data['priority'] ?? null;

        if ($newPriority > 0) {
            $this->adminModuleScoped(Advertisement::where('priority', '>=', $newPriority))->increment('priority');
        }

        $advertisement = new Advertisement();
        $this->fillAdminColumns($advertisement, $data, $startDate, $endDate, $newPriority);
        $advertisement->is_paid = 1;
        $advertisement->created_by_id = auth('admin')->id();
        $advertisement->created_by_type = 'App\Models\Admin';
        $advertisement->status = 'approved';

        foreach (self::ADMIN_ATTACHMENTS as $field => $forType) {
            if ($data['advertisement_type'] != $forType) {
                continue;
            }

            $advertisement->{$field} = isset($files[$field])
                ? Helpers::upload(dir: 'advertisement/', format: $files[$field]->getClientOriginalExtension(), image: $files[$field])
                : $this->copyAttachment($source, $field);
        }

        $advertisement->save();
        $this->stampAdminModule($advertisement);

        return $advertisement;
    }

    /**
     * The title and description translations, for whichever of create, update or copy just ran.
     *
     * Goes through `TranslationService::addOrUpdate()`, which is what `Helpers::
     * add_or_update_translations()` delegates to anyway -- so the controller no longer needs
     * CentralLogics at all.
     */
    public function adminSaveTranslations(mixed $request, Advertisement $advertisement): void
    {
        foreach (['title', 'description'] as $field) {
            app(TranslationService::class)->addOrUpdate(
                $request,
                $field,
                $field,
                'Advertisement',
                $advertisement->id,
                $advertisement->{$field},
            );
        }
    }

    /** Which attachment column belongs to which advertisement type. */
    private const ADMIN_ATTACHMENTS = [
        'cover_image' => 'store_promotion',
        'profile_image' => 'store_promotion',
        'video_attachment' => 'video_promotion',
    ];

    /** The columns create, update and copy all write the same way. */
    private function fillAdminColumns(Advertisement $advertisement, array $data, mixed $startDate, mixed $endDate, mixed $priority): void
    {
        $default = array_search('default', $data['lang']);

        $advertisement->store_id = $data['store_id'] ?? null;
        $advertisement->add_type = $data['advertisement_type'];
        $advertisement->title = $data['title'][$default];
        $advertisement->description = $data['description'][$default];
        $advertisement->start_date = $startDate;
        $advertisement->end_date = $endDate;
        $advertisement->priority = $priority;
        $advertisement->is_rating_active = $data['advertisement_type'] == 'store_promotion' ? ($data['rating'] ?? 0) : 0;
        $advertisement->is_review_active = $data['advertisement_type'] == 'store_promotion' ? ($data['review'] ?? 0) : 0;
    }
}
