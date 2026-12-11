<?php

namespace App\Services\Marketing;

use App\Models\ModuleWiseBanner;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\System\TranslationService;

class ModuleWiseBannerService extends BaseService
{
    private const PROMOTIONAL_TYPE = 'promotional_banner';

    private const VIDEO_TYPE = 'video_banner_content';

    private const VIDEO_BANNER_KEYS = ['banner_type', 'banner_video', 'banner_image', 'banner_video_content'];

    private const VIDEO_CONTENT_KEYS = [
        'content1_title', 'content1_subtitle',
        'content2_title', 'content2_subtitle',
        'content3_title', 'content3_subtitle',
    ];

    private const LIST_COLUMNS = ['id', 'key', 'value'];

    /** The one banner the combined promotional screen shows above the fold. */
    public function adminBottomSectionBanner(mixed $moduleId): ?ModuleWiseBanner
    {
        return ModuleWiseBanner::withStorage()
            ->where('module_id', $moduleId)
            ->where('key', 'bottom_section_banner')
            ->first();
    }

    /**
     * Every video-section row for a module, keyed by `key`.
     *
     * One query for the whole section rather than a lookup per key, with `translations`
     * eager-loaded: `getValueAttribute()` reads `$this->translations`, so an untranslated row would
     * otherwise fetch its own on first access.
     */
    public function adminVideoBannersByKey(mixed $moduleId): mixed
    {
        return ModuleWiseBanner::withoutGlobalScope('translate')
            ->withStorage()
            ->with('translations')
            ->where('module_id', $moduleId)
            ->where('type', self::VIDEO_TYPE)
            ->get()
            ->keyBy('key');
    }

    public function findWithStorage(mixed $id): ?ModuleWiseBanner
    {
        return ModuleWiseBanner::withStorage()->find($id);
    }

    public function findOrFail(mixed $id): ModuleWiseBanner
    {
        return ModuleWiseBanner::findOrFail($id);
    }

    /**
     * A parcel module adds a **new** promotional row per upload; every other type edits the one
     * row for that key. Both behaviours are the original's, and the difference is the reason this
     * takes a flag rather than always upserting.
     */
    public function savePromotional(mixed $moduleId, mixed $key, mixed $value, bool $alwaysNew): ModuleWiseBanner
    {
        $banner = $alwaysNew
            ? new ModuleWiseBanner(['module_id' => $moduleId, 'key' => $key, 'type' => self::PROMOTIONAL_TYPE])
            : ModuleWiseBanner::firstOrNew([
                'module_id' => $moduleId,
                'key' => $key,
                'type' => self::PROMOTIONAL_TYPE,
            ]);

        // `new` with a fillable array does not set guarded columns, so they are assigned directly.
        $banner->module_id = $moduleId;
        $banner->key = $key;
        $banner->type = self::PROMOTIONAL_TYPE;
        $banner->value = $value;
        $banner->save();

        return $banner;
    }

    public function updateValue(ModuleWiseBanner $banner, mixed $value): bool
    {
        $banner->value = $value;

        return $banner->save();
    }

    public function updateStatus(ModuleWiseBanner $banner, mixed $status): bool
    {
        $banner->status = $status;

        return $banner->save();
    }

    public function delete(ModuleWiseBanner $banner): bool
    {
        return (bool) $banner->delete();
    }

    /**
     * One video-section row, with its translations.
     *
     * The controller repeated this eight-line block **six times** for the content fields and five
     * more for the banner fields (doc section 53.1). `$field` is the posted array's name, which is
     * also the row's `key` and the translation key -- they were always the same string.
     *
     * `$translate = false` is for the rows that are not language-dependent (`banner_type`,
     * `banner_video`, and the two uploads), which the original also saved without a translation
     * call.
     */
    public function saveVideoValue(mixed $moduleId, string $field, mixed $value, array $input = [], bool $translate = true): ModuleWiseBanner
    {
        $row = ModuleWiseBanner::firstOrNew([
            'module_id' => $moduleId,
            'type' => self::VIDEO_TYPE,
            'key' => $field,
        ]);

        $row->value = $value;
        $row->save();

        if ($translate) {
            app(TranslationService::class)->addOrUpdate(
                $input, $field, $field, 'ModuleWiseBanner', $row->id, $row->value
            );
        }

        return $row;
    }

    /** The row's current stored value, so a form that posts no new file keeps the old one. */
    public function currentVideoValue(mixed $moduleId, string $field): mixed
    {
        return ModuleWiseBanner::firstOrNew([
            'module_id' => $moduleId,
            'type' => self::VIDEO_TYPE,
            'key' => $field,
        ])->value;
    }

    public function getPromotionalBanners(
        array $filters = [],
        array $paginate = []
    ): LengthAwarePaginator {
        return $this->baseQuery($filters['module_id'] ?? null, self::PROMOTIONAL_TYPE)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getVideoContent(array $filters = []): array
    {
        $rows = $this->baseQuery($filters['module_id'] ?? null, self::VIDEO_TYPE)
            ->whereIn('key', [...self::VIDEO_BANNER_KEYS, ...self::VIDEO_CONTENT_KEYS])
            ->get()
            ->keyBy('key')
            ->toBase();

        return [
            'banners' => $rows->only(self::VIDEO_BANNER_KEYS)->all(),
            'contents' => $rows->only(self::VIDEO_CONTENT_KEYS)->values()->all(),
        ];
    }

    private function baseQuery(mixed $moduleId, string $type): mixed
    {
        return ModuleWiseBanner::with([
            'storage' => fn ($query) => $query->select(STORAGE_RELATION_COLUMNS),
            'translations' => fn ($query) => $query->where('locale', app()->getLocale())
                ->select(TRANSLATION_RELATION_COLUMNS),
        ])
            ->withoutGlobalScope('translate')
            ->active()
            ->where('module_id', $moduleId)
            ->where('type', $type)
            ->select(self::LIST_COLUMNS);
    }
}
