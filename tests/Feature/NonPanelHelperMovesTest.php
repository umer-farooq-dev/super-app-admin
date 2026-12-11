<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Navigation\VendorNav;
use App\Services\Admin\AdminService;
use App\Services\Auth\PasswordResetService;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\System\BusinessSettingService;
use App\Services\System\DataSettingService;
use App\Services\System\MaintenanceModeService;
use App\Services\Vendor\PanelStoreService;
use App\Support\Storage\FileStorage;
use App\Services\Order\CartService;
use App\Support\JsonArray;
use Illuminate\Http\Request;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Ai\VehicleAiController;
use Modules\Rental\Services\AI\VehicleAiService;
use Tests\TestCase;

/**
 * Row 7: five controllers stopped importing App\CentralLogics\Helpers. Each call now goes through
 * a service (or straight to the class the helper delegated to). The old expression runs next to the
 * new call for the values a request can carry.
 */
class NonPanelHelperMovesTest extends TestCase
{
    public function test_vehicle_ai_language_matches_the_old_expression(): void
    {
        $controller = app(VehicleAiController::class);
        $lang = new \ReflectionMethod($controller, 'lang');
        $lang->setAccessible(true);

        foreach (['bn', 'en', '', null, '0', 'xx'] as $given) {
            $request = Request::create('/x', 'POST', $given === null ? [] : ['langCode' => $given]);
            $old = $request->input('langCode') ?: (Helpers::system_default_language() ?: 'en');

            $this->assertSame($old, $lang->invoke($controller, $request), 'controller, langCode '.json_encode($given));
            $this->assertSame($old, app(VehicleAiService::class)->langFor($request->input('langCode')), 'service, langCode '.json_encode($given));
        }
    }

    public function test_cart_reel_resolution_matches_the_helper(): void
    {
        foreach ([[null, 1], [0, 1], [1, null], [999999999, 999999999], [1, 1], [2, 5]] as [$reel, $item]) {
            $this->assertSame(Helpers::resolve_reel_id($reel, $item), app(CartService::class)->resolveReelId($reel, $item), json_encode([$reel, $item]));
        }
    }

    public function test_the_vendor_login_role_decode_is_the_same_function_the_helper_called(): void
    {
        $role = ['a', 'b'];
        foreach ([null, '', '[]', '["x","y"]', '{"a":1}', 'not json', json_encode($role), $role, 5] as $value) {
            $this->assertSame(Helpers::decodeJsonToArray($value), JsonArray::decode($value), json_encode($value));
        }
    }

    public function test_new_referral_code_has_the_helper_format_and_is_unused(): void
    {
        $service = app(DeliveryManService::class);
        $a = $service->newReferralCode();
        $b = $service->newReferralCode();

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{10}$/', $a);
        $this->assertNotSame($a, $b);
        $this->assertFalse(Helpers::referer_code_exists($a, 'deliveryman'));
    }

    /** HomeController and LoginController now call the service each helper delegated to; the answers must stay equal. */
    public function test_home_and_login_service_calls_equal_the_helpers(): void
    {
        $settings = app(BusinessSettingService::class);
        foreach (['business_name', 'logo', 'landing_page', 'system_language', 'opening_time', 'no-such-key'] as $key) {
            $this->assertSame(json_encode(Helpers::get_business_settings($key)), json_encode($settings->value($key)), $key);
            $this->assertSame(json_encode(Helpers::get_business_data($key)), json_encode($settings->value($key)), $key);
            $this->assertSame(json_encode(Helpers::get_business_settings($key, false)), json_encode($settings->value($key, false)), $key.' raw');
        }
        $keys = ['footer_text', 'email_address', 'phone', 'app_url', 'no-such-key'];
        $this->assertSame(Helpers::get_business_settings_many($keys), $settings->valuesFor($keys));

        $this->assertSame(Helpers::get_full_url('business', 'x.png', 'public'), FileStorage::fullUrl('business', 'x.png', 'public'));
        $this->assertSame(Helpers::get_full_url('business', null, 's3', 'aspect_1'), FileStorage::fullUrl('business', null, 's3', 'aspect_1'));

        foreach (['admin_login_url', 'store_login_url', 'admin_employee_login_url', 'store_employee_login_url'] as $type) {
            $this->assertSame(Helpers::get_login_url($type), app(DataSettingService::class)->findLoginUrlKey($type), $type);
        }
        $this->assertSame(json_encode(Helpers::get_store_data()), json_encode(app(PanelStoreService::class)->storeData()));
        $this->assertSame(Helpers::employee_landing_url(), VendorNav::landingUrl());
        $this->assertSame(Helpers::admin_landing_url(), app(AdminService::class)->landingUrl());
        $this->assertSame(Helpers::is_vendor_panel_maintenance_active(), app(MaintenanceModeService::class)->vendorPanelActive());
    }

    /** The admin landing url only differs from null for a signed-in admin. */
    public function test_admin_landing_url_matches_for_signed_in_admins(): void
    {
        $admins = \App\Models\Admin::query()->orderBy('role_id')->get()->unique('role_id')->take(3);
        $this->assertNotEmpty($admins);
        foreach ($admins as $admin) {
            $this->actingAs($admin, 'admin');
            $this->assertSame(Helpers::admin_landing_url(), app(AdminService::class)->landingUrl(), 'role '.$admin->role_id);
        }
        $this->actingAs(\App\Models\Admin::where('role_id', 1)->firstOrFail(), 'admin');
        $this->assertNotNull(app(AdminService::class)->landingUrl());
    }

    public function test_new_reset_token_has_the_helper_format_and_is_unused(): void
    {
        $a = app(PasswordResetService::class)->newToken();

        $this->assertMatchesRegularExpression('/^[A-Z0-9]{15}$/', $a);
        $this->assertNotSame($a, app(PasswordResetService::class)->newToken());
        $this->assertFalse(Helpers::reset_password_code_exists($a));
    }

    /** The five controllers must not reach back to the helper (the ratchet checks the import; this checks the call too). */
    public function test_the_controllers_no_longer_name_the_helper(): void
    {
        foreach ([
            'Modules/Rental/Http/Controllers/Api/V1/Vendor/Ai/VehicleAiController.php',
            'app/Http/Controllers/Api/V1/Customer/Cart/CartController.php',
            'app/Http/Controllers/Api/V1/Vendor/Auth/LoginController.php',
            'app/Http/Controllers/DeliveryManController.php',
            'app/Http/Controllers/RiderRegistrationController.php',
        ] as $file) {
            $this->assertStringNotContainsString('Helpers', (string) file_get_contents(base_path($file)), $file);
        }
    }
}
