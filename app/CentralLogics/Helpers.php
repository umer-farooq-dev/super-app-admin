<?php

namespace App\CentralLogics;

use App\Models\Item;
use App\Models\Store;
use App\Traits\Model\HasStorageTrait;
use App\Traits\Notification\NotificationDataSetUpTrait;
use App\Traits\Payment\PaymentGatewayTrait;
use DateTime;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\RideShare\Entities\RideReview;
use Mpdf\Mpdf;
use App\Support\Cache\ApiCache;
use App\Support\Notification\NotificationGate;
use App\Services\System\BusinessSettingService;
use App\Services\System\ValidationErrorService;
use App\Services\System\DateTimeFormatService;
use App\Services\System\DistanceService;
use App\Services\Order\ExpenseService;
use App\Services\Promotion\StoreDiscountResolver;
use App\Services\Store\StoreConfigService;
use App\Services\Store\StoreCategoryService;
use App\Services\Store\StoreService;
use App\Services\Item\AddonService;
use App\Services\Item\TagService;
use App\Services\Item\CategoryService;
use App\Services\Zone\ZoneService;
use App\Services\DeliveryMan\DmReviewService;
use App\Services\System\FaqService;
use App\Services\System\SocialMediaService;
use App\Services\Marketing\FlashSaleItemService;
use App\Services\Auth\PasswordResetService;
use App\Support\Vendor\StoreContext;
use App\Services\System\NotificationSettingService;
use App\Services\Parcel\ParcelReturnFeeService;
use App\Services\Marketing\ReactPromotionalBannerService;
use Modules\TaxModule\Services\SystemTaxSetupService;
use App\Services\System\TranslationService;
use App\Services\Customer\VisitorLogService;
use App\Services\Payment\SettingService;
use App\Services\System\CurrencyService;
use App\Services\System\DataSettingService;
use App\Services\System\ModuleService;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\Payment\SubscriptionPackageService;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\DeliveryMan\DeliverymanLoyaltyPointHistoryService;
use App\Services\Customer\UserService;
use App\Support\Notification\NotificationText;
use App\Support\Notification\Sms;
use App\Support\Storage\FileStorage;
use App\Services\System\PdfService;

class Helpers
{
    use NotificationDataSetUpTrait, PaymentGatewayTrait;

    /**
     * Read off the authenticated vendor's own store on essentially every vendor panel request.
     * Loaded here rather than through Vendor::$with, which would also apply to admin vendor
     * lists and chunked exports where none of it is needed.
     */
    /**
     * Delegates to {@see ValidationErrorService::format()}, which holds the body.
     *
     * Kept because 47 files outside this refactor still call it.
     */
    public static function error_processor($validator)
    {
        return app(ValidationErrorService::class)->format($validator);
    }

    /**
     * Delegates to {@see \App\Support\JsonArray::decode()}.
     *
     * Kept because 46 other files still call it.
     */
    public static function decodeJsonToArray($value, $default = [])
    {
        return \App\Support\JsonArray::decode($value, $default);
    }

    public static function schedule_order()
    {
        return (bool) self::get_business_settings('schedule_order');
    }

    /** Delegates to {@see \App\Services\Item\VariationService::combinations()}. Kept because 5 calls in 3 other files still use it. */
    public static function combinations($arrays)
    {
        return app(\App\Services\Item\VariationService::class)->combinations($arrays);
    }

    /** Delegates to {@see \App\Services\Item\VariationService::variationPrice()}. */
    public static function variation_price($product, $variation)
    {
        return app(\App\Services\Item\VariationService::class)->variationPrice($product, $variation);
    }

    /**
     * Delegates to {@see \App\Services\Item\VariationService::variationType()}, which holds the body and
     * the explanation of what this resolves.
     *
     * The `?string` return type is kept here on purpose: a `type` stored as an array makes this throw a
     * TypeError today, and the delegate must not widen that.
     */
    public static function variationType($match): ?string
    {
        return app(\App\Services\Item\VariationService::class)->variationType($match);
    }

    /** Delegates to {@see \App\Services\Item\VariationService::posVariationPrice()}. */
    public static function pos_variation_price($product, $variation)
    {
        return app(\App\Services\Item\VariationService::class)->posVariationPrice($product, $variation);
    }

    public static function serviceProviderVerifiedBadgeStatus(): bool
    {
        return app(DataSettingService::class)->serviceProviderVerifiedBadgeStatus();
    }

    public static function moduleTypeById(?int $moduleId): ?string
    {
        return app(ModuleService::class)->memoizedTypeById($moduleId);
    }

    public static function get_verified_seller_status(?Store $store = null, mixed $storeConfig = null): int
    {
        $storeConfig ??= $store?->storeConfig;

        $enabled = self::moduleTypeById($store?->module_id) === 'service'
            ? self::serviceProviderVerifiedBadgeStatus()
            : (bool) self::get_business_settings('verified_seller_badge');

        return (int) ($enabled && $storeConfig?->verified_seller);
    }

    public static function pro_discount_data($order): array
    {
        $pro = method_exists($order, 'orderProDiscount') ? $order->orderProDiscount : $order->proDiscount;

        return [
            'pro_discount' => (float) ($pro?->amount_saved ?? 0),
            'benefit_type' => $pro?->benefit_type,
            'delivery_fee_reduction_amount' => (float) ($pro?->delivery_fee_reduction_amount ?? 0),
            'delivery_offer_type' => $pro?->delivery_offer_type,
        ];
    }

    /**
     * Delegates to {@see \App\Services\DeliveryMan\DeliveryManService::listFormatting()}.
     *
     * Kept because `AdminDashboardService` still calls it in three places.
     */
    public static function deliverymen_list_formatting($data)
    {
        return app(\App\Services\DeliveryMan\DeliveryManService::class)->listFormatting($data);
    }

 

    public static function clearReferenceLookupMemo(): void
    {
        foreach ([ModuleService::class, AddonService::class, TagService::class, CategoryService::class] as $service) {
            $service::forgetMemo();
        }
    }

    /**
     * module_type is read off Store from shared partials that have no say in how the store was
     * queried, so resolving it through the relation makes every one of those a lazy load. The
     * modules table is small and fixed for the request, so it is resolved from a memoized map.
     */
    public static function module_type_by_id($module_id): ?string
    {
        return app(ModuleService::class)->memoizedTypeById($module_id);
    }

    public static function clearBusinessSettingsCache(): void
    {
        BusinessSettingService::forgetCache();
        BusinessSettingService::forgetModelMemo();
        self::deleteCacheData('business_settings_all_data');

        // The distance unit is memoised per request inside DistanceService; drop it here so a
        // save-then-render request cannot keep quoting the old unit. This method is already
        // called from BusinessSetting::saved(), so every write path is covered.
        app(DistanceService::class)->forgetUnit();
    }

    public static function get_business_settings($key, $json_decode = true, $relations = [])
    {
        return app(BusinessSettingService::class)->value($key, $json_decode, $relations);
    }

    /**
     * Delegates to {@see BusinessSettingService::valuesFor()}, which is the same loop.
     */
    public static function get_business_settings_many(array $keys, $json_decode = false): array
    {
        return app(BusinessSettingService::class)->valuesFor($keys, $json_decode);
    }

    public static function copyright_text()
    {
        return translate('Copyright').' '.date('Y').' '.self::get_business_settings('business_name', false).'. '.translate('All rights reserved');
    }

    public static function copyright_placeholder()
    {
        return translate('Ex').':'.' '.self::copyright_text();
    }

    public static function get_business_data($name)
    {
        return self::get_business_settings($name);
    }

    /**
     * The admin-chosen name for the order "additional charge" line, translated.
     *
     * Every order, invoice, report and export labels this line, so they all go through here:
     * a custom name and the 'Additional charge' fallback resolve to one translation entry each
     * instead of every view spelling its own fallback key.
     */
    public static function additional_charge_label(): string
    {
        $name = self::get_business_settings('additional_charge_name');

        return translate(is_string($name) && trim($name) !== '' ? $name : 'Additional charge');
    }

    public static function toggle_verified_seller(Store $store, ?int $status = null): int
    {
        return app(StoreConfigService::class)->toggleVerifiedSeller($store, $status);
    }

    public static function mark_verified_badge_popup_seen(Store $store): int
    {
        return app(StoreConfigService::class)->markVerifiedBadgePopupSeen($store);
    }

    public static function get_verified_seller_eligible_stores(bool $countOnly = false, ?string $moduleId = null, bool $waitForResult = false): mixed
    {
        return app(StoreService::class)->getVerifiedSellerEligibleStores($countOnly, $moduleId, $waitForResult);
    }

    public static function get_verified_seller_eligible_providers(bool $countOnly = false, ?string $moduleId = null, bool $waitForResult = false): mixed
    {
        return app(StoreService::class)->getVerifiedSellerEligibleProviders($countOnly, $moduleId, $waitForResult);
    }

    public static function currency_code()
    {
        return app(CurrencyService::class)->code();
    }

    public static function currency_symbol()
    {
        return app(CurrencyService::class)->symbol();
    }

    public static function highlight($text)
    {
        if (! $text) {
            return '';
        }

        return preg_replace('/\$(.+?)\$/', '<span class="hl">$1</span>', e($text));
    }

    public static function format_currency($value)
    {
        return app(CurrencyService::class)->format($value);
    }

    public static function dm_rating_count($deliveryman_id, $rating)
    {
        return app(DmReviewService::class)->countByRating($deliveryman_id, $rating);
    }

    public static function rider_rating_count($rider_id, $rating)
    {
        return RideReview::active()->where(['received_by' => $rider_id, 'review_for' => 'driver', 'rating' => $rating])->count();
    }

    public static function tax_calculate($item, $price)
    {
        if ($item['tax_type'] == 'percent') {
            $price_tax = ($price / 100) * $item['tax'];
        } else {
            $price_tax = $item['tax'];
        }

        return $price_tax;
    }

    public static function discount_calculate($product, $price)
    {
        if ($product['store_discount']) {
            $price_discount = ($price / 100) * $product['store_discount'];
        } elseif ($product['discount_type'] == 'percent') {
            $price_discount = ($price / 100) * $product['discount'];
        } else {
            $price_discount = $product['discount'];
        }

        return $price_discount;
    }

    public static function get_product_discount($product)
    {
        $store_discount = self::get_store_discount($product->store);
        if ($store_discount) {
            $discount = $store_discount['discount'].' %';
        } elseif ($product['discount_type'] == 'percent') {
            $discount = $product['discount'].' %';
        } else {
            $discount = self::format_currency($product['discount']);
        }

        return $discount;
    }

    /**
     * Delegates to {@see \App\Services\Promotion\ItemDiscountService::productDiscount()}.
     *
     * Kept because 20 other files still call it: 5 services, 4 resources, 3 views, 3 controllers, 2 traits,
     * 2 module files and `app/Builder/Support/ItemPricing.php`. Not safely inlined: the service owns the
     * single process-wide flash-sale memo, so every caller must reach the same method.
     */
    public static function product_discount_calculate($product, $price, $store, $check_store_discount = true)
    {
        return app(\App\Services\Promotion\ItemDiscountService::class)->productDiscount($product, $price, $store, $check_store_discount);
    }

    /** Delegates to {@see \App\Services\Promotion\ItemDiscountService::serviceDiscount()}. */
    public static function service_discount_calculate($service, $price, $store, $check_store_discount = true)
    {
        return app(\App\Services\Promotion\ItemDiscountService::class)->serviceDiscount($service, $price, $store, $check_store_discount);
    }

    public static function get_price_range($product, $discount = false)
    {
        $lowest_price = $product->price;
        $highest_price = $product->price;
        if ($product->variations && is_array(json_decode($product['variations'], true))) {
            foreach (json_decode($product->variations) as $key => $variation) {
                if ($lowest_price > $variation->price) {
                    $lowest_price = round($variation->price, 2);
                }
                if ($highest_price < $variation->price) {
                    $highest_price = round($variation->price, 2);
                }
            }
        }

        if ($discount) {
            $lowest_price -= self::product_discount_calculate($product, $lowest_price, $product->store)['discount_amount'];
            $highest_price -= self::product_discount_calculate($product, $highest_price, $product->store)['discount_amount'];
        }
        $lowest_price = self::format_currency($lowest_price);
        $highest_price = self::format_currency($highest_price);

        if ($lowest_price == $highest_price) {
            return $lowest_price;
        }

        return $lowest_price.' - '.$highest_price;
    }

    public static function get_food_price_range($product, $discount = false)
    {
        $lowest_price = $product->price;

        if ($discount) {
            $lowest_price -= self::product_discount_calculate($product, $lowest_price, $product->store)['discount_amount'];

        }
        $lowest_price = self::format_currency($lowest_price);

        return $lowest_price;
    }

    /**
     * The store-wide rate in force right now, or null.
     *
     * Both product_discount_calculate() and service_discount_calculate() call this, which is why
     * Happy Hour is resolved HERE rather than in either of them: one insertion point, and the two
     * near-identical folds downstream cannot drift apart on which promotion won.
     *
     * The returned array gains a 'source' key -- 'happy_hour' or 'store_discount'. Additive, so
     * callers reading only discount / min_purchase / max_discount are unaffected, but it is what
     * lets a caller label the discount_type correctly and lets accounting find the right bearer:
     * a happy hour is borne 100% by the vendor under its own expense type, while an ordinary
     * store discount is split with the admin on commission stores.
     */
    public static function get_store_discount($store)
    {
        return app(StoreDiscountResolver::class)->resolve($store);
    }

    public static function remove_dir($dir)
    {
        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != '.' && $object != '..') {
                    if (filetype($dir.'/'.$object) == 'dir') {
                        Helpers::remove_dir($dir.'/'.$object);
                    } else {
                        unlink($dir.'/'.$object);
                    }
                }
            }
            reset($objects);
            rmdir($dir);
        }
    }

    public static function get_store_id()
    {
        return self::get_store_data()?->id;
    }

    /**
     * Vendor-panel routes that take a store id from the URL or the form must only ever act on
     * the store the panel is working on (StoreContext). Answers 404 rather than 403 so a probe
     * cannot tell a foreign store from a missing one. Deliberately the *current* store, not any
     * store the actor may access: these actions read the rest of their state from the current
     * store, so acting on another one would mix the two.
     */
    public static function abort_unless_current_store(mixed $storeId): void
    {
        StoreContext::abortUnlessCurrent($storeId);
    }

    public static function get_vendor_id()
    {
        return self::vendor_panel_actor(fn ($vendor) => $vendor->id, fn ($employee) => $employee->vendor_id);
    }

    private static function vendor_panel_actor(callable $fromVendor, callable $fromEmployee)
    {
        if (auth('vendor')->check()) {
            return $fromVendor(auth('vendor')->user());
        }

        if (auth('vendor_employee')->check()) {
            return $fromEmployee(auth('vendor_employee')->user());
        }

        return 0;
    }

    public static function get_vendor_data()
    {
        return self::vendor_panel_actor(fn ($vendor) => $vendor, fn ($employee) => $employee->vendor);
    }

    public static function get_loggedin_user()
    {
        return self::vendor_panel_actor(fn ($vendor) => $vendor, fn ($employee) => $employee);
    }

    /**
     * The store the vendor panel is working on. StoreContext decides which one — the owner's
     * chosen store (their first until they choose), or the employee's assigned store.
     */
    /**
     * Delegates to {@see \App\Services\Vendor\PanelStoreService::storeData()}, which holds the body.
     *
     * Kept because 46 other files still call it. Do not replace it with `StoreContext::store()`:
     * the service also runs the subscription-package relation copy, and dropping that is a
     * behaviour change.
     */
    public static function get_store_data()
    {
        return app(\App\Services\Vendor\PanelStoreService::class)->storeData();
    }


    public static function storeCategoryStatus(): bool
    {
        // The body lives in StoreCategoryService, which owns the feature's rules.
        return app(StoreCategoryService::class)->featureEnabled();
    }

    public static function moduleItemLabel(?string $moduleType = null): string
    {
        return self::resolved_module_type($moduleType) === 'service' ? translate('Service') : translate('item');
    }

    private static function resolved_module_type(?string $moduleType = null): ?string
    {
        return $moduleType
            ?? config('module.current_module_type')
            ?? self::get_store_data()?->module?->module_type;
    }

    public static function moduleStoreLabel(?string $moduleType = null): string
    {
        return self::resolved_module_type($moduleType) === 'service' ? translate('messages.Provider') : translate('messages.Store');
    }

    public static function hasAnyStoreCategory(?int $storeId = null): bool
    {
        return app(StoreCategoryService::class)->hasAnyForStore($storeId);
    }

    public static function serviceProviderCategoryStatus(): bool
    {
        return app(DataSettingService::class)->serviceProviderCategoryStatus();
    }

    public static function serviceProviderHasAnyCategory(?int $storeId = null): bool
    {
        return self::serviceProviderCategoryStatus()
            && app(StoreCategoryService::class)->existsForResolvedStore($storeId);
    }

    public static function vendorCategoryStatus(): bool
    {
        return (self::get_store_data()?->module?->module_type === 'service')
            ? self::serviceProviderCategoryStatus()
            : self::storeCategoryStatus();
    }

    public static function getDisk()
    {
        return FileStorage::getDisk();
    }

    public static function upload(string $dir, string $format, $image = null, ?int $maxSizeMb = null, ?string $allowedExtensions = null)
    {
        return FileStorage::upload($dir, $image, $maxSizeMb, $allowedExtensions);
    }

    public static function update(string $dir, $old_image, string $format, $image = null, ?int $maxSizeMb = null, ?string $allowedExtensions = null)
    {
        return FileStorage::update($dir, $old_image, $image, $maxSizeMb, $allowedExtensions);
    }

    public static function check_and_delete(string $dir, $old_image)
    {
        return FileStorage::delete($dir, $old_image);
    }

    public static function addons_by_ids($ids)
    {
        return app(AddonService::class)->getMemoizedActiveByIds($ids);
    }

    public static function tags_by_ids($ids)
    {
        return app(TagService::class)->getMemoizedByIds($ids);
    }

    public static function store_addons($storeId = null)
    {
        return app(AddonService::class)->getCachedForStore($storeId);
    }

    public static function cached_list(string $model, array $conditions = [], ?string $orderBy = null, array $columns = ['*'])
    {
        // Models with a storage relation append *_full_url attributes that read it, so the
        // cached rows have to arrive with storage already loaded — every caller renders them
        // in a view, and lazy loading throws outside production. The flag is part of the key
        // so entries cached before this eager load are not handed back without the relation.
        $withStorage = in_array(HasStorageTrait::class, class_uses_recursive($model), true)
            && (in_array('*', $columns, true) || in_array('id', $columns, true));

        $context = [$model, $conditions, $orderBy, $columns, $withStorage, app()->getLocale()];

        return ApiCache::remember('reference_list', $context, function () use ($model, $conditions, $orderBy, $columns, $withStorage) {
            $query = $model::query();
            if ($withStorage) {
                $query->withStorage();
            }
            foreach ($conditions as $column => $value) {
                $query->where($column, $value);
            }
            if ($orderBy) {
                $query->orderBy($orderBy);
            }

            return $query->get($columns);
        });
    }

    public static function modules_list()
    {
        return app(ModuleService::class)->getCachedList();
    }

    public static function landing_meta_data()
    {
        return app(DataSettingService::class)->getLandingMetaData();
    }

    public static function faqs_by_user_type(string $userType, int $limit = 5)
    {
        return app(FaqService::class)->getCachedByUserType($userType, $limit);
    }

    public static function landing_policy_statuses()
    {
        return app(DataSettingService::class)->getLandingPolicyStatuses();
    }

    public static function social_media_active()
    {
        return app(SocialMediaService::class)->getActiveCached();
    }

    public static function customers_by_ids($ids)
    {
        return app(UserService::class)->getBasicByIds($ids);
    }

    public static function zones_dropdown($activeOnly = false)
    {
        return app(ZoneService::class)->getDropdown($activeOnly);
    }

    /**
     * Delegates to {@see \App\Services\Admin\AdminService::modulePermission()}.
     *
     * Kept because 495 call sites still use it, most of them in sidebar blades.
     */
    public static function module_permission_check($mod_name)
    {
        return app(\App\Services\Admin\AdminService::class)->modulePermission($mod_name);
    }

    public static function admin_workspace_modules()
    {
        return [
            'module' => ['dashboard', 'pos', 'order', 'prescription_request', 'item', 'store', 'category', 'addon', 'banner', 'coupon', 'campaign', 'notification', 'reels', 'parcel', 'promotion', 'ride', 'ride_promotion', 'fare', 'trip', 'vehicle', 'provider', 'driver', 'service_booking', 'service_management', 'download_app', 'store_bulk', 'rental_vehicle_setup', 'rental_provider_bulk', 'rental_banners', 'rental_communication'],
            'users' => ['employee_role', 'employee', 'customer_management', 'customer_wallet', 'customer_loyalty_point', 'cashback', 'deliveryman', 'ride_vehicle', 'rider', 'rider_level', 'rider_review', 'service_provider', 'user_overview'],
            'finance' => ['collect_cash', 'disbursement', 'provide_dm_earning', 'withdraw_list', 'withdraw_method', 'report', 'admin_text_module', 'vendor_vat_report'],
            'reports' => ['report', 'sales_report', 'performance_report', 'expense_report', 'disbursement_report', 'earning_report'],
            'dispatch' => ['dispatch'],
            'settings' => ['module', 'settings', 'subscription', 'pro_customer_subscription', 'customer_management', 'system_tax', 'social_media', 'landing_pages', 'business_pages', 'seo', 'gallery', 'login_setup', 'email_setups', 'notification_setup', 'service_settings', 'third_party-ms', 'clean_database', 'database_backup', 'system_config', 'ride_settings', 'service_management'],
        ];
    }

    /**
     * Which top-level workspace a request path belongs to.
     *
     * The header tab strip, the sidebar shell and the breadcrumb all have to
     * agree on this, so the rules live here rather than being restated in each
     * view. Returns one of: module, users, finance, reports, dispatch, settings.
     */
    public static function admin_workspace_for_path($path = null)
    {
        $path = $path ?? request()->path();

        $is = fn ($pattern) => \Illuminate\Support\Str::is($pattern, $path);

        // `delivery-management` is a Settings workspace path that does not start with
        // `business-settings`. Its screens moved out from under /zone/ on 2026-09-09 to get a URL
        // matching the section they were already shown in; without this line they fall through to
        // 'module' below, which puts them on the wrong sidebar, the wrong top-nav tab and a
        // "Grocery > Module overview" breadcrumb.
        if ($is('admin/business-settings*') || $is('admin/delivery-management*')
            || $is('admin/payment/configuration*')
            || $is('admin/sms/configuration*') || $is('taxvat/*') || $is('admin/pro-customer*')) {
            return 'settings';
        }

        if ($is('admin/users*')) {
            return 'users';
        }

        if ($is('admin/dispatch*')) {
            return 'dispatch';
        }

        if (! $is('admin/transactions*')) {
            return 'module';
        }

        // Tax lives with Finance even though it is filed under the report
        // routes, and a module-scoped order/trip detail reached from a
        // transaction stays in the module workspace.
        $is_tax = $is('admin/transactions/report/*tax*')
            || $is('admin/transactions/rental/report/*tax*')
            || $is('admin/transactions/service/report/*tax*')
            || $is('admin/transactions/ride-share/report/*tax*');

        if (! $is_tax && ($is('admin/transactions/report/*') || $is('admin/transactions/rental/report/*')
            || $is('admin/transactions/service/report/*') || $is('admin/transactions/ride-share/*'))) {
            return 'reports';
        }

        if ($is('admin/transactions/parcel/order/details/*') || $is('admin/transactions/rental/trip/details/*')
            || $is('admin/transactions/rental/trip/generate-invoice/*')) {
            return 'module';
        }

        return 'finance';
    }

    /**
     * Landing URL for a workspace, honouring the admin's own permissions.
     */
    public static function workspace_landing_url($workspace)
    {
        switch ($workspace) {
            case 'users':
                return self::users_workspace_landing_url();
            case 'finance':
                return self::finance_workspace_landing_url();
            case 'reports':
                return self::reports_workspace_landing_url();
            case 'dispatch':
                return route('admin.dispatch.dashboard');
            case 'settings':
                return self::settings_workspace_landing_url();
            default:
                return route('admin.dashboard').'?module_id='.Config::get('module.current_module_id');
        }
    }

    public static function admin_can_access_workspace($workspace)
    {
        $admin = auth('admin')->user();
        if (! $admin || ! $admin->role) {
            return false;
        }
        if ($admin->role_id == 1) {
            return true;
        }
        $modules = self::admin_workspace_modules()[$workspace] ?? [];
        foreach ($modules as $module) {
            if (self::module_permission_check($module)) {
                return true;
            }
        }

        return false;
    }

    public static function reports_workspace_landing_url()
    {
        $map = [
            'report' => 'admin.transactions.report.day-wise-report',
            'earning_report' => 'admin.transactions.report.admin-earning-report',
            'disbursement_report' => 'admin.transactions.report.disbursement_report',
            'expense_report' => 'admin.transactions.report.expense-report',
            'sales_report' => 'admin.transactions.report.order-report',
            'performance_report' => 'admin.transactions.report.store-summary-report',
        ];

        foreach ($map as $key => $route) {
            if (self::module_permission_check($key)) {
                return route($route);
            }
        }

        return route('admin.transactions.report.day-wise-report');
    }

    public static function finance_workspace_landing_url()
    {
        $map = [
            'withdraw_list' => 'admin.transactions.store.withdraw_list',
            'disbursement' => 'admin.transactions.store-disbursement.list',
            'collect_cash' => 'admin.transactions.account-transaction.index',
            'provide_dm_earning' => 'admin.transactions.provide-deliveryman-earnings.index',
            'withdraw_method' => 'admin.transactions.withdraw-method.list',
            'admin_text_module' => 'admin.transactions.report.getTaxReport',
            'vendor_vat_report' => 'admin.transactions.report.vendorWiseTaxes',
        ];

        foreach ($map as $key => $route) {
            if (self::module_permission_check($key)) {
                return $key === 'disbursement' ? route($route, ['status' => 'all']) : route($route);
            }
        }

        return route('admin.transactions.store.withdraw_list');
    }

    public static function ride_share_module_id(): ?int
    {
        return app(ModuleService::class)->findRideShareModuleId();
    }

    public static function users_workspace_landing_url()
    {
        $map = [
            'user_overview' => 'admin.users.dashboard',
            'customer_management' => 'admin.users.customer.list',
            'customer_wallet' => 'admin.users.customer.wallet.add-fund',
            'customer_loyalty_point' => 'admin.users.customer.loyalty-point.report',
            'cashback' => 'admin.users.cashback.add-new',
            'deliveryman' => 'admin.users.delivery-man.list',
            'employee' => 'admin.users.employee.list',
        ];

        foreach ($map as $key => $route) {
            if (self::module_permission_check($key)) {
                return route($route);
            }
        }

        return route('admin.users.dashboard');
    }

    public static function settings_workspace_landing_url()
    {
        if (self::module_permission_check('settings')) {
            return route('admin.business-settings.business-setup');
        }
        if (self::module_permission_check('subscription')) {
            return route('admin.business-settings.subscriptionackage.index');
        }
        if (self::module_permission_check('pro_customer_subscription')) {
            return route('admin.pro-customer.benefits-setup');
        }
        if (self::module_permission_check('customer_management')) {
            return route('admin.pro-customer.list');
        }

        return route('admin.business-settings.business-setup');
    }

    public static function admin_landing_url()
    {
        $admin = auth('admin')->user();
        if (! $admin) {
            return null;
        }
        if ($admin->role_id == 1 || self::module_permission_check('dashboard')) {
            return route('admin.dashboard');
        }
        $candidates = [
            ['pos', 'admin.pos.index', []],
            ['order', 'admin.order.list', ['all']],
            ['item', 'admin.item.list', []],
            ['store', 'admin.store.list', []],
            ['employee_role', 'admin.users.custom-role.list', []],
            ['employee', 'admin.users.employee.list', []],
            ['customer_management', 'admin.users.customer.list', []],
            ['cashback', 'admin.users.cashback.add-new', []],
            ['collect_cash', 'admin.transactions.account-transaction.index', []],
            ['provide_dm_earning', 'admin.transactions.provide-deliveryman-earnings.index', []],
            ['disbursement', 'admin.transactions.store-disbursement.list', []],
            ['withdraw_list', 'admin.transactions.store.withdraw_list', []],
            ['report', 'admin.transactions.report.day-wise-report', []],
            ['module', 'admin.business-settings.module.index', []],
            ['zone', 'admin.business-settings.zone.home', []],
            ['settings', 'admin.business-settings.business-setup', []],
        ];
        foreach ($candidates as $candidate) {
            [$module, $routeName, $params] = $candidate;
            if (self::module_permission_check($module) && Route::has($routeName)) {
                return route($routeName, $params);
            }
        }

        return null;
    }

    public static function employee_module_permission_check($mod_name)
    {
        if (auth('vendor')->check()) {
            return self::storeCapability($mod_name) ?? true;
        } elseif (auth('vendor_employee')->check()) {
            if (! auth('vendor_employee')->user()->role) {
                return false;
            }
            $permission = auth('vendor_employee')->user()->role->modules;
            if (isset($permission) && in_array($mod_name, (array) json_decode($permission)) == true) {
                return self::storeCapability($mod_name) ?? true;
            }
        }

        return false;
    }

    /**
     * What the store the panel is on can do at all, before anyone's role is consulted.
     *
     * `null` where the permission carries no store capability of its own, so the caller falls
     * back to its own answer -- the owner may, the employee may if the role grants it.
     *
     * The owner branch and the employee branch each kept their own copy of this ladder, which is
     * how a capability gets added to one and forgotten in the other. They share it now. The flags
     * of the store the panel is on, not the employee's first store (multi-store plan, #25);
     * StoreContext loads it once, with its module, for the whole request.
     *
     * Everything is returned as a real bool. `self_delivery_system` is cast to INTEGER on the
     * model, so this used to hand back `1`, and the panel's global search -- which compares
     * `=== true` -- silently dropped every delivery-man page from its results.
     *
     * Public so VendorNav::context() can read the same deliveryman answer for its `visible`
     * closure (plan decision #33) instead of keeping its own `$store?->self_delivery_system`
     * copy, which would stay false at the Business level no matter what this method answers.
     */
    public static function storeCapability(string $mod_name): ?bool
    {
        $store = StoreContext::store();
        $moduleType = $store?->module?->module_type;

        return match ($mod_name) {
            'reviews' => (bool) $store?->reviews_section,
            // Delivery man management moved to the Business sidebar (settled 2026-10-18): opened
            // with no store selected, so `$store` is null there by design and `(bool) null...`
            // always read as "off", 403ing the very links the Business sidebar had just offered.
            // At that level the question is "does the vendor have a self-delivery store at all".
            'deliveryman', 'deliveryman_list' => $store !== null
                ? (bool) $store->self_delivery_system
                : StoreContext::isBusiness() && self::vendorHasSelfDeliveryStore(),
            'pos' => (bool) $store?->pos_system,
            'addon' => (bool) (config('module.'.$moduleType.'.add_on') ?? false),
            // A module that sells no items has no item pages: a service provider offers
            // services, a rental provider vehicles. Gating here rather than on the module's
            // name means the sidebar, the `module:` route middleware and the global search
            // all stop offering them at once, and a module added later is covered by its
            // own capability flag instead of being forgotten.
            'item' => (bool) (config('module.'.$moduleType.'.item_catalog') ?? false),
            // `promotions` says the module uses the CORE campaign screens; the Service module
            // ships its own and guards them with `module:campaign` (QA Vendor-45). Without the
            // service arm this refused the page to everyone, the owner included, while the role
            // form happily offered the box -- VendorNav::applicable() carries the same arm.
            'campaign' => (bool) (config('module.'.$moduleType.'.promotions') ?? false) || $moduleType === 'service',
            // Customized booking requests exist only while the admin's bidding switch is on. Off,
            // the sidebar link, the pages (`module:custom_request`) and the search all go, as the
            // vendor app's endpoints do (ProviderBiddingEnabled).
            'custom_request' => $moduleType === 'service' && class_exists(\Modules\Service\Services\ServiceSettings::class)
                ? \Modules\Service\Services\ServiceSettings::enabled('service_bidding_system')
                : null,
            default => null,
        };
    }

    /**
     * Does this vendor run at least one store that could hand a courier work? Cheap existence
     * check, not the full assignable-stores query DeliveryManService builds for the picker --
     * this only has to answer yes or no.
     *
     * Public so VendorNav::vendorScope() can read the same answer for the role form instead of
     * keeping a fourth copy of the rule (the subscription package may grant self delivery where
     * the store column says no).
     */
    public static function vendorHasSelfDeliveryStore(): bool
    {
        $vendorId = StoreContext::vendor()?->id;

        if (! $vendorId) {
            return false;
        }

        return \App\Models\Store::withoutGlobalScopes()
            ->where('vendor_id', $vendorId)
            ->runsOwnDelivery()
            ->approved()
            ->exists();
    }

    /**
     * Where an employee without the Dashboard permission lands.
     *
     * The resolution itself lives in `VendorNav::landingUrl()`: it is navigation -- the same
     * permission units and route gates that registry already owns. This stays as the name the
     * login flow and the employee service call.
     */
    public static function employee_landing_url()
    {
        return \App\Navigation\VendorNav::landingUrl();
    }

    public static function vendor_route_subscription_ok($routeName, $module)
    {
        $route = Route::getRoutes()->getByName($routeName);
        $subscription_gated = false;
        if ($route) {
            foreach ($route->gatherMiddleware() as $mw) {
                if (is_string($mw) && str_starts_with($mw, 'subscription')) {
                    $subscription_gated = true;
                    break;
                }
            }
        }
        if (! $subscription_gated) {
            return true;
        }
        $store = self::get_store_data();
        if (! $store || $store->store_business_model == 'commission') {
            return true;
        }
        if ($store->store_business_model == 'subscription') {
            $store_sub = $store->store_sub;
            if ($store_sub == null) {
                return false;
            }
            $package = [
                'reviews' => $store_sub->review,
                'pos' => $store_sub->pos,
                'deliveryman' => $store_sub->self_delivery,
                'deliveryman_list' => $store_sub->self_delivery,
                'chat' => $store_sub->chat,
            ];
            if (array_key_exists($module, $package)) {
                return $package[$module] == 1;
            }

            return true;
        }

        return false;
    }

    public static function calculate_addon_price($addons, $add_on_qtys)
    {
        $add_ons_cost = 0;
        $data = [];
        if ($addons) {
            foreach ($addons as $key2 => $addon) {
                if ($add_on_qtys == null) {
                    $add_on_qty = 1;
                } else {
                    $add_on_qty = $add_on_qtys[$key2];
                }
                $data[] = ['id' => $addon->id, 'name' => $addon->name, 'price' => $addon->price, 'quantity' => $add_on_qty, 'category_id' => $addon->addon_category_id];
                $add_ons_cost += $addon['price'] * $add_on_qty;
            }

            return ['addons' => $data, 'total_add_on_price' => $add_ons_cost];
        }

        return null;
    }

    public static function get_settings($name)
    {
        return self::get_business_settings($name);
    }

    public static function setEnvironmentValue($envKey, $envValue)
    {
        $envFile = app()->environmentFilePath();
        $str = file_get_contents($envFile);
        $pattern = '/^'.preg_quote($envKey, '/').'=.*$/m';
        if (preg_match($pattern, $str)) {
            $str = preg_replace_callback($pattern, fn () => "{$envKey}={$envValue}", $str);
        } else {
            $str .= "{$envKey}={$envValue}\n";
        }
        $fp = fopen($envFile, 'w');
        fwrite($fp, $str);
        fclose($fp);

        return $envValue;
    }

    public static function setEnvironmentValueIfMissing($envKey, $envValue)
    {
        $envFile = app()->environmentFilePath();

        if (! file_exists($envFile) || ! is_writable($envFile)) {
            return null;
        }

        $contents = file_get_contents($envFile);

        if (preg_match('/^\s*'.preg_quote($envKey, '/').'\s*=/m', $contents) === 1) {
            return null;
        }

        file_put_contents($envFile, rtrim($contents, "\r\n")."\n".$envKey.'='.$envValue."\n", LOCK_EX);

        return $envValue;
    }

    public static function system_permission_check(): array
    {
        $permission['curl_enabled'] = function_exists('curl_version');
        $permission['curl'] = function_exists('curl_version');
        $permission['bcmath'] = extension_loaded('bcmath');
        $permission['ctype'] = extension_loaded('ctype');
        $permission['json'] = extension_loaded('json');
        $permission['mbstring'] = extension_loaded('mbstring');
        $permission['openssl'] = extension_loaded('openssl');
        $permission['pdo'] = defined('PDO::ATTR_DRIVER_NAME');
        $permission['tokenizer'] = extension_loaded('tokenizer');
        $permission['xml'] = extension_loaded('xml');
        $permission['zip'] = extension_loaded('zip');
        $permission['fileinfo'] = extension_loaded('fileinfo');
        $permission['gd'] = extension_loaded('gd');
        $permission['sodium'] = extension_loaded('sodium');
        $permission['pdo_mysql'] = extension_loaded('pdo_mysql');
        $permission['db_file_write_perm'] = is_writable(base_path('.env'));
        $permission['config_file_write_perm'] = is_writable(base_path('config/system-addons.php'));
        $permission['routes_file_write_perm'] = is_writable(base_path('app/Providers/RouteServiceProvider.php'));
        // Not a permission, but the same class of blocker. Install and update both leave
        // wizard mode by copying this file over RouteServiceProvider.php; without it the
        // copy has no source and every URL keeps redirecting to the wizard. It is the one
        // non-.php file under app/, so FTP filters and rsync --include=*.php rules drop it.
        // Checked here so the wizard's submit button disables instead of dead-ending.
        $permission['routes_backup_file_exists'] = is_readable(base_path('app/Providers/RouteServiceProvider.txt'));

        return $permission;
    }

    /**
     * Is this file one of the wizard stubs from installation/activate_*_routes.txt?
     *
     * The stubs group routes/install.php or routes/update.php and nothing else; the real
     * provider groups routes/web.php and never mentions either. Used to keep a stub from
     * being snapshotted into - or restored from - RouteServiceProvider.txt, which leaves
     * the wizard restoring itself over itself and the site stuck in wizard mode.
     */
    public static function is_wizard_route_provider(string $path): bool
    {
        if (!is_readable($path)) {
            return false;
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return false;
        }

        return (str_contains($contents, 'routes/install.php') || str_contains($contents, 'routes/update.php'))
            && !str_contains($contents, 'routes/web.php');
    }

    public static function system_file_checks(): array
    {
        return [
            'db_file_write_perm' => ['label' => '.env File Permission', 'path' => base_path('.env'), 'requirement' => 'Write permission is required for:'],
            'config_file_write_perm' => ['label' => 'config/system-addons.php File Permission', 'path' => base_path('config/system-addons.php'), 'requirement' => 'Write permission is required for:'],
            'routes_file_write_perm' => ['label' => 'RouteServiceProvider.php File Permission', 'path' => base_path('app/Providers/RouteServiceProvider.php'), 'requirement' => 'Write permission is required for:'],
            'routes_backup_file_exists' => ['label' => 'RouteServiceProvider.txt File', 'path' => base_path('app/Providers/RouteServiceProvider.txt'), 'requirement' => 'This file restores normal routing when the wizard finishes. Re-upload it from the package to:'],
        ];
    }

    public static function insert_business_settings_key($key, $value = null)
    {
        return app(BusinessSettingService::class)->insertKeyIfMissing($key, $value);
    }

    public static function insert_data_settings_key($key, $type, $value = null)
    {
        return app(DataSettingService::class)->insertKeyIfMissing($key, $type, $value);
    }

    public static function get_language_name($key)
    {
        return array_key_exists($key, LANGUAGE_NAMES) ? LANGUAGE_NAMES[$key] : $key;
    }

    private static array $dataSettingsMemo = [];

    public static function get_data_settings($type, $key)
    {
        $memoKey = $type . ':' . $key;

        if (! array_key_exists($memoKey, self::$dataSettingsMemo)) {
            self::$dataSettingsMemo[$memoKey] = app(DataSettingService::class)->findByTypeAndKey($type, $key);
        }

        return self::$dataSettingsMemo[$memoKey];
    }

    public static function system_default_language()
    {
        return self::system_language_field('code');
    }

    /**
     * The extra-language codes (default excluded) that are both configured for content
     * translation and still active. `business_settings.language` is append-only — disabling a
     * language via LanguageController::update_status() only flips its `status` inside the
     * separate `system_language` key and never removes the code here — so a screen that builds
     * its translation tabs from `language` alone keeps offering a tab for a language an admin has
     * already turned off (TC_57).
     *
     * @return array<int, string>
     */
    public static function active_extra_languages(): array
    {
        $activeCodes = collect(self::get_business_settings('system_language') ?? [])
            ->where('status', 1)
            ->pluck('code')
            ->all();

        return array_values(array_intersect(self::get_business_settings('language') ?? [], $activeCodes));
    }

    private static function system_language_field(string $field)
    {
        $languages = self::get_business_settings('system_language');
        $lang = 'en';

        foreach ($languages as $language) {
            if ($language['default']) {
                $lang = $language[$field];
            }
        }

        return $lang;
    }

    public static function system_default_direction()
    {
        return self::system_language_field('direction');
    }

    public static function generate_referer_code($type = null)
    {
        return self::unique_random_code(10, fn ($code) => self::referer_code_exists($code, $type));
    }

    private static function unique_random_code(int $length, callable $exists): string
    {
        do {
            $code = strtoupper(Str::random($length));
        } while ($exists($code));

        return $code;
    }

    public static function referer_code_exists($ref_code, $type = null)
    {
        return $type == 'deliveryman'
            ? app(DeliveryManService::class)->refCodeExists($ref_code)
            : app(UserService::class)->refCodeExists($ref_code);
    }

    public static function generate_reset_password_code()
    {
        return self::unique_random_code(15, fn ($code) => self::reset_password_code_exists($code));
    }

    public static function reset_password_code_exists($code)
    {
        return app(PasswordResetService::class)->tokenExists($code);
    }

    /**
     * Delegates to {@see \App\Services\System\CurrencyService::formatShort()}.
     *
     * Kept because 49 other files still call it.
     */
    public static function number_format_short($n)
    {
        return app(\App\Services\System\CurrencyService::class)->formatShort($n);
    }

    /** Delegates to {@see \App\Support\HexColor::toRgb()}. **No caller is left.** Kept, not deleted: removing it is a decision for the owner. */
    public static function hex_to_rbg($color)
    {
        return \App\Support\HexColor::toRgb($color);
    }

    public static function expenseCreate($amount, $type, $datetime, $created_by, $order_id = null, $store_id = null, $description = '', $delivery_man_id = null, $user_id = null, $ride_id = null)
    {
        return app(ExpenseService::class)->create([
            'amount' => $amount,
            'type' => $type,
            'created_by' => $created_by,
            'order_id' => $order_id,
            'store_id' => $store_id,
            'description' => $description,
            'delivery_man_id' => $delivery_man_id,
            'user_id' => $user_id,
            'ride_id' => $ride_id,
        ]);
    }

    /** Delegates to {@see \App\Services\Item\VariationService::selectedVariations()}. Kept because 4 calls in 3 other files still use it. */
    public static function get_varient(array $product_variations, $variations)
    {
        return app(\App\Services\Item\VariationService::class)->selectedVariations($product_variations, $variations);
    }

    public static function get_edit_varient(array $product_variations, $variations)
    {
        $result = [];
        $variation_price = 0;

        foreach ($variations as $k => $variation) {
            foreach ($product_variations as $product_variation) {
                if (
                    isset($variation['values']) &&
                    isset($product_variation['values']) &&
                    $product_variation['name'] == $variation['name']
                ) {
                    $result[$k] = $product_variation;
                    $result[$k]['values'] = [];

                    foreach ($product_variation['values'] as $option) {
                        foreach ($variation['values'] as $selected) {
                            if (isset($selected['label']) && $option['label'] === $selected['label']) {
                                $result[$k]['values'][] = $option;
                                $variation_price += $option['optionPrice'];
                                break;
                            }
                        }
                    }
                }
            }
        }

        $result = array_values(array_filter($result, fn ($group) => ! empty($group['values'])));

        return ['price' => $variation_price, 'variations' => $result];
    }

    /** Delegates to {@see \App\Services\Item\VariationService::foodVariationPrice()}. Kept because 2 other files still call it. */
    public static function food_variation_price($product, $variations)
    {
        return app(\App\Services\Item\VariationService::class)->foodVariationPrice($product, $variations);
    }

    public static function gen_mpdf($view, $file_prefix, $file_postfix)
    {
        app(PdfService::class)->download($view, $file_prefix, $file_postfix);
    }

    public static function auto_translator($q, $sl, $tl)
    {
        $q = (string) $q;

        if (trim($q) === '' || $sl === $tl) {
            return $q;
        }

        $tokens = [];
        $base = 0;
        $masked = $q;

        if (preg_match_all('/:[a-zA-Z_][a-zA-Z0-9_]*/', $q, $matches)) {
            $tokens = array_values(array_unique($matches[0]));

            if (preg_match_all('/#(\d+)#/', $q, $existing)) {
                $base = max(array_map('intval', $existing[1])) + 1;
            }

            $mask = [];
            foreach ($tokens as $i => $token) {
                $mask[$token] = '#' . ($base + $i) . '#';
            }

            uksort($mask, fn ($a, $b) => strlen($b) <=> strlen($a));

            $masked = strtr($q, $mask);
        }

        $translated = self::translateRemotely($masked, $sl, $tl);

        if ($translated === null) {
            return $q;
        }

        if (! $tokens) {
            return $translated;
        }

        $restored = preg_replace_callback('/#\s*(\d+)\s*#/', function ($match) use ($tokens, $base) {
            return $tokens[(int) $match[1] - $base] ?? $match[0];
        }, $translated);

        foreach ($tokens as $token) {
            if (! str_contains($restored, $token)) {
                return $q;
            }
        }

        return $restored;
    }

    /**
     * The client ids the endpoint accepts, tried in order.
     *
     * `gtx` is the one this has always used and stays first. Google throttles these per client id
     * per source IP, and it started answering `gtx` with a 429 "Sorry..." page for server traffic
     * — which `auto_translator()` could only report as "unchanged", so the bulk translator saw
     * twenty rows come back in English and gave up with "Translation service did not respond".
     * The other two answer normally and return byte-identical JSON, so falling through to them
     * turns a hard stop back into a translation.
     *
     * Not a retry of the same request: each entry is a different id, so a throttled one is
     * skipped rather than hammered.
     */
    private const TRANSLATE_CLIENTS = ['gtx', 'dict-chrome-ex', 'at'];

    /** Why the last remote call failed, for a caller that wants to say something specific. */
    private static ?string $translateFailure = null;

    /** 'rate_limited' | 'unreachable' | null when the last call succeeded. */
    public static function lastTranslationFailure(): ?string
    {
        return self::$translateFailure;
    }

    /**
     * One phrase through the endpoint, or NULL when no client id could answer.
     *
     * The working client is remembered for the rest of the request: the bulk translator makes
     * twenty calls, and without this every one of them would pay a round trip to a throttled
     * `gtx` before falling through.
     */
    private static function translateRemotely(string $masked, string $sl, string $tl): ?string
    {
        static $preferred = null;

        $options = self::curl_supports_http2() ? ['version' => 2.0] : [];
        $clients = $preferred
            ? array_merge([$preferred], array_diff(self::TRANSLATE_CLIENTS, [$preferred]))
            : self::TRANSLATE_CLIENTS;

        $failure = 'unreachable';

        foreach ($clients as $client) {
            try {
                $response = Http::timeout(10)->withOptions($options)->get('https://translate.googleapis.com/translate_a/single', [
                    'client' => $client,
                    'ie' => 'UTF-8',
                    'oe' => 'UTF-8',
                    'dt' => 't',
                    'sl' => $sl,
                    'tl' => $tl,
                    'q' => $masked,
                ]);
            } catch (\Throwable $exception) {
                continue;
            }

            if (! $response->successful()) {
                // 429 is the throttle, and it is worth telling apart from an outage: the advice
                // is "wait", not "try again now".
                if ($response->status() === 429) {
                    $failure = 'rate_limited';
                }

                continue;
            }

            $data = $response->json();

            if (! isset($data[0]) || ! is_array($data[0])) {
                continue;
            }

            $translated = '';
            foreach ($data[0] as $segment) {
                if (is_array($segment) && isset($segment[0]) && is_string($segment[0])) {
                    $translated .= $segment[0];
                }
            }

            if (trim($translated) === '') {
                continue;
            }

            $preferred = $client;
            self::$translateFailure = null;

            return $translated;
        }

        self::$translateFailure = $failure;

        return null;
    }

    /*
     * Checked rather than retried: a fallback retry would double the wait on
     * every call, and the bulk translator makes 20 of them per request.
     */
    private static function curl_supports_http2(): bool
    {
        static $supported = null;

        if ($supported === null) {
            $supported = function_exists('curl_version')
                && defined('CURL_VERSION_HTTP2')
                && (bool) ((curl_version()['features'] ?? 0) & CURL_VERSION_HTTP2);
        }

        return $supported;
    }

    public static function language_load()
    {
        return app(BusinessSettingService::class)->findSystemLanguage('language_settings');
    }

    public static function vendor_language_load()
    {
        return app(BusinessSettingService::class)->findSystemLanguage('vendor_language_settings');
    }

    public static function landing_language_load()
    {
        return app(BusinessSettingService::class)->findSystemLanguage('landing_language_settings');
    }

    /** Delegates to {@see \App\Support\ExportRows::generate()}. Kept because 5 other files still call it. */
    public static function Export_generator($datas)
    {
        return \App\Support\ExportRows::generate($datas);
    }

    public static function formatDeliverymanText(?string $value, $deliveryMan = null, bool $includeRiderOption = false): ?string
    {
        return NotificationText::forDeliveryman($value, $deliveryMan, $includeRiderOption);
    }

    public static function get_login_url($type)
    {
        return app(DataSettingService::class)->findLoginUrlKey($type);
    }

    public static function get_zones_name($zones)
    {
        return app(ZoneService::class)->getNamesByIds($zones);
    }

    public static function get_stores_name($stores)
    {
        return app(StoreService::class)->getNamesByIds($stores);
    }

    /**
     * Delegates to {@see \App\Services\Item\CategoryService::nameFromJson()}.
     *
     * Kept because 11 other files still call it.
     */
    public static function get_category_name($id)
    {
        return app(\App\Services\Item\CategoryService::class)->nameFromJson($id);
    }

    public static function get_sub_category_name($id)
    {
        $id = json_decode($id, true);

        return self::category_name_by_id(data_get($id, '1.id', 'NA'));
    }

    private static function category_name_by_id($id)
    {
        return app(CategoryService::class)->findMemoizedNameById($id);
    }

    public static function get_attributes($choice_options)
    {
        try {
            $data = [];
            foreach ((array) json_decode($choice_options) as $key => $choice) {
                $data[$choice->title] = $choice->options;
            }

            return self::sanitized_json_text($data, true);
        } catch (\Exception $ex) {
            info(["line___{$ex->getLine()}", $ex->getMessage()]);

            return 0;
        }
    }

    /**
     * Delegates to {@see \App\Services\System\ModuleService::nameById()}.
     */
    public static function get_module_name($id)
    {
        return app(\App\Services\System\ModuleService::class)->nameById($id);
    }

    public static function get_food_variations($variations)
    {
        try {
            $data = [];
            $data2 = [];
            foreach ((array) json_decode($variations, true) as $key => $choice) {
                foreach ($choice['values'] as $k => $v) {
                    $data2[$k] = $v['label'];
                }
                $data[$choice['name']] = $data2;
            }

            return self::sanitized_json_text($data);
        } catch (\Exception $ex) {
            info(["line___{$ex->getLine()}", $ex->getMessage()]);

            return 0;
        }

    }

    public static function get_customer_name($id)
    {
        return app(UserService::class)->findFullName($id);
    }

    public static function get_addon_data($id)
    {
        try {
            $data = [];
            $addon = app(AddonService::class)->getMemoizedNameAndPriceByIds(json_decode($id, true));
            foreach ($addon as $key => $value) {
                $data[$key] = $value['name'].' - '.Helpers::format_currency($value['price']);
            }

            return self::sanitized_json_text($data, false, JSON_UNESCAPED_UNICODE);
        } catch (\Exception $ex) {
            info(["line___{$ex->getLine()}", $ex->getMessage()]);

            return 0;
        }
    }

    public static function add_or_update_translations($request, $key_data, $name_field, $model_name, $data_id, $data_value, $model_class = false)
    {
        return app(TranslationService::class)->addOrUpdate($request, $key_data, $name_field, $model_name, $data_id, $data_value, $model_class);
    }

    /**
     * Row count and id / created_at bounds for a bulk export or import screen, so
     * the form can show the ranges its filters accept. One aggregate query, and
     * the caller passes the already scoped query.
     */
    /**
     * Delegates to {@see \App\Services\System\BulkSummaryService::forQuery()}.
     *
     * Kept because 12 other call sites still use it, six of them inside services.
     */
    public static function bulkDataSummary($query): array
    {
        return app(\App\Services\System\BulkSummaryService::class)->forQuery($query);
    }

    public static function time_date_format($data)
    {
        return app(DateTimeFormatService::class)->dateTime($data);
    }

    public static function date_format($data)
    {
        return app(DateTimeFormatService::class)->date($data);
    }

    public static function time_format($data)
    {
        return app(DateTimeFormatService::class)->time($data);
    }

    /**
     * How long a BOGO offer runs, in the largest unit that still reads as a duration.
     *
     * Days are counted inclusively -- an offer that starts and ends on the same date runs for one
     * day, not zero -- and anything shorter than a day is given in hours, because a same-day offer
     * shown as "1 Days" told the admin nothing about a two-hour window.
     */
    public static function bogo_offer_duration($offer): string
    {
        if (! $offer?->start_date || ! $offer?->end_date) {
            return 'N/A';
        }

        $hours = (int) round($offer->start_date->diffInHours($offer->end_date));

        if ($hours < 24) {
            return max(1, $hours).' '.translate('messages.Hours');
        }

        return ($offer->start_date->copy()->startOfDay()->diffInDays($offer->end_date->copy()->startOfDay()) + 1)
            .' '.translate('messages.Days');
    }

    /**
     * Delegates to {@see FileStorage::fullUrl()}, which holds the body.
     *
     * Kept because 111 files outside this refactor still call it.
     */
    public static function get_full_url($path, $data, $type, $placeholder = null)
    {
        return FileStorage::fullUrl($path, $data, $type, $placeholder);
    }

    public static function getCusromerFirstOrderDiscount($order_count, $user_creation_date, $refby, $price = null)
    {

        $data = [
            'is_valid' => false,
            'discount_amount' => 0,
            'discount_amount_type' => '',
            'validity' => '',
            'calculated_amount' => 0,
        ];
        if ($order_count > 0 || ! $refby) {
            return $data ?? [];
        }
        $settings = self::get_business_settings_many(['new_customer_discount_status', 'new_customer_discount_amount', 'new_customer_discount_amount_type', 'new_customer_discount_amount_validity', 'new_customer_discount_validity_type']);

        $validity_value = data_get($settings, 'new_customer_discount_amount_validity');
        $validity_unit = data_get($settings, 'new_customer_discount_validity_type');

        if ($validity_unit == 'day') {
            $validity_end_date = (new DateTime($user_creation_date))->modify("+$validity_value day");

        } elseif ($validity_unit == 'month') {
            $validity_end_date = (new DateTime($user_creation_date))->modify("+$validity_value month");

        } elseif ($validity_unit == 'year') {
            $validity_end_date = (new DateTime($user_creation_date))->modify("+$validity_value year");
        } else {
            $validity_end_date = (new DateTime($user_creation_date))->modify('-1 day');
        }

        $is_valid = false;
        $current_date = new DateTime;
        if ($validity_end_date >= $current_date) {
            $is_valid = true;
        }

        if ($order_count == 0 && $is_valid && data_get($settings, 'new_customer_discount_status') == 1 && data_get($settings, 'new_customer_discount_amount') > 0) {
            $calculated_amount = 0;
            if (data_get($settings, 'new_customer_discount_amount_type') == 'percentage' && isset($price)) {
                $calculated_amount = ($price / 100) * data_get($settings, 'new_customer_discount_amount');
            } else {
                $calculated_amount = data_get($settings, 'new_customer_discount_amount');
            }

            $data = [
                'is_valid' => $is_valid,
                'discount_amount' => data_get($settings, 'new_customer_discount_amount'),
                'discount_amount_type' => data_get($settings, 'new_customer_discount_amount_type'),
                'validity' => data_get($settings, 'new_customer_discount_amount_validity').' '.translate(Str::plural((data_get($settings, 'new_customer_discount_validity_type') ?? 'day'), data_get($settings, 'new_customer_discount_amount_validity'))),
                'calculated_amount' => round($calculated_amount, config('round_up_to_digit')),
            ];
        }

        return $data ?? [];
    }

    public static function subscriptionPackageType($store)
    {
        return app(SubscriptionPackageService::class)->typeFor($store);
    }

    public static function subscriptionConditionsCheck($store_id, $package_id)
    {
        return app(StoreSubscriptionService::class)->conditionsCheck($store_id, $package_id);
    }

    public static function subscription_plan_chosen($store_id, $package_id, $payment_method, $discount = 0, $pending_bill = 0, $reference = null, $type = null)
    {
        return app(StoreSubscriptionService::class)->applyPlan($store_id, $package_id, $payment_method, $discount, $pending_bill, $reference, $type);
    }

    public static function subscriptionPayment($store_id, $package_id, $payment_gateway, $url, $pending_bill = 0, $type = 'payment', $payment_platform = 'web')
    {
        return app(StoreSubscriptionService::class)->generatePaymentLink($store_id, $package_id, $payment_gateway, $url, $pending_bill, $type, $payment_platform);
    }

    public static function subscription_check()
    {
        return self::business_model_flag('subscription_business_model');
    }

    private static function business_model_flag(string $key)
    {
        // The body lives in BusinessSettingService, which owns the settings cache this seeds into.
        return app(BusinessSettingService::class)->businessModelFlag($key);
    }

    public static function commission_check()
    {
        return self::business_model_flag('commission_business_model');
    }

    public static function calculateSubscriptionRefundAmount($store, $return_data = null)
    {
        return app(StoreSubscriptionService::class)->calculateRefundAmount($store, $return_data);
    }

    /** Delegates to {@see \App\Services\Store\StoreOrderQuotaService::increment()}. */
    public static function increment_order_count($store)
    {
        return app(\App\Services\Store\StoreOrderQuotaService::class)->increment($store);
    }

    /** Delegates to {@see \App\Services\System\AdminNotificationSetupService::installDefaults()}. Kept because the updater (`UpdateController`) still calls it. */
    public static function notificationDataSetup()
    {
        return app(\App\Services\System\AdminNotificationSetupService::class)->installDefaults();
    }

    public static function updateAdminNotificationSetupDataSetup()
    {
        self::updateAdminNotificationSetupData();

        return true;
    }

    /** Delegates to {@see \App\Services\System\AdminNotificationSetupService::addNewDefaults()}. Kept because the updater (`UpdateController`) still calls it. */
    public static function addNewAdminNotificationSetupDataSetup()
    {
        return app(\App\Services\System\AdminNotificationSetupService::class)->addNewDefaults();
    }

    public static function getActivePaymentGateways()
    {
        return app(SettingService::class)->getActiveGateways();
    }

    /**
     * Delegates to {@see \App\Services\Payment\SettingService::checkCurrency()}.
     */
    public static function checkCurrency($data, $type = null)
    {
        return app(\App\Services\Payment\SettingService::class)->checkCurrency($data, $type);
    }

    public static function updateStorageTable($dataType, $dataId, $image)
    {
        FileStorage::updateStorageTable($dataType, $dataId, $image);
    }

    public static function getNextOpeningTime($schedule)
    {
        $currentTime = now()->format('H:i');
        if ($schedule) {
            foreach ($schedule as $entry) {
                if ($entry['day'] == now()->format('w')) {
                    if ($currentTime >= $entry['opening_time'] && $currentTime <= $entry['closing_time']) {
                        return $entry['opening_time'];
                    } elseif ($currentTime < $entry['opening_time']) {
                        return $entry['opening_time'];
                    }
                }
            }
        }

        return 'closed';
    }

    public static function businessUpdateOrInsert($key, $value)
    {
        app(BusinessSettingService::class)->saveValue($key['key'], $value['value']);
    }

    public static function businessInsert($data)
    {
        app(BusinessSettingService::class)->saveValue($data['key'], $data['value']);
    }

    public static function dataUpdateOrInsert($key, $value)
    {
        app(DataSettingService::class)->saveValue($key['key'], $key['type'], $value['value']);
    }

    public static function getSettingsDataFromConfig($settings, $relations = [])
    {
        return app(BusinessSettingService::class)->findModelByKey($settings, $relations);
    }

    public static function createTransactionForTrip($trip, $received_by = false, $status = null)
    {
        if (is_dir('Modules/Rental') && file_exists('Modules/Rental/Services/TripTransactionService.php')) {
            try {
                $serviceClass = 'Modules\Rental\Services\TripTransactionService';
                if (class_exists($serviceClass)) {
                    return (new $serviceClass)->createTransaction($trip, $received_by, $status);
                }
            } catch (\Exception $e) {
                info(['error_creating_trip_transaction', $e->getMessage()]);
            }
        }

        return null;
    }

    public static function deleteCacheData($prefix)
    {
        ApiCache::bustPrefix((string) $prefix);
    }

    public static function minDiscountCheck($productPrice, $discount)
    {
        $discountApplied = min($productPrice, $discount);
        $finalPrice = max(0, $productPrice - $discountApplied);

        return ['final_price' => $finalPrice, 'discount_applied' => $discountApplied];
    }

    public static function checkAdminDiscount($price, $discount, $max_discount, $min_purchase, $item_wise_price = null)
    {
        // Nothing to discount, so nothing is discounted. Without this the method falls straight
        // through to the return, where $discount still holds the *percentage* it arrived as --
        // so a caller asking what 20% of nothing comes to was told 20, and booked it as twenty
        // currency off. Reachable as soon as an order has no discountable amount in it at all,
        // which is any order that is nothing but a BOGO bundle.
        if ($price <= 0 || $discount <= 0) {
            return 0;
        }

        $discount = ($price * $discount) / 100;
        // null means no cap -- what a happy hour carries, since it has no ceiling. A 0 still
        // clamps to 0, so vendor discounts configured that way keep behaving exactly as before;
        // only an explicitly uncapped rate skips the clamp.
        $discount = ($max_discount !== null && $discount > $max_discount) ? $max_discount : $discount;
        $discount = $price >= $min_purchase ? $discount : 0;

        // null means the caller wants the order-wide figure, so leave it whole. An explicit 0 is
        // a real line that costs nothing -- a BOGO free item -- and its share of the discount is
        // 0, not the entire order's. Testing for > 0 handed such a line the whole amount.
        if ($discount > 0 && $item_wise_price !== null) {
            $discount = ($item_wise_price / $price) * $discount;
        }

        return $discount ?? 0;
    }

    public static function posCartSubtotal(): float
    {
        $subtotal = 0.0;
        foreach ((array) session()->get('cart', []) as $cartItem) {
            if (! is_array($cartItem)) {
                continue;
            }
            $unit = (float) ($cartItem['price'] ?? 0);
            $quantity = (int) ($cartItem['quantity'] ?? 0);
            $addon = (float) ($cartItem['addon_price'] ?? 0);
            $discount = (float) ($cartItem['discount'] ?? 0);
            $subtotal += ($unit * $quantity) + $addon - ($discount * $quantity);
        }

        return (float) max($subtotal, 0);
    }

    /**
     * Delegates to {@see \App\Services\Order\OrderFinalTaxService::calculate()}, which holds the body. Kept because 7 calls in 3
     * other files still use it (the order traits and `OrderService`). Rental's `TripLogicTrait` has its own copy.
     */
    public static function getFinalCalculatedTax($details_data, $additionalCharges, $totalDiscount, $price, $storeId, $storeData = true)
    {
        return app(\App\Services\Order\OrderFinalTaxService::class)->calculate($details_data, $additionalCharges, $totalDiscount, $price, $storeId, $storeData);
    }

    public static function getTaxSystemType($getTaxVatList = true, $tax_payer = 'vendor')
    {
        return app(SystemTaxSetupService::class)->getTaxSystemType($getTaxVatList, $tax_payer);
    }

    /**
     * Delegates to {@see \App\Services\Order\DeliveryVerificationOtpService::send()}. Read that class's
     * docblock before testing anything that reaches it: it can send a real SMS.
     */
    public static function sendOrderDeliveryVerificationOtp($order)
    {
        return app(\App\Services\Order\DeliveryVerificationOtpService::class)->send($order);
    }

    private static function brandAssetSetting(string $key)
    {
        return app(BusinessSettingService::class)->findBrandAsset($key);
    }

    public static function logoFullUrl()
    {
        return self::brandAssetUrl('logo');
    }

    private static function brandAssetUrl(string $key)
    {
        $asset = self::brandAssetSetting($key);

        return self::get_full_url('business', $asset?->value ?? '', $asset?->storage[0]?->value ?? 'public', 'favicon');
    }

    public static function iconFullUrl()
    {
        return self::brandAssetUrl('icon');
    }

    public static function highlightWords($text, $colorClass = 'text-base-clr')
    {
        $escapedText = e($text);

        return preg_replace(
            '/\$(.*?)\$/',
            '<span class="'.htmlspecialchars($colorClass, ENT_QUOTES, 'UTF-8').'">$1</span>',
            $escapedText
        );
    }

    public static function promotionalImage()
    {
        return app(ReactPromotionalBannerService::class)->migrateFromLegacyDataSetting();
    }

    public static function getCoordinatesZone($lat, $lng)
    {
        return app(ZoneService::class)->findActiveContaining($lat, $lng);
    }

    public static function deliverymanLoyaltyPointHistory($deliveryManId, $amount, $transactionType, $pointConversionType = 'credit', $reference = null)
    {
        return app(DeliverymanLoyaltyPointHistoryService::class)->recordDeliverymanLoyaltyPoint(
            $deliveryManId, $amount, $transactionType, $pointConversionType, $reference
        );
    }

    public static function generate_transaction_id($model, $column = 'transaction_id')
    {
        $id_val = $model->id ?? rand(1000, 9999);
        $randomLength = 10 - strlen($id_val);
        $random = Str::upper(Str::random($randomLength));
        $id = $id_val.$random;

        if ($model->where($column, $id)->exists()) {
            return self::generate_transaction_id($model, $column);
        }

        return $id;
    }

    public static function validateFile($image, ?int $maxSizeMb = null, ?string $allowedExtensionsString = null)
    {
        return FileStorage::validateFile($image, $maxSizeMb, $allowedExtensionsString);
    }

    public static function extensionFromMimeType(string $mimeType)
    {
        return FileStorage::extensionFromMimeType($mimeType);
    }

    public static function reel_matches_product(?int $reelId, ?string $productType, ?int $productId): bool
    {
        if (! $reelId || ! $productType || ! $productId || ! Schema::hasTable('reels') || ! Schema::hasColumn('reels', 'productable_id')) {
            return false;
        }

        return DB::table('reels')
            ->where('id', $reelId)
            ->where('productable_type', $productType)
            ->where('productable_id', $productId)
            ->exists();
    }

    public static function resolve_reel_id_for_product(?int $reelId, ?string $productType, ?int $productId): ?int
    {
        return self::reel_matches_product($reelId, $productType, $productId) ? $reelId : null;
    }

    public static function resolve_reel_id(?int $reelId, ?int $itemId): ?int
    {
        return self::resolve_reel_id_for_product($reelId, Item::class, $itemId);
    }

    public static function resolve_reel_vehicle_id(?int $reelId, ?int $vehicleId): ?int
    {
        return self::resolve_reel_id_for_product($reelId, 'Modules\\Rental\\Entities\\Vehicle', $vehicleId);
    }

    public static function resolve_reel_id_for_service(?int $reelId, ?int $serviceId): ?int
    {
        return self::resolve_reel_id_for_product($reelId, 'Modules\\Service\\Entities\\Service', $serviceId);
    }

    /** Delegates to {@see \App\Services\System\PageSeoDataService::pageList()}. Kept because `ConfigService` still calls it. */
    public static function seoPageList()
    {
        return app(\App\Services\System\PageSeoDataService::class)->pageList();
    }

    /** Delegates to {@see \App\Support\SeoMeta::format()}. Kept because 11 calls in 10 other files still use it. */
    public static function formatMetaData(array $input, $oldMeta = [])
    {
        return \App\Support\SeoMeta::format($input, $oldMeta);
    }

    /** Delegates to {@see \App\Services\System\CurrencyService::minimumStep()}. Kept because 88 calls in 45 other files still use it (price fields in views and form requests across the app and three modules). */
    public static function getDecimalPlaces()
    {
        return app(CurrencyService::class)->minimumStep();
    }

    public static function getLanguages()
    {
        return LANGUAGES;
    }

    public static function getCountries()
    {
        return COUNTIRES;
    }

    public static function addPreviousParcelReturnFees()
    {
        app(ParcelReturnFeeService::class)->backfillFromPaidCancellations();
    }

    /** Delegates to {@see \App\Support\Storage\FileStorage::maxUploadSizeMb()}. **No caller is left.** Kept, not deleted: removing it is a decision for the owner. */
    public static function maxUploadSizeMb(int $configuredLimit = MAX_FILE_SIZE): int
    {
        return FileStorage::maxUploadSizeMb($configuredLimit);
    }

    /** Delegates to {@see \App\Services\Item\ProductVideoService::maxUploadSizeMb()}. Kept because 12 calls in 6 other files still use it. */
    public static function productVideoMaxUploadSizeMb(): int
    {
        return app(\App\Services\Item\ProductVideoService::class)->maxUploadSizeMb();
    }

    public static function host_base_domain(string $host): string
    {
        $host = strtolower(trim($host));

        if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        $labels = explode('.', $host);
        if (count($labels) <= 2) {
            return $host;
        }

        $secondLevelLabels = ['co', 'com', 'net', 'org', 'gov', 'edu', 'ac', 'go', 'or', 'ne', 'me', 'gen'];
        $take = in_array($labels[count($labels) - 2], $secondLevelLabels, true) ? 3 : 2;

        return implode('.', array_slice($labels, -$take));
    }

    public static function getStorageDiskByKey($model, string $key, string $default = 'public')
    {
        return FileStorage::getStorageDiskByKey($model, $key, $default);
    }

    public static function copyStorageFile(string $dir, ?string $fileName, string $sourceDisk = 'public')
    {
        return FileStorage::copyStorageFile($dir, $fileName, $sourceDisk);
    }

    /** Delegates to {@see \App\Services\Item\ProductVideoService::duplicateData()}. Kept because 2 other files still call it. */
    public static function duplicateProductVideoData($product): array
    {
        return app(\App\Services\Item\ProductVideoService::class)->duplicateData($product);
    }

    /** Delegates to {@see \App\Support\Storage\FileStorage::sizeToMb()}. **No caller is left.** Kept, not deleted: removing it is a decision for the owner. */
    public static function sizeToMb($value): int
    {
        return FileStorage::sizeToMb($value);
    }

    public static function getStoreLabelByModuleType(?string $moduleType = null, bool $lowercase = false): string
    {
        // The body lives in StoreService, which owns the store's presentation rules.
        return app(StoreService::class)->labelByModuleType($moduleType, $lowercase);
    }

    public static function visitor_log($model, $user_id, $visitor_log_id, $order_count = false)
    {
        app(VisitorLogService::class)->record($model, $user_id, $visitor_log_id, (bool) $order_count);
    }

    public static function check_website_builder_status()
    {
        if (! addon_published_status('Builder')) {
            return false;
        }
        
        $store = self::get_store_data();
        // Only module types that can run a website (grocery, food, pharmacy, ecommerce), per the
        // `website_builder` capability in config/module.php.
        if ($store && ! config('module.'.$store->module_type.'.website_builder')) {
            return false;
        }

        $admin_website_builder_status = self::get_business_settings('admin_website_builder_status');
        // At the Business level there is no store; the switch is the vendor's (multi-store plan,
        // decision #24) and the site is picked per store from the switcher.
        if (! $store && StoreContext::vendor()) {
            $vendor_website_builder_status = \App\Models\VendorConfig::where('vendor_id', StoreContext::vendor()->id)->value('website_builder_status');

            return $vendor_website_builder_status == 1 && $admin_website_builder_status == 1;
        }
        $store?->loadMissing('storeConfig');
        $vendor_website_builder_status = $store?->storeConfig?->website_builder_status;

        return $vendor_website_builder_status == 1 && $admin_website_builder_status == 1;
    }

    public static function is_vendor_panel_maintenance_active(): bool
    {
        if (! ApiCache::has('maintenance')) {
            return false;
        }

        $maintenance = ApiCache::get('maintenance');

        if (empty($maintenance['vendor_panel'])) {
            return false;
        }

        if (($maintenance['maintenance_duration'] ?? null) === 'until_change') {
            return true;
        }

        if (! empty($maintenance['start_date']) && ! empty($maintenance['end_date'])) {
            return Carbon::now()->between(Carbon::parse($maintenance['start_date']), Carbon::parse($maintenance['end_date']));
        }

        return true;
    }

    private static function sanitized_json_text($data, bool $stripSemicolon = false, int $flags = 0): string
    {
        $chars = ['\'', '"', '{', '}', '[', ']', '<', '>', '?'];
        if ($stripSemicolon) {
            $chars[] = ';';
        }

        return str_ireplace($chars, ' ', json_encode($data, $flags));
    }
}
