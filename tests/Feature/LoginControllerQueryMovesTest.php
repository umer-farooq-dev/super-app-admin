<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BusinessSetting;
use App\Models\DataSetting;
use App\Models\PhoneVerification;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\Admin\AdminService;
use App\Services\Customer\PhoneVerificationService;
use App\Services\System\BusinessSettingService;
use App\Services\System\DataSettingService;
use App\Services\Vendor\VendorEmployeeService;
use App\Services\Vendor\VendorService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Row 7: the model queries that sat in LoginController now live in services. Each one is run next to
 * the literal old query; the SQL (text and bindings) and the rows must be equal, including for the
 * empty or unknown values a login form can send. Read-only.
 */
class LoginControllerQueryMovesTest extends TestCase
{
    private function captured(callable $call): array
    {
        $call(); // once-per-process lookups would land in whichever call runs first
        DB::flushQueryLog();
        DB::enableQueryLog();
        $result = $call();
        $log = array_map(fn ($q) => [$q['query'], $q['bindings']], DB::getQueryLog());
        DB::disableQueryLog();

        return [$log, $result];
    }

    private function same(callable $old, callable $new, string $what): void
    {
        [$oldSql, $oldResult] = $this->captured($old);
        [$newSql, $newResult] = $this->captured($new);

        $this->assertNotEmpty($oldSql, $what);
        $this->assertSame($oldSql, $newSql, "$what: SQL differs");
        $this->assertSame(json_encode($oldResult), json_encode($newResult), "$what: rows differ");
    }

    public function test_login_page_lookups_match(): void
    {
        $this->same(fn () => BusinessSetting::where('key', 'system_language')->first(), fn () => app(BusinessSettingService::class)->firstRowByKey('system_language'), 'system language');
        $this->same(
            fn () => array_column(DataSetting::whereIn('key', ['store_employee_login_url', 'store_login_url', 'admin_employee_login_url', 'admin_login_url'
            ])->get(['key', 'value'])->toArray(), 'value', 'key'),
            fn () => app(DataSettingService::class)->loginUrlSettings(),
            'login urls'
        );
    }

    public function test_account_lookups_match_for_real_empty_and_unknown_input(): void
    {
        $adminEmail = Admin::query()->where('role_id', 1)->value('email');
        $adminPhone = Admin::query()->where('role_id', 1)->value('phone');
        $vendorEmail = Vendor::query()->value('email');
        $employeeEmail = VendorEmployee::query()->value('email');

        foreach (array_filter([$adminEmail, $vendorEmail, $employeeEmail, 'nobody@example.test', '', null], fn ($v) => true) as $email) {
            $this->same(fn () => Admin::where('email', $email)->where('role_id', 1)->exists(), fn () => app(AdminService::class)->superAdminEmailExists($email), 'admin exists '.json_encode($email));
            $this->same(fn () => Admin::where('email', $email)->where('role_id', 1)->first(), fn () => app(AdminService::class)->findSuperAdminByEmail($email), 'admin by email '.json_encode($email));
            $this->same(fn () => Vendor::where('email', $email)->first(), fn () => app(VendorService::class)->firstByEmail($email), 'vendor '.json_encode($email));
            $this->same(fn () => VendorEmployee::with(['vendor', 'store.module'])->where('email', $email)->first(), fn () => app(VendorEmployeeService::class)->findByEmailForLogin($email), 'employee+relations '.json_encode($email));
            $this->same(fn () => VendorEmployee::where('email', $email)->first(), fn () => app(VendorEmployeeService::class)->findByEmail($email), 'employee '.json_encode($email));
        }
        foreach ([$adminPhone, '000', '', null] as $phone) {
            $this->same(fn () => Admin::where('phone', $phone)->where('role_id', 1)->first(), fn () => app(AdminService::class)->findSuperAdminByPhone($phone), 'admin by phone '.json_encode($phone));
        }
        $this->same(fn () => Admin::where('role_id', 1)->first(), fn () => app(AdminService::class)->findSuperAdmin(), 'super admin');
        $this->assertNotNull($adminEmail, 'dev DB has a super admin');
    }

    public function test_phone_verification_lookup_matches(): void
    {
        foreach ([['01700000000', '12345'], ['', ''], [null, null]] as [$phone, $token]) {
            $this->same(
                fn () => PhoneVerification::where(['phone' => $phone, 'token' => $token])->first(),
                fn () => app(PhoneVerificationService::class)->firstByPhoneAndToken($phone, $token),
                'otp '.json_encode([$phone, $token])
            );
        }
    }
}
