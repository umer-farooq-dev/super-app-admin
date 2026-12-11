<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\EmployeeRole;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Round 3 QA fixes: rental dashboard access / error handling (DB-AP-005) and the provider's
 * approx. pickup time and scheduled trip setting (DB-AP-023).
 */
class RentalDashboardSettingsRound3FixTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1, 'auth_token' => Str::random(40)])->save();
    }

    private function adminEmployee(array $modules): Admin
    {
        $role = AdminRole::forceCreate(['name' => 'Role '.Str::random(5), 'modules' => json_encode($modules), 'status' => 1]);

        return Admin::forceCreate([
            'f_name' => 'Emp', 'l_name' => 'Loyee', 'email' => 'r3-emp-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'role_id' => $role->id, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
    }

    private function asAdmin(?Admin $admin = null): self
    {
        $admin ??= Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'r3-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $admin->login_remember_token,
        ]);
    }

    private function vendorEmployee(array $modules): VendorEmployee
    {
        $role = EmployeeRole::forceCreate(['name' => 'Role '.Str::random(5), 'modules' => json_encode($modules), 'store_id' => $this->storeId, 'vendor_id' => $this->vendor->id]);
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'Emp', 'l_name' => Str::random(4), 'email' => 'r3-emp-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'), 'employee_role_id' => $role->id, 'vendor_id' => $this->vendor->id, 'store_id' => $this->storeId,
            'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $employee->stores()->sync([$this->storeId]);

        return $employee;
    }

    private function asVendorEmployee(VendorEmployee $employee): self
    {
        return $this->actingAs($employee, 'vendor_employee')
            ->withSession(['login_remember_token' => $employee->login_remember_token, 'vendor_store_id' => $this->storeId]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    private function apiHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    // DB-AP-005: who sees the dashboard, and the error / retry hooks.

    public function test_admin_sidebar_hides_the_dashboard_without_the_permission(): void
    {
        $without = $this->adminEmployee(['trip']);
        $with = $this->adminEmployee(['dashboard', 'trip']);

        config(['layout.version' => 'v2']);
        $this->asAdmin($without)->get(route('admin.rental.trip.list'))->assertOk()
            ->assertDontSee('data-section="dashboard"', false)
            ->assertDontSee('data-panel="dashboard"', false)
            ->assertSee('data-active-section="sales"', false);
        $this->asAdmin($with)->get(route('admin.rental.trip.list'))->assertOk()
            ->assertSee('data-section="dashboard"', false);

        config(['layout.version' => 'v1']);
        $dashboardLink = 'title="'.translate('Dashboard').'"';
        $this->asAdmin($without)->get(route('admin.rental.trip.list'))->assertOk()->assertDontSee($dashboardLink, false);
        $this->asAdmin($with)->get(route('admin.rental.trip.list'))->assertOk()->assertSee($dashboardLink, false);

        // The URL itself still sends them away.
        $this->asAdmin($without)->get(route('admin.rental.dashboard'))->assertRedirect();
    }

    public function test_vendor_sidebar_hides_the_dashboard_without_the_permission(): void
    {
        $without = $this->vendorEmployee(['trip']);
        $with = $this->vendorEmployee(['dashboard', 'trip']);

        $this->asVendorEmployee($without)->get(route('vendor.trip.list'))->assertOk()
            ->assertDontSee('data-section="dashboard"', false)
            ->assertDontSee('href="'.route('vendor.providerDashboard').'"', false);
        $this->asVendorEmployee($with)->get(route('vendor.trip.list'))->assertOk()
            ->assertSee('data-section="dashboard"', false);
    }

    public function test_dashboards_carry_the_error_and_retry_text_and_handle_failures(): void
    {
        $this->asAdmin()->get(route('admin.rental.dashboard'))->assertOk()
            ->assertSee('data-load-error=', false)->assertSee('data-retry-text=', false);
        $this->asVendor()->get(route('vendor.providerDashboard'))->assertOk()
            ->assertSee('data-load-error=', false)->assertSee('data-retry-text=', false);

        foreach (['Modules/Rental/public/assets/js/admin/view-pages/dashboard.js', 'Modules/Rental/public/assets/js/view-pages/provider/dashboard.js'] as $file) {
            $js = file_get_contents(base_path($file));
            $this->assertStringContainsString('error: function', $js, $file);
            $this->assertStringContainsString('toastr.error', $js, $file);
            $this->assertStringContainsString('timeout:', $js, $file);
        }
    }

    // DB-AP-023: approx. pickup time — whole numbers 1–99, max ≥ min — on every save path.

    public function test_admin_pickup_time_accepts_equal_and_rejects_bad_values(): void
    {
        $post = fn (array $times, string $unit = 'min') => $this->asAdmin()
            ->post(route('admin.rental.provider.update_settings', $this->storeId), $times + ['pickup_time_type' => $unit]);
        $saved = fn () => DB::table('stores')->where('id', $this->storeId)->value('delivery_time');

        $post(['minimum_pickup_time' => 20, 'maximum_pickup_time' => 30])->assertSessionHasNoErrors();
        $this->assertSame('20-30 min', $saved());
        $post(['minimum_pickup_time' => 1, 'maximum_pickup_time' => 2], 'hours')->assertSessionHasNoErrors();
        $this->assertSame('1-2 hours', $saved());
        $post(['minimum_pickup_time' => 15, 'maximum_pickup_time' => 15])->assertSessionHasNoErrors();
        $this->assertSame('15-15 min', $saved());

        $post(['minimum_pickup_time' => 30, 'maximum_pickup_time' => 20])->assertSessionHasErrors('maximum_pickup_time');
        $post(['minimum_pickup_time' => '', 'maximum_pickup_time' => 20])->assertSessionHasErrors('minimum_pickup_time');
        $post(['minimum_pickup_time' => 10, 'maximum_pickup_time' => ''])->assertSessionHasErrors('maximum_pickup_time');
        foreach ([0, -5, 2.5, '2.0', 'abc', 9999] as $bad) {
            $post(['minimum_pickup_time' => $bad, 'maximum_pickup_time' => 50])->assertSessionHasErrors('minimum_pickup_time');
            $post(['minimum_pickup_time' => 1, 'maximum_pickup_time' => $bad])->assertSessionHasErrors('maximum_pickup_time');
        }
        $post(['minimum_pickup_time' => 5, 'maximum_pickup_time' => 10], 'weeks')->assertSessionHasErrors('pickup_time_type');
        $this->assertSame('15-15 min', $saved(), 'rejected saves keep the last valid value');

        // The failed save above flashed its input back into the form; the next load shows the saved value.
        $this->asAdmin()->get(route('admin.rental.provider.details', [$this->storeId, 'settings']))->assertOk()->assertSee('value="5"', false);
        $this->asAdmin()->get(route('admin.rental.provider.details', [$this->storeId, 'settings']))->assertOk()
            ->assertSee('value="15"', false)->assertSee('step="1"', false)->assertSee('min="1"', false);
    }

    public function test_admin_scheduled_trip_toggle_saves_both_ways(): void
    {
        $post = fn (array $extra) => $this->asAdmin()->post(route('admin.rental.provider.update_settings', $this->storeId),
            ['minimum_pickup_time' => 10, 'maximum_pickup_time' => 20, 'pickup_time_type' => 'min'] + $extra);

        $post([])->assertSessionHasNoErrors();
        $this->assertSame(0, (int) DB::table('stores')->where('id', $this->storeId)->value('schedule_order'));
        $post(['schedule_order' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('stores')->where('id', $this->storeId)->value('schedule_order'));
    }

    /** The platform-wide "Schedule order" business setting (Food/Parcel only) must not make the
     *  per-provider toggle appear off right after saving it on. */
    public function test_admin_scheduled_trip_toggle_reflects_saved_state_regardless_of_the_platform_wide_setting(): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'schedule_order'], ['value' => 0]);

        $this->asAdmin()->post(route('admin.rental.provider.update_settings', $this->storeId),
            ['minimum_pickup_time' => 10, 'maximum_pickup_time' => 20, 'pickup_time_type' => 'min', 'schedule_order' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, (int) DB::table('stores')->where('id', $this->storeId)->value('schedule_order'));

        $html = $this->asAdmin()->get(route('admin.rental.provider.details', [$this->storeId, 'settings']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression(
            '/name="schedule_order" id="schedule_order" value="1" checked/',
            $html,
            'schedule_order checkbox must show checked after being saved on, even with the platform-wide setting off'
        );
    }

    public function test_vendor_panel_uses_the_same_pickup_rule(): void
    {
        $post = fn (int|float|string $min, int|float|string $max) => $this->asVendor()->post(route('vendor.provider-setup.update'), [
            'minimum_delivery_time' => $min, 'maximum_delivery_time' => $max, 'delivery_time_type' => 'min',
        ]);

        $post(15, 15)->assertSessionHasNoErrors();
        $this->assertSame('15-15 min', DB::table('stores')->where('id', $this->storeId)->value('delivery_time'));
        $post(30, 20)->assertSessionHasErrors('maximum_delivery_time');
        $post(2.5, 10)->assertSessionHasErrors('minimum_delivery_time');
        $post(5, 9999)->assertSessionHasErrors('maximum_delivery_time');

        $this->asVendor()->get(route('vendor.business-settings.store-setup'))->assertOk()
            ->assertSee('name="minimum_delivery_time"', false)->assertSee('step="1"', false);
    }

    public function test_vendor_api_uses_the_same_pickup_rule(): void
    {
        $rules = (new \Modules\Rental\Http\Requests\Vendor\Store\BusinessSetupUpdateRequest())->rules();
        $check = fn (array $data) => validator($data, array_intersect_key($rules, array_flip(['minimum_pickup_time', 'maximum_pickup_time', 'pickup_time_type'])));

        $this->assertTrue($check(['minimum_pickup_time' => 15, 'maximum_pickup_time' => 15, 'pickup_time_type' => 'min'])->passes());
        $this->assertTrue($check(['minimum_pickup_time' => 30, 'maximum_pickup_time' => 20, 'pickup_time_type' => 'min'])->fails());
        $this->assertTrue($check(['minimum_pickup_time' => 2.5, 'maximum_pickup_time' => 20, 'pickup_time_type' => 'min'])->fails());
        $this->assertTrue($check(['minimum_pickup_time' => 1, 'maximum_pickup_time' => 9999, 'pickup_time_type' => 'min'])->fails());
    }
}
