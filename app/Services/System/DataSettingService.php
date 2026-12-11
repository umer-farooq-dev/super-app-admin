<?php

namespace App\Services\System;

use App\CentralLogics\Helpers;
use App\Models\DataSetting;
use App\Models\Translation;
use App\Services\BaseService;
use Illuminate\Http\Request;
use App\Support\Cache\ApiCache;

class DataSettingService extends BaseService
{
    private static array $serviceFlagMemo = [];

    private const REACT_LANDING_TYPES = ['react_landing_page', 'module_home_page_data', 'module_vendor_registration_data'];
    private const APP_DOWNLOAD_KEYS = ['download_user_app_section_status', 'download_user_app_title'];
    private const MAINTENANCE_KEYS = ['maintenance_system_setup', 'maintenance_duration_setup', 'maintenance_message_setup'];
    private const RIDE_SHARE_CONFIG_KEYS = [
        'rider_can_review_customer', 'safety_feature_status', 'ride_safety_delay_time', 'ride_safety_delay_time_format',
        'safety_feature_after_ride_complete_status', 'safety_feature_after_ride_complete_time', 'safety_feature_after_ride_complete_time_format',
        'emergency_govt_number', 'ride_commission', 'search_radius', 'rider_completion_radius', 'bid_on_fare', 'rider_referal_status',
        'ride_otp_confirmation', 'ride_request_active_time', 'toggle_rider_registration', 'show_rider_earning', 'rider_level_status',
        'rider_tips_status', 'cash_in_hand_overflow_rider', 'rider_max_cash_in_hand', 'min_amount_to_pay_rider', 'rider_loyality_point_status',
        'rider_loyality_point_conversion_rate', 'rider_min_loyality_point_to_convert', 'rider_referal_amount', 'rider_referal_bonus',
        'customer_route_preference',
    ];
    private const LANDING_PAGE_TYPE = 'admin_landing_page';
    private const PRO_TERMS_TYPE = 'pro_customer_terms';
    private const PRO_BENEFITS_TYPE = 'pro_customer_benefits';
    private const PRO_TERMS_KEYS = ['page_title', 'page_description', 'page_status', 'page_image'];
    private const PRO_BENEFIT_STATUS_KEYS = ['discount_status', 'delivery_fee_status', 'coupon_status', 'discount_setup_mode'];
    private const PRO_TERMS_TRANSLATION_KEYS = [
        'page_title' => 'pro_terms_page_title',
        'page_description' => 'pro_terms_page_description',
    ];
    public function getReactLandingSettings(): array
    {
        return $this->keyedSettings(
            $this->storedQuery()->with('translations')->whereIn('type', self::REACT_LANDING_TYPES)->get()
        );
    }
    public function getFlutterLandingSettings(): array
    {
        return $this->keyedSettings(
            $this->storedQuery()->with('translations')->where('type', 'flutter_landing_page')->get()
        );
    }
    public function getAppDownloadSettings(): array
    {
        return $this->keyedSettings(
            $this->storedQuery()->with('translations')
                ->where('type', 'app_settings')
                ->whereIn('key', self::APP_DOWNLOAD_KEYS)
                ->get()
        );
    }
    public function getUserAppDownloadLinks(): array
    {
        $links = ApiCache::remember('data_settings', 'flutter_landing_page', function () {
            return $this->valuesByTypeAndKeys('flutter_landing_page', ['download_user_app_links'])->toArray();
        });

        return json_decode($links['download_user_app_links'] ?? '', true) ?: [];
    }
    public function getMaintenanceMode(): array
    {
        return ApiCache::remember('data_settings', 'maintenance_mode', function () {
            return $this->valuesByTypeAndKeys('maintenance_mode', self::MAINTENANCE_KEYS)
                ->map(fn ($value) => json_decode($value, true))
                ->toArray();
        });
    }
    public function getRideShareConfigs(): mixed
    {
        return DataSetting::whereIn('key', self::RIDE_SHARE_CONFIG_KEYS)
            ->where('type', 'ride_share_business_settings')
            ->pluck('value', 'key');
    }
    public function getRideSharePageRows(): mixed
    {
        return $this->storedQuery()->where('type', 'react_ride_share_page')->get()->keyBy('key');
    }
    public function getServiceModuleSettings(): mixed
    {
        return $this->byConditions(['type' => 'service_business_settings'])->pluck('value', 'key');
    }
    public function findStatusValue(string $key): mixed
    {
        return ApiCache::remember('data_settings', $key, function () use ($key) {
            return $this->byConditions(['key' => $key])->value('value');
        }) ?? 0;
    }
    public function findValueByKey(string $key): mixed
    {
        return $this->byConditions(['key' => $key])->first()->value ?? 0;
    }
    public function findValueByKeyAndType(string $key, mixed $type): mixed
    {
        return $this->byConditions(['key' => $key, 'type' => $type])->first()?->value;
    }
    public function getValuesByKey(string $key): array
    {
        return DataSetting::where('key', $key)
            ->whereNotNull('value')->where('value', '!=', 0)
            ->select('value')->get()
            ->map(fn ($row) => $row->value)->all();
    }
    public function proBenefitStatusFlags(): array
    {
        return $this->translationsUnscopedQuery()
            ->where('type', self::PRO_BENEFITS_TYPE)
            ->whereIn('key', self::PRO_BENEFIT_STATUS_KEYS)
            ->pluck('value', 'key')
            ->toArray();
    }
    public function proTermsPage(string $locale): array
    {
        $rows = $this->translationsUnscopedQuery()
            ->withStorage()
            ->with(['translations' => fn ($query) => $query
                ->where('locale', $locale)
                ->whereIn('key', array_values(self::PRO_TERMS_TRANSLATION_KEYS))
                ->select(TRANSLATION_RELATION_COLUMNS)])
            ->where('type', self::PRO_TERMS_TYPE)
            ->whereIn('key', self::PRO_TERMS_KEYS)
            ->get(['id', 'key', 'value'])
            ->keyBy('key');

        $imageRow = $rows->get('page_image');
        $imageValue = $imageRow?->getRawOriginal('value');

        return [
            'page_status' => (int) ($rows->get('page_status')?->getRawOriginal('value') ?? 0),
            'page_title' => $this->proTermsValue($rows->get('page_title'), self::PRO_TERMS_TRANSLATION_KEYS['page_title']),
            'page_description' => $this->proTermsValue($rows->get('page_description'), self::PRO_TERMS_TRANSLATION_KEYS['page_description']),
            'page_image' => $imageValue && $imageValue !== 'def.png' ? $imageValue : null,
            'page_image_disk' => $imageRow?->storage[0]?->value ?? 'public',
        ];
    }
    public function localizedContent(string $page, string $locale): string
    {
        $content = $this->translationsUnscopedQuery()
            ->with(['translations' => fn ($query) => $query->where('locale', $locale)->select(TRANSLATION_RELATION_COLUMNS)])
            ->where('type', self::LANDING_PAGE_TYPE)
            ->where('key', $page)
            ->first(['id', 'key', 'value']);

        if ($content && count($content->translations) > 0) {
            return (string) $content->translations[0]['value'];
        }

        return (string) ($content->value ?? '');
    }
    public function getValuesByType(string $type): array
    {
        return $this->byConditions(['type' => $type])->pluck('value', 'key')->toArray();
    }
    public function saveValue(string $key, string $type, mixed $value): void
    {
        $setting = DataSetting::firstOrNew(['key' => $key, 'type' => $type]);
        $setting->value = $value;
        $setting->save();

        if (addon_published_status('RideShare')) {
            \Modules\RideShare\Support\BusinessConfigCache::flush();
        }
    }

    /**
     * One translatable landing-page row: the default-language text on the row itself, and a
     * translation row per other posted locale.
     *
     * For the module landing sections (download-app, vendor registration), whose forms post
     * parallel `lang[]` and `<field>[]` arrays. `firstOrNew` on the key alone rather than on
     * key+type: these rows predate the type column and some were written without it.
     */
    public function saveTranslatedValue(Request $request, string $key, string $type, string $field, $lang, string $modelName): void
    {
        $setting = DataSetting::firstOrNew(['key' => $key]);
        $setting->type = $type;
        $setting->key = $key;
        $setting->value = $request->{$field}[array_search('default', $lang)];
        $setting->save();

        Helpers::add_or_update_translations(
            request: $request,
            key_data: $key,
            name_field: $field,
            model_name: $modelName,
            data_id: $setting->id,
            data_value: $setting->value
        );
    }

    /**
     * The landing-page settings form's unit of work: for each key, the default-language text on
     * the DataSetting row and a translation row per other posted locale.
     *
     * Matched on type **and** key, unlike saveTranslatedValue() above, which matches on key
     * alone. The three landing pages (admin, react, flutter) reuse key names such as
     * `fixed_header_title`, so matching on key alone would have them overwrite each other.
     *
     * Translations go through TranslationService::addOrUpdate(), which makes the same three
     * decisions the screens made inline: skip the 'default' locale, fall back to the row's own
     * value when the default-language field was submitted empty, and otherwise write what was
     * posted. It differs in one way: it logs a failure instead of letting it surface.
     */
    public function saveTypedTranslatedValues(Request $request, string $type, array $keys): void
    {
        foreach ($keys as $key) {
            $setting = DataSetting::firstOrNew(['type' => $type, 'key' => $key]);
            $setting->key = $key;
            $setting->type = $type;
            $setting->value = $request->{$key}[array_search('default', $request->lang)];
            $setting->save();

            // Positional, not named: this service takes camelCase parameters while the Helpers
            // facade it replaced took snake_case ones.
            app(TranslationService::class)->addOrUpdate(
                $request,
                $key,
                $key,
                'DataSetting',
                $setting->id,
                $setting->getRawOriginal('value')
            );
        }
    }

    /**
     * One row written through the query builder.
     *
     * Three setters sit on this service and the difference between them is not cosmetic:
     *   - saveValue()              Eloquent save, **plus** a RideShare config-cache flush.
     *   - saveTypedValue()         Eloquent save, no flush.
     *   - saveRowWithoutEvents()   query builder: no flush and **no model events**.
     *
     * DataSetting::boot() registers a `saved` hook (recordStorageDisk), so an Eloquent save and
     * an updateOrInsert do not do the same thing. The FCM forms and the login-URL form both used
     * updateOrInsert, so this one keeps doing that.
     */
    public function saveRowWithoutEvents(string $type, string $key, mixed $value): void
    {
        DataSetting::updateOrInsert(
            ['key' => $key, 'type' => $type],
            ['value' => $value]
        );
    }


    /**
     * One row of a given type, saved through Eloquent so the model's `saved` hook still runs.
     *
     * Not saveValue(): that also flushes the RideShare config cache, which the screens calling
     * this (the policy status toggles, the landing meta-data form) never did.
     */
    public function saveTypedValue(string $type, string $key, mixed $value): void
    {
        $setting = DataSetting::firstOrNew(['key' => $key, 'type' => $type]);
        $setting->value = $value;
        $setting->save();
    }

    /**
     * The row a screen is about to write, created in memory if it does not exist yet.
     *
     * For the handful of saves that read the existing value before replacing it -- an image that
     * has to be deleted from disk first, a JSON blob that is merged with what is already there.
     * Those cannot go through saveTypedValue(), which only takes the new value.
     */
    public function rowForWrite(string $type, string $key): DataSetting
    {
        return DataSetting::firstOrNew(['key' => $key, 'type' => $type]);
    }

    public function insertKeyIfMissing(string $key, string $type, mixed $value = null): bool
    {
        if (! DataSetting::where('key', $key)->where('type', $type)->exists()) {
            $this->saveValue($key, $type, $value);
        }

        return true;
    }

    public function findByTypeAndKey(string $type, string $key): ?DataSetting
    {
        return DataSetting::where('type', $type)->where('key', $key)->first();
    }

    public function getLandingMetaData(): mixed
    {
        return ApiCache::remember('landing', 'meta_data_'.app()->getLocale(), function () {
            return DataSetting::withStorage()->where('type', 'admin_landing_page')
                ->whereIn('key', ['meta_title', 'meta_description', 'meta_image'])
                ->get()
                ->keyBy('key');
        });
    }

    public function getLandingPolicyStatuses(): array
    {
        return ApiCache::remember('landing', 'policy_statuses_'.app()->getLocale(), function () {
            return DataSetting::where('type', 'admin_landing_page')
                ->whereIn('key', ['shipping_policy_status', 'refund_policy_status', 'cancellation_policy_status'])
                ->pluck('value', 'key')
                ->toArray();
        });
    }

    public function findLoginUrlKey(string $type): mixed
    {
        $data = DataSetting::whereIn('key', [
            'store_employee_login_url',
            'store_login_url',
            'admin_employee_login_url',
            'admin_login_url',
        ])->pluck('key', 'value')->toArray();

        return array_search($type, $data);
    }

    public function serviceProviderCategoryStatus(): bool
    {
        return self::$serviceFlagMemo['service_provider_category_status']
            ??= $this->serviceFlagEnabled('service_provider_category_status');
    }

    public function serviceProviderVerifiedBadgeStatus(): bool
    {
        return self::$serviceFlagMemo['service_provider_verified_badge']
            ??= $this->serviceFlagEnabled('service_provider_verified_badge');
    }

    private function serviceFlagEnabled(string $key): bool
    {
        return (int) DataSetting::withoutTranslation()->where('type', 'service_business_settings')
            ->where('key', $key)->value('value') === 1;
    }

    /**
     * One row with its translations and the 'translate' scope off: what an edit screen needs,
     * where the form shows the stored text per locale rather than the resolved one.
     */
    public function editableRow(string $type, string $key): ?DataSetting
    {
        return $this->translationsUnscopedQuery()
            ->with('translations')
            ->where('type', $type)
            ->where('key', $key)
            ->first();
    }

    /** The same, for a named set of keys, keyed by key -- the meta-data forms. */
    public function editableRowsForKeys(string $type, array $keys): mixed
    {
        return $this->translationsUnscopedQuery()
            ->withStorage()
            ->with('translations')
            ->where('type', $type)
            ->whereIn('key', $keys)
            ->get()
            ->keyBy('key');
    }

    public function getEditableRowsByType(string $type): mixed
    {
        return $this->translationsUnscopedQuery()
            ->withStorage()
            ->with('translations')
            ->where('type', $type)
            ->get()
            ->keyBy('key');
    }

    private function storedQuery(): mixed
    {
        return DataSetting::withStorage();
    }
    private function translationsUnscopedQuery(): mixed
    {
        return DataSetting::withoutGlobalScope('translate');
    }
    private function valuesByTypeAndKeys(string $type, array $keys): mixed
    {
        return DataSetting::where('type', $type)->whereIn('key', $keys)->pluck('value', 'key');
    }
    private function byConditions(array $conditions): mixed
    {
        return DataSetting::where($conditions);
    }
    private function keyedSettings(mixed $rows): array
    {
        $settings = [];

        foreach ($rows as $row) {
            $settings[$row->key] = count($row->translations) > 0 ? $row->translations[0]['value'] : $row->value;

            if (isset($row->storage)) {
                $settings[$row->key . '_storage'] = $row?->storage[0]?->value ?? 'public';
            }
        }

        return $settings;
    }
    private function proTermsValue(?DataSetting $row, string $translationKey): ?string
    {
        if (! $row) {
            return null;
        }

        $translated = $row->translations->firstWhere('key', $translationKey)?->value;

        return $translated ?: $row->getRawOriginal('value');
    }

    // ================================================================= the admin panel
    //
    // The Pro terms-and-conditions page (doc section 72).

    /**
     * What the terms editor needs.
     *
     * **Not** `proTermsPage()`: that one resolves one locale for the storefront and hands back
     * finished strings. The editor edits every locale at once, so it needs the raw rows, their ids
     * (the translation rows hang off them) and all the translations, not just the current locale's.
     *
     * `def.png` is the seeded placeholder, not an image anyone uploaded, so it reads as none.
     */
    public function adminProTerms(): array
    {
        $rows = DataSetting::withStorage()->where('type', self::PRO_TERMS_TYPE)->get();

        $titleRow = $rows->firstWhere('key', 'page_title');
        $descRow = $rows->firstWhere('key', 'page_description');
        $imageRow = $rows->firstWhere('key', 'page_image');
        $imageValue = $imageRow?->getRawOriginal('value');

        return [
            'termsTitleRow' => $titleRow,
            'termsDescRow' => $descRow,
            'termsStatus' => (int) ($rows->firstWhere('key', 'page_status')?->getRawOriginal('value') ?? 0),
            'termsImageUrl' => ($imageValue && $imageValue !== 'def.png')
                ? Helpers::get_full_url(self::PRO_TERMS_TYPE, $imageValue, $imageRow->storage[0]?->value ?? 'public')
                : '',
            'termsTranslations' => Translation::where('translationable_type', DataSetting::class)
                ->whereIn('translationable_id', array_filter([$titleRow?->id, $descRow?->id]))
                ->get(),
        ];
    }

    /**
     * Save the terms page.
     *
     * The image is only replaced when one was posted, so saving the text alone keeps it. The title
     * and description rows are written first and then read back, because the translation rows key
     * off their ids and the row may not have existed yet.
     */
    public function adminSaveProTerms(Request $request): void
    {
        $defaultIndex = array_search('default', $request->lang ?? ['default']);
        $type = self::PRO_TERMS_TYPE;

        $this->saveValue('page_status', $type, (int) $request->input('page_status', 0));

        if ($request->hasFile('page_image')) {
            $this->saveValue('page_image', $type, Helpers::upload($type.'/', 'png', $request->file('page_image')));
        }

        $this->saveValue('page_title', $type, $request->page_title[$defaultIndex] ?? $request->page_title[0]);
        $titleRow = DataSetting::where(['key' => 'page_title', 'type' => $type])->first();

        $this->saveValue('page_description', $type, $request->page_description[$defaultIndex] ?? $request->page_description[0]);
        $descRow = DataSetting::where(['key' => 'page_description', 'type' => $type])->first();

        foreach ([
            ['pro_terms_page_title', 'page_title', $titleRow],
            ['pro_terms_page_description', 'page_description', $descRow],
        ] as [$keyData, $field, $row]) {
            if (! $row) {
                continue;
            }

            Helpers::add_or_update_translations(
                request: $request,
                key_data: $keyData,
                name_field: $field,
                model_name: DataSetting::class,
                data_id: $row->id,
                data_value: $row->getRawOriginal('value'),
                model_class: true,
            );
        }
    }

    /** A brand-new row for a type/key pair, for the image galleries that add rows per upload. */
    public function createRow(string $type, string $key): DataSetting
    {
        return DataSetting::create(['type' => $type, 'key' => $key]);
    }

    /** One row matched on its stored value too -- the galleries key images that way. */
    public function findByTypeKeyAndValue(string $type, string $key, mixed $value): ?DataSetting
    {
        return DataSetting::where('type', $type)
            ->where('key', $key)
            ->where('value', $value)
            ->first();
    }

    /**
     * One row written with Eloquent's updateOrCreate.
     *
     * A fourth write path, and the difference is again not cosmetic: updateOrCreate fires the
     * model's `saved` hook like saveTypedValue(), but it also mass-assigns, so it writes a row
     * whose attributes come straight from the array rather than through the accessor.
     */
    public function updateOrCreateRow(string $type, string $key, mixed $value): void
    {
        DataSetting::updateOrCreate(
            ['key' => $key, 'type' => $type],
            ['value' => $value]
        );
    }

    /** Several keys' values, keyed by key, regardless of type -- the login-URL screen. */
    public function valuesForKeys(array $keys): array
    {
        return array_column(
            DataSetting::whereIn('key', $keys)->get(['key', 'value'])->toArray(),
            'value',
            'key'
        );
    }

    /** The saved list of systems under maintenance, as stored. */
    public function maintenanceSystemSetupValue()
    {
        return DataSetting::where('type', 'maintenance_mode')->where('key', 'maintenance_system_setup')->value('value') ?? '[]';
    }

    /** Removes the maintenance system, duration and message rows. */
    public function clearMaintenanceSettings()
    {
        return DataSetting::where('type', 'maintenance_mode')
                ->whereIn('key', ['maintenance_system_setup', 'maintenance_duration_setup', 'maintenance_message_setup'])
                ->delete();
    }

    /** Saves one maintenance setting row by key. */
    public function saveMaintenanceSetting($key, $value)
    {
        return DataSetting::updateOrCreate(
            ['key' => $key,   'type' => 'maintenance_mode'],
            ['value' => $value]
        );
    }

    /** The admin landing-page rows with their translations and storage disk. */
    public function adminLandingRows()
    {
        return DataSetting::with('translations', 'storage')->where('type', 'admin_landing_page')->get();
    }

    /** The first row for a key, whatever its type -- the public pages read their text this way. */
    public function firstByKey($name): ?DataSetting
    {
        return DataSetting::where(['key' => $name])->first();
    }

    /** The first row for a key with only the translations of one locale. */
    public function firstByKeyForLocale($name, $lang): ?DataSetting
    {
        return DataSetting::withoutGlobalScope('translate')->with(['translations' => function ($query) use ($lang) {
            return $query->where('locale', $lang);
        }])->where(['key' => $name])->first();
    }

    /** The maintenance message setup, json-decoded, for the vendor-panel maintenance page. */
    public function maintenanceMessageSetupDecoded(): array
    {
        return DataSetting::where('type', 'maintenance_mode')
            ->whereIn('key', ['maintenance_message_setup'])
            ->pluck('value', 'key')
            ->map(fn ($value) => json_decode($value, true))
            ->toArray();
    }

    /** The configured login-page urls keyed by setting name. */
    public function loginUrlSettings(): array
    {
        return array_column(DataSetting::whereIn('key', ['store_employee_login_url', 'store_login_url', 'admin_employee_login_url', 'admin_login_url'
        ])->get(['key', 'value'])->toArray(), 'value', 'key');
    }
}
