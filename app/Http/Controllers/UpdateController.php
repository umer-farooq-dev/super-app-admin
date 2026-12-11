<?php

namespace App\Http\Controllers;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\Coupon;
use App\Models\DataSetting;
use App\Models\DeliveryHistory;
use App\Models\EmailTemplate;
use App\Models\Module;
use App\Models\NotificationSetting;
use App\Models\Setting;
use App\Models\Store;
use App\Support\Addon\AddonCompatibility;
use App\Support\Notification\Fcm\WebPushServiceWorker;
use App\Traits\System\ActivationTrait;
use Brian2694\Toastr\Facades\Toastr;
use Exception;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class UpdateController extends Controller
{
    use ActivationTrait;

    private const MODULE_STATUS_FILE = 'modules_statuses.json';

    private const DEFAULT_BUSINESS_SETTINGS = [
        'wallet_status' => '0',
        'loyalty_point_status' => '0',
        'ref_earning_status' => '0',
        'wallet_add_refund' => '0',
        'loyalty_point_exchange_rate' => '0',
        'ref_earning_exchange_rate' => '0',
        'loyalty_point_item_purchase_point' => '0',
        'loyalty_point_minimum_point' => '0',
        'dm_tips_status' => '0',
        'refund_active_status' => '1',
        'social_login' => '[{"login_medium":"google","client_id":"","client_secret":"","status":"0"},{"login_medium":"facebook","client_id":"","client_secret":"","status":""}]',
        'system_language' => '[{"id":1,"direction":"ltr","code":"en","status":1,"default":true}]',
        'language' => '["en"]',
        'home_delivery_status' => '1',
        'takeaway_status' => '1',
        'subscription_business_model' => '0',
        'commission_business_model' => '1',
        'subscription_deadline_warning_days' => '7',
        'subscription_free_trial_days' => '7',
        'subscription_free_trial_type' => 'day',
        'subscription_free_trial_status' => '1',
        'subscription_usage_max_time' => '80',
    ];

    private const PAYMENT_GATEWAYS = [
        'ssl_commerz_payment' => ['ssl_commerz', ['store_id' => 'store_id', 'store_password' => 'store_password']],
        'paypal' => ['paypal', ['client_id' => 'paypal_client_id', 'client_secret' => 'paypal_secret']],
        'stripe' => ['stripe', ['api_key' => 'api_key', 'published_key' => 'published_key']],
        'razor_pay' => ['razor_pay', ['api_key' => 'razor_key', 'api_secret' => 'razor_secret']],
        'senang_pay' => ['senang_pay', ['secret_key' => 'secret_key', 'merchant_id' => 'merchant_id'], ['callback_url' => null]],
        'paytabs' => ['paytabs', ['profile_id' => 'profile_id', 'server_key' => 'server_key', 'base_url' => 'base_url']],
        'paystack' => ['paystack', ['public_key' => 'publicKey', 'secret_key' => 'secretKey', 'merchant_email' => 'merchantEmail']],
        'paymob_accept' => ['paymob_accept', ['api_key' => 'api_key', 'iframe_id' => 'iframe_id', 'integration_id' => 'integration_id', 'hmac' => 'hmac'], ['callback_url' => null]],
        'mercadopago' => ['mercadopago', ['access_token' => 'access_token', 'public_key' => 'public_key'], ['supported_country' => '']],
        'liqpay' => ['liqpay', ['private_key' => 'public_key', 'public_key' => 'private_key']],
        'flutterwave' => ['flutterwave', ['secret_key' => 'secret_key', 'public_key' => 'public_key', 'hash' => 'hash']],
        'paytm' => ['paytm', ['merchant_key' => 'paytm_merchant_key', 'merchant_id' => 'paytm_merchant_mid', 'merchant_website_link' => 'paytm_merchant_website']],
        'bkash' => ['bkash', ['app_key' => 'api_key', 'app_secret' => 'api_secret', 'username' => 'username', 'password' => 'password']],
    ];

    private const SMS_GATEWAYS = [
        'twilio_sms' => ['twilio', ['sid' => 'sid', 'messaging_service_sid' => 'messaging_service_id', 'token' => 'token', 'from' => 'from', 'otp_template' => 'otp_template']],
        'nexmo_sms' => ['nexmo', ['api_key' => 'api_key', 'api_secret' => 'api_secret', 'token' => 'token', 'from' => 'from', 'otp_template' => 'otp_template']],
        'msg91_sms' => ['msg91', ['template_id' => 'template_id', 'auth_key' => 'authkey']],
        '2factor_sms' => ['2factor', ['api_key' => 'api_key', 'otp_template' => ['otp_template', 'Your OTP is: #OTP#']]],
    ];

    private const LEGACY_ITEM_TABLES = [
        'allergy_item' => 'item_id',
        'item_generic_names' => 'item_id',
        'item_nutrition' => 'item_id',
        'item_tag' => 'item_id',
        'item_seo_data' => 'item_id',
        'pharmacy_item_details' => 'item_id',
        'wishlists' => 'item_id',
        'reviews' => 'item_id',
        'temp_products' => 'item_id',
        'flash_sale_items' => 'item_id',
        'bundle_items' => 'item_id',
        'bogo_offer_items' => 'item_id',
    ];

    private const LEGACY_ITEM_MORPHS = [
        'carts' => ['item_id', 'item_type'],
        'translations' => ['translationable_id', 'translationable_type'],
        'taxables' => ['taxable_id', 'taxable_type'],
    ];

    public function update_software_index()
    {
        $this->discardCompiledRoutes();

        $permission = Helpers::system_permission_check();

        $phpVersion = number_format((float)phpversion(), 2, '.', '');
        $buyerUsername = env('BUYER_USERNAME');
        $purchaseCode = env('PURCHASE_CODE');
        $fileChecks = Helpers::system_file_checks();

        $legacyPharmacyItems = $this->legacyPharmacyItemCount();

        return view('update.update-software', compact('permission', 'phpVersion', 'buyerUsername', 'purchaseCode', 'fileChecks', 'legacyPharmacyItems'));
    }

    public function update_software(Request $request)
    {
        ini_set('max_execution_time', 180);

        $restoreRoutes = base_path('app/Providers/RouteServiceProvider.txt');

        if (!is_readable($restoreRoutes)) {
            Toastr::error('Update package is incomplete: app/Providers/RouteServiceProvider.txt is missing or unreadable. Nothing has been changed - re-upload the package and try again.');

            return back();
        }

        if (Helpers::is_wizard_route_provider($restoreRoutes)) {
            Toastr::error('app/Providers/RouteServiceProvider.txt contains the update wizard\'s routing instead of the panel\'s, so restoring it would leave every URL on this page. Nothing has been changed - replace it with the real provider and try again.');

            return back();
        }

        $failedChecks = array_keys(array_filter(Helpers::system_permission_check(), fn ($passed) => !$passed));

        if ($failedChecks !== []) {
            Toastr::error('Server requirements are not met: '.implode(', ', $failedChecks).'. Nothing has been changed.');

            return back();
        }

        if ($this->legacyPharmacyItemCount() > 0) {
            if ($request->input('pharmacy_cleanup') !== 'confirm') {
                Toastr::error('Old pharmacy items exist and were not approved for deletion, so the system cannot be upgraded. Nothing has been changed. Please use your local backup to roll back.');

                return back();
            }

            $this->deleteLegacyPharmacyItems();
        }

        $builderWasEnabled = $this->suspendBuilderModule();

        if (env('SOFTWARE_VERSION') == '1.0') {
            (new Filesystem)->cleanDirectory(database_path('migrations'));
        }

        $this->prepareEnvironment($request);

        Artisan::call('migrate', ['--force' => true]);

        if (!copy($restoreRoutes, base_path('app/Providers/RouteServiceProvider.php'))) {
            Toastr::error('The update finished but normal routing could not be restored: app/Providers/RouteServiceProvider.php is not writable. Fix the permission and run the update again - the database work is already done.');

            return back();
        }

        $this->clearStaleCaches();

        try {
            $this->seedDefaultSettings();
            $this->migrateLegacyData();
            $this->seedLateSettings();
            $this->applyDataFixes();

            Module::regenerateSlugs();

            $this->restoreBuilderModule($builderWasEnabled);
            Helpers::setEnvironmentValue('SOFTWARE_VERSION', '4.3');
        } catch (Throwable $throwable) {
            Log::error(message: 'update: post-migration step failed -- '.$throwable->getMessage());
            Toastr::error('The update stopped before it finished and the Builder add-on was left off: '.$throwable->getMessage());
        }

        $this->unpublishIncompatibleAddons();
        $this->clearStaleCaches();

        $data = DataSetting::where('type', 'login_admin')->pluck('value')->first();

        return redirect('/login/'.$data);
    }

    private function legacyPharmacyItems()
    {
        return DB::table('items')
            ->whereIn('module_id', DB::table('modules')->where('module_type', 'pharmacy')->select('id'))
            ->whereNotNull('store_id');
    }

    private function isBelowVersion(string $version): bool
    {
        return version_compare((string) env('SOFTWARE_VERSION'), $version, '<');
    }

    private function legacyPharmacyItemCount(): int
    {
        if (!Schema::hasTable('items') || !Schema::hasTable('modules') || !Schema::hasColumn('modules', 'module_type')) {
            return 0;
        }

        return $this->legacyPharmacyItems()->count();
    }

    private function deleteLegacyPharmacyItems(): void
    {
        $files = $this->legacyPharmacyItems()->get(['image', 'images', 'video']);

        DB::transaction(function () {
            $ids = $this->legacyPharmacyItems()->select('id');

            foreach (self::LEGACY_ITEM_TABLES as $table => $column) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->whereIn($column, $ids)->delete();
                }
            }

            foreach (self::LEGACY_ITEM_MORPHS as $table => [$column, $typeColumn]) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where($typeColumn, 'App\\Models\\Item')->whereIn($column, $ids)->delete();
                }
            }

            $this->legacyPharmacyItems()->delete();
        });

        foreach ($files as $row) {
            try {
                $images = array_map(fn ($image) => is_array($image) ? ($image['img'] ?? null) : $image, Helpers::decodeJsonToArray($row->images));

                foreach (array_filter([$row->image, $row->video, ...$images]) as $file) {
                    Helpers::check_and_delete('product/', $file);
                }
            } catch (Throwable $throwable) {
                Log::warning(message: 'update: could not delete an old pharmacy item file -- '.$throwable->getMessage());
            }
        }
    }

    private function prepareEnvironment(Request $request): void
    {
        Helpers::setEnvironmentValue('BUYER_USERNAME', $this->quotedEnvValue(value: $request['username']));
        Helpers::setEnvironmentValue('PURCHASE_CODE', $this->quotedEnvValue(value: $request['purchase_key']));
        Helpers::setEnvironmentValue('APP_MODE', 'live');
        Helpers::setEnvironmentValue('REACT_APP_KEY', '45370351');
        Helpers::setEnvironmentValue('APP_NAME', '6amMart'.time());

        $hostDomain = parse_url(env('APP_URL', ''), PHP_URL_HOST) ?: '';

        if (!env('APP_HOST_DOMAIN') && $hostDomain !== '') {
            Helpers::setEnvironmentValue('APP_HOST_DOMAIN', $hostDomain);
        }

        if (!env('APP_HOST_BASE_DOMAIN') && $hostDomain !== '') {
            Helpers::setEnvironmentValue('APP_HOST_BASE_DOMAIN', Helpers::host_base_domain($hostDomain));
        }

        if (!env('APP_PUBLIC_IP')) {
            $publicIp = $request->server('SERVER_ADDR')
                ?: (filter_var($hostDomain, FILTER_VALIDATE_IP) ? $hostDomain : '');

            if ($publicIp !== '') {
                Helpers::setEnvironmentValue('APP_PUBLIC_IP', $publicIp);
            }
        }

        Helpers::setEnvironmentValueIfMissing('CACHE_DRIVER', 'file');
        Helpers::setEnvironmentValueIfMissing('APP_CACHE_STORE', env('CACHE_DRIVER', 'file'));
        Helpers::setEnvironmentValueIfMissing('APP_CACHE_MAX_PAGE', 3);
        Helpers::setEnvironmentValueIfMissing('QUEUE_CONNECTION', 'sync');
    }

    private function quotedEnvValue(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return '"'.preg_replace(pattern: '/[\r\n"$\\\\]/', replacement: '', subject: trim($value)).'"';
    }

    private function seedDefaultSettings(): void
    {
        foreach (self::DEFAULT_BUSINESS_SETTINGS as $key => $value) {
            Helpers::insert_business_settings_key($key, $value);
        }

        Helpers::insert_business_settings_key('check_daily_subscription_validity_check', date('Y-m-d'));

        if (DataSetting::count() < 1) {
            DB::statement(file_get_contents(database_path('partial/data_settings.sql')));
        }

        if (EmailTemplate::count() < 1) {
            DB::statement(file_get_contents(database_path('partial/email_tempaltes.sql')));
        }

        Helpers::insert_data_settings_key('admin_login_url', 'login_admin', 'admin');
        Helpers::insert_data_settings_key('admin_employee_login_url', 'login_admin_employee', 'admin-employee');
        Helpers::insert_data_settings_key('store_login_url', 'login_store', 'vendor');
        Helpers::insert_data_settings_key('store_employee_login_url', 'login_store_employee', 'vendor-employee');
    }

    private function migrateLegacyData(): void
    {
        if (!Schema::hasTable('addon_settings')) {
            DB::unprepared(file_get_contents(database_path('partial/addon_settings.sql')));
            $this->importLegacyGateways(map: self::PAYMENT_GATEWAYS, settingsType: 'payment_config');
            $this->importLegacyGateways(map: self::SMS_GATEWAYS, settingsType: 'sms_config');
        }

        if (env('SOFTWARE_VERSION') == '2.4') {
            $this->importLegacyGateways(map: self::SMS_GATEWAYS, settingsType: 'sms_config');
            $this->update_table();
        }

        if (!Schema::hasTable('payment_requests')) {
            DB::unprepared(file_get_contents(database_path('partial/payment_requests.sql')));
        }

        foreach (Store::whereNull('slug')->get(['id', 'name', 'slug']) as $store) {
            $store->slug = Str::slug($store->name).$store->id;
            $store->save();
        }

        $paystack = Setting::where('settings_type', 'payment_config')->where('key_name', 'paystack')->first();
        $paystackValues = $paystack?->live_values;

        if (is_array($paystackValues) && array_key_exists('callback_url', $paystackValues)) {
            unset($paystackValues['callback_url']);
            $paystack->live_values = $paystackValues;
            $paystack->test_values = $paystackValues;
            $paystack->save();
        }

        $hasDuplicates = $this->isBelowVersion('4.3') && DB::table('delivery_histories')
            ->select('delivery_man_id')
            ->groupBy('delivery_man_id')
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->exists();

        if ($hasDuplicates) {
            DeliveryHistory::truncate();
        }
    }

    private function seedLateSettings(): void
    {
        if (!BusinessSetting::where('key', 'landing_page')->exists()) {
            Helpers::insert_business_settings_key('landing_page', '1');
            Helpers::insert_business_settings_key('landing_integration_type', 'none');
        }

        Helpers::insert_business_settings_key('dm_max_cash_in_hand', '5000');

        if (NotificationSetting::count() == 0) {
            Helpers::notificationDataSetup();
        }

        Helpers::updateAdminNotificationSetupDataSetup();
        Helpers::addNewAdminNotificationSetupDataSetup();
        Helpers::addPreviousParcelReturnFees();

        Helpers::insert_business_settings_key('country_picker_status', '1');
        Helpers::insert_business_settings_key('manual_login_status', '1');
    }

    private function applyDataFixes(): void
    {
        WebPushServiceWorker::generate();

        $recaptcha = BusinessSetting::where('key', 'recaptcha')->first();

        if ($this->isBelowVersion('4.3') && $recaptcha?->value) {
            $recaptchaValue = json_decode($recaptcha->value, true);
            $recaptcha->value = json_encode([
                'status' => null,
                'site_key' => data_get($recaptchaValue, 'site_key'),
                'secret_key' => data_get($recaptchaValue, 'secret_key'),
            ]);
            $recaptcha->save();
        }

        Helpers::promotionalImage();

        Coupon::where('coupon_type', 'store_wise')
            ->whereNull('store_id')
            ->update(['store_id' => DB::raw("JSON_UNQUOTE(JSON_EXTRACT(data, '$[0]'))")]);

        $twoFactorWhere = ['key_name' => '2factor', 'settings_type' => 'sms_config'];
        $twoFactor = Setting::where($twoFactorWhere)->first();

        if ($twoFactor && $twoFactor->live_values) {
            $liveValues = is_array($twoFactor->live_values) ? $twoFactor->live_values : json_decode($twoFactor->live_values, true);
            $liveValues['otp_template'] = $liveValues['otp_template'] ?? 'Your OTP is: #OTP#';
            Setting::where($twoFactorWhere)->update([
                'live_values' => json_encode($liveValues),
                'test_values' => json_encode($liveValues),
            ]);
        }

        $freeDeliveryStatus = BusinessSetting::where('key', 'free_delivery_over_status')->first();
        $freeDeliveryOver = Helpers::get_business_settings('free_delivery_over', false);

        if ($freeDeliveryStatus?->value == 1 && $freeDeliveryOver > 0) {
            $freeDeliveryStatus->key = 'admin_free_delivery_status';
            $freeDeliveryStatus->save();
            Helpers::businessUpdateOrInsert(['key' => 'admin_free_delivery_option'], [
                'value' => 'free_delivery_by_order_amount',
            ]);
        }
    }

    private function importLegacyGateways(array $map, string $settingsType): void
    {
        try {
            $rows = BusinessSetting::whereIn('key', array_keys($map))->pluck('value', 'key');

            foreach ($rows as $key => $value) {
                [$name, $fields, $constants] = $map[$key] + [2 => []];

                $decoded = json_decode($value, true);
                $status = data_get($decoded, 'status');
                $isLive = ($status ?? 0) == 1;
                $additional = ['status' => $status];

                foreach ($fields as $target => $source) {
                    [$sourceKey, $default] = (array) $source + [1 => null];
                    $additional[$target] = data_get($decoded, $sourceKey, $default);
                }

                $credentials = json_encode(array_merge(
                    ['gateway' => $name, 'mode' => $isLive ? 'live' : 'test'],
                    $additional,
                    $constants,
                ));

                $row = [
                    'live_values' => $credentials,
                    'test_values' => $credentials,
                    'mode' => $isLive ? 'live' : 'test',
                    'is_active' => (int) $isLive,
                ];

                if ($settingsType === 'payment_config') {
                    $row['additional_data'] = json_encode([
                        'gateway_title' => ucfirst(str_replace('_', ' ', $name)),
                        'gateway_image' => null,
                    ]);
                }

                DB::table('addon_settings')->updateOrInsert(['key_name' => $name, 'settings_type' => $settingsType], $row);

                BusinessSetting::where('key', $key)->delete();
            }
        } catch (Exception $exception) {
            Log::error(message: 'update: database import failed -- '.$exception->getMessage());
            Toastr::error('Database import failed: '.$exception->getMessage());
        }
    }

    private function update_table(): void
    {
        $gateways = [
            'viva_wallet' => ['payment_config', ['client_id' => null, 'client_secret' => null, 'source_code' => null]],
            'paradox' => ['sms_config', ['api_key' => null, 'sender_id' => null]],
        ];

        foreach ($gateways as $key => [$settingsType, $fields]) {
            $credentials = json_encode(array_merge(['gateway' => $key, 'mode' => 'test', 'status' => 0], $fields));

            DB::table('addon_settings')->updateOrInsert(['key_name' => $key, 'settings_type' => $settingsType], [
                'live_values' => $credentials,
                'test_values' => $credentials,
                'mode' => 'test',
                'is_active' => 0,
            ]);
        }
    }

    private function suspendBuilderModule(): ?bool
    {
        try {
            $path = base_path(self::MODULE_STATUS_FILE);

            if (!is_file($path) || !is_writable($path)) {
                return null;
            }

            $statuses = json_decode((string) file_get_contents($path), true);

            if (!is_array($statuses) || !array_key_exists('Builder', $statuses)) {
                return null;
            }

            $previous = (bool) $statuses['Builder'];

            if ($previous === false) {
                return false;
            }

            $statuses['Builder'] = false;
            file_put_contents($path, json_encode($statuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->forgetModuleManifest();

            return $previous;
        } catch (Throwable $throwable) {
            Log::warning(message: 'update: could not suspend the Builder module -- '.$throwable->getMessage());

            return null;
        }
    }

    private function restoreBuilderModule(?bool $previous): void
    {
        if ($previous !== true) {
            return;
        }

        try {
            $path = base_path(self::MODULE_STATUS_FILE);
            $statuses = json_decode((string) file_get_contents($path), true);

            if (!is_array($statuses)) {
                return;
            }

            $statuses['Builder'] = true;
            file_put_contents($path, json_encode($statuses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $this->forgetModuleManifest();
        } catch (Throwable $throwable) {
            Log::warning(message: 'update: could not restore the Builder module -- '.$throwable->getMessage());
        }
    }

    private function unpublishIncompatibleAddons(): void
    {
        $moduleTypes = ['Rental' => 'rental', 'RideShare' => 'ride-share', 'Service' => 'service'];

        foreach (array_keys(AddonCompatibility::requiredVersions()) as $name) {
            try {
                $path = base_path('Modules/'.$name.'/Addon/info.php');

                if (AddonCompatibility::isCompatible(name: $name) || !is_file($path)) {
                    continue;
                }

                $info = include $path;

                if (!is_array($info) || empty($info['is_published'])) {
                    continue;
                }

                $info['is_published'] = 0;
                file_put_contents($path, '<?php return '.var_export($info, true).';');

                if (isset($moduleTypes[$name])) {
                    Module::where('module_type', $moduleTypes[$name])->update(['status' => 0]);
                }
            } catch (Throwable $throwable) {
                Log::warning(message: 'update: could not unpublish the '.$name.' add-on -- '.$throwable->getMessage());
            }
        }
    }

    private function forgetModuleManifest(): void
    {
        $manifest = base_path('bootstrap/cache/modules.php');

        if (is_file($manifest)) {
            @unlink($manifest);
        }
    }

    private function discardCompiledRoutes(): void
    {
        foreach (['route:clear', 'config:clear'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable $throwable) {
                Log::warning(message: 'update: '.$command.' failed on the wizard page -- '.$throwable->getMessage());
            }
        }
    }

    private function clearStaleCaches(): void
    {
        foreach (['cache:clear', 'view:clear', 'route:clear', 'config:clear', 'clear-compiled'] as $command) {
            try {
                Artisan::call($command);
            } catch (Throwable $throwable) {
                Log::warning(message: 'update: '.$command.' failed -- '.$throwable->getMessage());
            }
        }

        $this->forgetModuleManifest();

        foreach (glob(base_path('bootstrap/cache').'/*_module.php') ?: [] as $addonManifest) {
            @unlink($addonManifest);
        }

        $this->resetOpcache();
    }

    private function resetOpcache(): void
    {
        if (!function_exists('opcache_reset')) {
            return;
        }

        try {
            @opcache_reset();
        } catch (Throwable $throwable) {
            Log::warning(message: 'update: opcache_reset failed -- '.$throwable->getMessage());
        }
    }
}
