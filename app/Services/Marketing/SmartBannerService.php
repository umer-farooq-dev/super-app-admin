<?php

namespace App\Services\Marketing;

use App\Models\SmartBanner;
use App\Services\BaseService;
use App\Support\Cache\ApiCache;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\Category;
use App\Models\Module;
use App\Models\Store;
use App\Models\Translation;
use App\Models\Zone;
use App\Services\System\TranslationService;
use App\Support\Storage\FileStorage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SmartBannerService extends BaseService
{
    private const LIST_COLUMNS = [
        'id',
        'image',
        'position',
        'redirect_type',
        'redirect_target_id',
        'module_id',
    ];

    public const ALLOWED_POSITIONS = ['top', 'bottom'];

    public const ALLOWED_REDIRECTS = ['category', 'module_home', 'store_page', 'offer_page'];

    /** A parcel or ride-share banner can only point at the module home. */
    public const MODULE_HOME_ONLY_TYPES = ['parcel', 'ride-share'];

    /** Rental and service modules call their stores "providers", and offer no category page. */
    public const PROVIDER_MODULE_TYPES = ['rental', 'service'];

    public const IMAGE_DIR = 'smart-banner';

    /** The admin list for one zone, searched by translated title. */
    public function getAdminList(mixed $zoneId, ?string $search, array $paginate = []): LengthAwarePaginator
    {
        return SmartBanner::withStorage()
            ->with('module')
            ->where('zone_id', $zoneId)
            ->when($search, function ($query) use ($search) {
                $keywords = explode(' ', $search);
                $query->where(function ($group) use ($keywords) {
                    foreach ($keywords as $keyword) {
                        $group->orWhereHas('translations', fn ($t) => $t
                            ->where('key', 'title')->where('value', 'like', "%{$keyword}%"));
                    }
                });
            })
            ->latest('id')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function findOrFail(mixed $id): SmartBanner
    {
        return SmartBanner::findOrFail($id);
    }

    public function findForEdit(mixed $id): SmartBanner
    {
        return SmartBanner::withoutGlobalScopes(['translate'])
            ->withStorage()
            ->with('translations')
            ->findOrFail($id);
    }

    public function findForView(mixed $id): SmartBanner
    {
        return SmartBanner::withStorage()->with(['translations', 'module'])->findOrFail($id);
    }

    /** Which `redirect_type` values this module's type allows. */
    public function allowedRedirectsForModule(?Module $module): array
    {
        if (! $module) {
            return self::ALLOWED_REDIRECTS;
        }

        if (in_array($module->module_type, self::MODULE_HOME_ONLY_TYPES, true)) {
            return ['module_home'];
        }

        if (in_array($module->module_type, self::PROVIDER_MODULE_TYPES, true)) {
            return ['module_home', 'store_page'];
        }

        return self::ALLOWED_REDIRECTS;
    }

    public function isProviderModule(?Module $module): bool
    {
        return $module && in_array($module->module_type, self::PROVIDER_MODULE_TYPES, true);
    }

    public function findModule(mixed $moduleId): ?Module
    {
        return $moduleId ? Module::find($moduleId) : null;
    }

    /** The modules served by one zone — the form's module picker. */
    public function modulesForZone(mixed $zoneId): mixed
    {
        return Module::whereHas('zones', fn ($query) => $query->where('zone_id', $zoneId))->get();
    }

    public function findZoneOrFail(mixed $zoneId): Zone
    {
        return Zone::findOrFail($zoneId);
    }

    /** Top-level active categories for a module — the redirect picker. */
    public function categoriesForModule(mixed $moduleId): mixed
    {
        return Category::where('module_id', $moduleId)
            ->where('position', 0)
            ->where('status', 1)
            ->get(['id', 'name'])
            ->map(fn ($row) => ['id' => $row->id, 'name' => $row->name]);
    }

    /** Active stores in a module and zone, with the current locale's name only. */
    public function storesForModuleZone(mixed $moduleId, mixed $zoneId): mixed
    {
        return Store::withoutGlobalScopes()
            ->with(['translations' => fn ($query) => $query->where('locale', app()->getLocale())])
            ->where('module_id', $moduleId)
            ->where('zone_id', $zoneId)
            ->where('status', 1)
            ->get(['id', 'name'])
            ->map(fn ($row) => ['id' => $row->id, 'name' => $row->name]);
    }

    /**
     * Create the banner and its translations in one transaction.
     *
     * The transaction lives here rather than in the controller so the controller needs no `DB`
     * facade — using the fully-qualified name there would have dodged the ratchet while keeping the
     * dependency, which is gaming the measurement.
     *
     * The overlap check aborts with a 409 JsonResponse from inside the transaction; the caller
     * turns that back into a response, so nothing half-written survives.
     */
    public function createWithTranslations(mixed $zoneId, array $payload, mixed $image, array $input): SmartBanner
    {
        return DB::transaction(function () use ($zoneId, $payload, $image, $input) {
            $banner = $this->create($zoneId, $payload, $image);
            $this->saveTranslations($input, $banner);

            return $banner;
        });
    }

    public function updateWithTranslations(SmartBanner $banner, array $payload, mixed $image, array $input): SmartBanner
    {
        return DB::transaction(function () use ($banner, $payload, $image, $input) {
            $this->update($banner, $payload, $image);
            $this->saveTranslations($input, $banner);

            return $banner;
        });
    }

    public function create(mixed $zoneId, array $payload, mixed $image): SmartBanner
    {
        $banner = new SmartBanner;
        $banner->zone_id = $zoneId;
        $this->applyPayload($banner, $payload);
        $banner->image = $image;
        $banner->created_by = 'admin';

        $this->assertNoPositionOverlap($banner);
        $banner->save();

        return $banner;
    }

    public function update(SmartBanner $banner, array $payload, mixed $image = null): SmartBanner
    {
        if ($image !== null) {
            $banner->image = $image;
        }

        $this->applyPayload($banner, $payload);

        $this->assertNoPositionOverlap($banner);
        $banner->save();

        return $banner;
    }

    public function updateStatus(SmartBanner $banner, mixed $status): bool
    {
        $banner->status = (bool) $status;

        return $banner->save();
    }

    /**
     * The image, the translation rows and the storage row all go with it.
     *
     * **One deliberate difference from the original.** It did
     * `Storage::disk(Helpers::getDisk())->delete($path)` — the configured disk only, with no
     * existence check and nothing catching a misconfigured disk. `FileStorage::delete()` is what
     * `Helpers::check_and_delete()` uses everywhere else: it checks and clears **both** the public
     * and the s3 copy and never throws. So an s3 copy that the old code left behind is now removed
     * too (doc section 55.2).
     */
    public function delete(SmartBanner $banner): bool
    {
        if ($banner->image) {
            FileStorage::delete(self::IMAGE_DIR.'/', $banner->image);
        }

        $banner->translations()->delete();
        $banner->storage()->delete();

        return (bool) $banner->delete();
    }

    /** Same disk note as delete() above. */
    public function replaceImage(SmartBanner $banner, mixed $file): string
    {
        if ($banner->image) {
            FileStorage::delete(self::IMAGE_DIR.'/', $banner->image);
        }

        return $this->uploadImage($file);
    }

    public function uploadImage(mixed $file): string
    {
        return FileStorage::upload(self::IMAGE_DIR.'/', $file, 2, 'jpg,jpeg,png,svg');
    }

    /**
     * Two active banners may not share a zone and position while their dates AND times overlap.
     *
     * Aborts with a 409 JSON body rather than returning a flag, which is what the screen's JS
     * reads; moving that decision to the caller would have changed the response shape.
     */
    public function assertNoPositionOverlap(SmartBanner $banner): void
    {
        $query = SmartBanner::withoutGlobalScopes()
            ->where('zone_id', $banner->zone_id)
            ->where('position', $banner->position)
            ->where('status', 1);

        if ($banner->id) {
            $query->where('id', '!=', $banner->id);
        }

        foreach ($query->get() as $other) {
            $datesOverlap = SmartBanner::datesOverlap(
                $banner->active_days,
                $banner->start_date ? Carbon::parse($banner->start_date)->toDateString() : null,
                $banner->end_date ? Carbon::parse($banner->end_date)->toDateString() : null,
                $other->active_days,
                $other->start_date ? Carbon::parse($other->start_date)->toDateString() : null,
                $other->end_date ? Carbon::parse($other->end_date)->toDateString() : null,
            );

            $timesOverlap = SmartBanner::timesOverlap(
                $banner->start_time, $banner->end_time, $other->start_time, $other->end_time,
            );

            if ($datesOverlap && $timesOverlap) {
                abort(response()->json([
                    'status' => false,
                    'message' => translate('messages.This banner overlaps with another in the same position. please change the position or reschedule.'),
                ], 409));
            }
        }
    }

    /**
     * Save both translatable fields, then backfill `en` from the default when the form left the
     * English entry blank -- so a storefront asking for `en` does not get nothing.
     */
    public function saveTranslations(array $input, SmartBanner $banner): void
    {
        $langs = is_array($input['lang'] ?? null) ? $input['lang'] : null;
        $defaultIndex = $langs ? array_search('default', $langs, true) : 0;

        $defaultTitle = is_array($input['title'] ?? null) ? ($input['title'][$defaultIndex] ?? null) : null;
        $defaultSubtitle = is_array($input['subtitle'] ?? null) ? ($input['subtitle'][$defaultIndex] ?? null) : null;

        $translations = app(TranslationService::class);
        $translations->addOrUpdate($input, 'title', 'title', 'SmartBanner', $banner->id, $defaultTitle);
        $translations->addOrUpdate($input, 'subtitle', 'subtitle', 'SmartBanner', $banner->id, $defaultSubtitle);

        if (! $langs) {
            return;
        }

        $enIndex = array_search('en', $langs, true);

        if ($enIndex === false) {
            return;
        }

        $fallbacks = [
            'title' => [($input['title'] ?? [])[$enIndex] ?? null, $defaultTitle],
            'subtitle' => [($input['subtitle'] ?? [])[$enIndex] ?? null, $defaultSubtitle],
        ];

        foreach ($fallbacks as $key => [$enValue, $defaultValue]) {
            if (filled($enValue) || blank($defaultValue)) {
                continue;
            }

            Translation::updateOrCreate([
                'translationable_type' => 'App\\Models\\SmartBanner',
                'translationable_id' => $banner->id,
                'locale' => 'en',
                'key' => $key,
            ], ['value' => $defaultValue]);
        }
    }

    /** `category` and `store_page` targets have a name to show; the other two do not. */
    public function targetLabel(SmartBanner $banner): ?string
    {
        if (! $banner->redirect_target_id) {
            return null;
        }

        if ($banner->redirect_type === 'category') {
            return optional(Category::find($banner->redirect_target_id))->name;
        }

        if ($banner->redirect_type === 'store_page') {
            return optional(Store::withoutGlobalScopes()->with('translations')
                ->find($banner->redirect_target_id))->name;
        }

        return null;
    }

    private function applyPayload(SmartBanner $banner, array $payload): void
    {
        foreach ($payload as $key => $value) {
            $banner->{$key} = $value;
        }
    }

    public function getList(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        $zoneIds = $filters['zone_ids'] ?? [];
        $todayDate = $filters['today_date'];
        $nowTime = $filters['now_time'];

        return ApiCache::remember(
            'smart_banners',
            [
                $zoneIds,
                $todayDate,
                $nowTime,
                app()->getLocale(),
                $this->pageSize($paginate),
                $this->pageNumber($paginate),
            ],
            fn () => $this->buildQuery($zoneIds, $todayDate, $nowTime)
                ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate))
        );
    }

    private function buildQuery(array $zoneIds, string $todayDate, string $nowTime): mixed
    {
        return SmartBanner::translateOnly(['title', 'subtitle'])
            ->with(['storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS)])
            ->active()
            ->when(! empty($zoneIds), fn ($query) => $query->whereIn('zone_id', $zoneIds))
            ->where(fn ($query) => $this->activeDayWindow($query, $todayDate))
            ->where(fn ($query) => $this->activeTimeWindow($query, $nowTime))
            ->select(self::LIST_COLUMNS)
            ->orderBy('position')
            ->orderBy('id', 'desc');
    }

    private function activeDayWindow(mixed $query, string $todayDate): void
    {
        $query->where('active_days', 'everyday')
            ->orWhere(function ($window) use ($todayDate) {
                $window->where('active_days', 'custom_date')
                    ->where('start_date', '<=', $todayDate)
                    ->where('end_date', '>=', $todayDate);
            });
    }

    private function activeTimeWindow(mixed $query, string $nowTime): void
    {
        $query->whereNull('start_time')
            ->orWhere(function ($window) use ($nowTime) {
                $window->where('start_time', '<=', $nowTime)
                    ->where(function ($inner) use ($nowTime) {
                        $inner->whereNull('end_time')
                            ->orWhere('end_time', '>=', $nowTime);
                    });
            });
    }
}
