<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\EmployeeRole;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * QA fixes for provider settings, the rental dashboards, permissions, the cancellation reason
 * list, the customer overview and customer documents (AP-002…AP-067, VP-001…VP-020).
 */
class RentalSettingsDashboardFixTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'fix-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1, 'auth_token' => Str::random(40)])->save();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function asAdmin(?Admin $admin = null): self
    {
        $admin ??= $this->admin;

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $admin->login_remember_token,
        ]);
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

    private function trip(array $overrides = []): Trips
    {
        $id = DB::table('trips')->insertGetId($overrides + [
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'pickup_zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => 9100009, 'is_guest' => 1, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'scheduled' => 0,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Guest', 'contact_person_number' => '1', 'contact_person_email' => 'g@x.y']),
        ]);

        return Trips::findOrFail($id);
    }

    private function onlyPlatformSelfTypes(array $types): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven'], ['value' => json_encode(['status' => 1, 'types' => $types])]);
        Helpers::clearBusinessSettingsCache();
        RentalTripTypes::forget();
    }

    // 1. A flow that is on needs a trip type (AP-022, VP-017).

    public function test_admin_provider_flow_on_needs_a_type(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.update_rental_options', $this->storeId), [
            'driver' => ['status' => 1], 'self' => ['status' => 0],
        ])->assertSessionHasErrors('driver.types');

        $this->asAdmin()->post(route('admin.rental.provider.update_rental_options', $this->storeId), [
            'driver' => ['status' => 1, 'types' => ['hourly']], 'self' => ['status' => 0],
        ])->assertSessionHasNoErrors();

        // The settings tab checks the flows before it saves anything.
        $before = DB::table('stores')->where('id', $this->storeId)->value('delivery_time');
        $this->asAdmin()->post(route('admin.rental.provider.update_settings', $this->storeId), [
            'minimum_pickup_time' => 5, 'maximum_pickup_time' => 9, 'pickup_time_type' => 'min',
            'driver' => ['status' => 1], 'self' => ['status' => 0],
        ])->assertSessionHasErrors('driver.types');
        $this->assertSame($before, DB::table('stores')->where('id', $this->storeId)->value('delivery_time'));
    }

    public function test_vendor_panel_flow_on_needs_a_type(): void
    {
        $this->asVendor()->post(route('vendor.provider-setup.update'), [
            'minimum_delivery_time' => 15, 'maximum_delivery_time' => 40, 'delivery_time_type' => 'min',
            'driver' => ['status' => 1, 'types' => ['hourly']], 'self' => ['status' => 1],
        ])->assertSessionHasErrors('self.types');
    }

    public function test_vendor_api_rejects_empty_flows_and_types_the_admin_turned_off(): void
    {
        $this->onlyPlatformSelfTypes(['hourly']);

        $this->postJson('/api/v1/rental/vendor/rental-config', [
            'driver_driven_status' => 1, 'driver_driven_types' => [],
            'self_driven_status' => 0,
        ], $this->apiHeaders())->assertStatus(422)->assertJsonFragment(['message' => 'Choose at least one trip type for Driver driven']);

        $this->postJson('/api/v1/rental/vendor/rental-config', [
            'driver_driven_status' => 1, 'driver_driven_types' => ['hourly'],
            'self_driven_status' => 1, 'self_driven_types' => ['hourly', 'day_wise'],
        ], $this->apiHeaders())->assertStatus(422)->assertJsonPath('errors.0.code', 'self_driven_types');

        $this->postJson('/api/v1/rental/vendor/rental-config', [
            'driver_driven_status' => 1, 'driver_driven_types' => ['hourly'],
            'self_driven_status' => 1, 'self_driven_types' => ['hourly'],
        ], $this->apiHeaders())->assertOk()->assertJsonPath('content.self.status', 1);
        // Types the admin turned off stay as the store had them (hidden, kept for when they come back).
        $this->assertContains('hourly', RentalTripTypes::providerSettings(\App\Models\Store::find($this->storeId))['self']['types']);
    }

    // 2. Admin pickup time (AP-023).

    public function test_admin_pickup_time_is_a_number_from_1_to_99_with_max_above_min(): void
    {
        $post = fn (array $times) => $this->asAdmin()->post(route('admin.rental.provider.update_settings', $this->storeId), $times + ['pickup_time_type' => 'min']);

        $post(['minimum_pickup_time' => 0, 'maximum_pickup_time' => 10])->assertSessionHasErrors('minimum_pickup_time');
        $post(['minimum_pickup_time' => -5, 'maximum_pickup_time' => 10])->assertSessionHasErrors('minimum_pickup_time');
        $post(['minimum_pickup_time' => 5, 'maximum_pickup_time' => 100])->assertSessionHasErrors('maximum_pickup_time');
        $post(['minimum_pickup_time' => 20, 'maximum_pickup_time' => 10])->assertSessionHasErrors('maximum_pickup_time');
        $post(['minimum_pickup_time' => 'ab', 'maximum_pickup_time' => 10])->assertSessionHasErrors('minimum_pickup_time');

        $post(['minimum_pickup_time' => 5, 'maximum_pickup_time' => 99])->assertSessionHasNoErrors();
        $this->assertSame('5-99 min', DB::table('stores')->where('id', $this->storeId)->value('delivery_time'));

        $this->asAdmin()->get(route('admin.rental.provider.details', [$this->storeId, 'settings']))->assertOk()
            ->assertSee('name="minimum_pickup_time"', false)->assertSee('max="99"', false);
    }

    // 3. Limits and the closed-store card (VP-018, VP-015).

    public function test_vendor_settings_drop_the_stale_note_and_explain_closing(): void
    {
        $this->asVendor()->get(route('vendor.business-settings.store-setup'))->assertOk()
            ->assertDontSee('trip booking will check these limits in a coming release')
            ->assertDontSee('To view all active zones on your landing page')
            ->assertSee('Customers can not book your vehicles until you open it again');
    }

    public function test_vehicle_details_expose_the_provider_trip_limits(): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_trip_limits_status' => 1, 'rental_min_duration_hours' => 2, 'rental_max_duration_hours' => 48,
            'rental_min_distance' => 5, 'rental_max_distance' => 300,
        ]);

        $limits = $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, [
            'moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json',
        ])->assertOk()->json('content.trip_limits');

        $this->assertSame(1, $limits['status']);
        $this->assertEquals([2, 48, 5, 300], [$limits['min_duration'], $limits['max_duration'], $limits['min_distance'], $limits['max_distance']]);
    }

    // 4. Dashboards (AP-002, AP-003, AP-004, VP-001, VP-002).

    /** The count on each trip status card for a zone, keyed by its link's status. */
    private function adminCards(int $zoneId): array
    {
        $html = $this->asAdmin()->get(route('admin.rental.dashboard', ['zone_id' => $zoneId]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('delivery_statistics');
        preg_match_all('/status=([a-z_]+)">.*?(?:mdb-kpi__value|mdb-status__count)">([\d,]+)</s', $html, $matches);

        return array_map(fn ($value) => (int) str_replace(',', '', $value), array_combine($matches[1], $matches[2]));
    }

    public function test_admin_cards_add_up_and_count_by_pickup_zone(): void
    {
        // Two zone ids no trip uses yet, so the counts are this test's own (Trips::statusCounts
        // also memoises per query for the whole process).
        $zone = (int) DB::table('zones')->max('id') + random_int(1000, 900000);
        $otherZone = $zone + 1;

        $this->trip(['trip_status' => 'confirmed', 'pickup_zone_id' => $zone]);
        $this->trip(['trip_status' => 'payment_failed', 'driven_by' => 'self', 'pickup_zone_id' => $zone]);
        // Picked up here, though the provider's zone is elsewhere: counted here.
        $this->trip(['trip_status' => 'pending', 'zone_id' => $otherZone, 'pickup_zone_id' => $zone]);
        // Provider here, picked up elsewhere: not counted here.
        $this->trip(['trip_status' => 'pending', 'zone_id' => $zone, 'pickup_zone_id' => $otherZone]);

        $cards = $this->adminCards($zone);
        $this->assertSame(['all' => 3, 'pending' => 1, 'confirmed' => 1, 'ongoing' => 0, 'completed' => 0, 'canceled' => 0, 'payment_failed' => 1], $cards);
        $this->assertSame($cards['all'], array_sum($cards) - $cards['all'], 'the status cards add up to Total trip');

        $type = $this->asAdmin()->get(route('admin.rental.dashboard-stats.trip_by_trip_type', ['zone_id' => $otherZone]), ['X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame(1, $type->assertOk()->json('totalCount'), 'the trip type card counts by pickup zone too');
        // A trip stored before the pickup zone was falls back to its zone.
        $this->trip(['trip_status' => 'completed', 'zone_id' => $otherZone + 1, 'pickup_zone_id' => null]);
        $this->assertSame(['all' => 1], array_intersect_key($this->adminCards($otherZone + 1), ['all' => 0]));

        $this->asAdmin()->get(route('admin.rental.dashboard'))->assertOk()->assertSee('Payment failed')->assertSee('Confirmed trip');
    }

    public function test_vendor_cards_include_payment_failed(): void
    {
        $this->trip(['trip_status' => 'payment_failed', 'driven_by' => 'self']);

        $html = $this->asVendor()->get(route('vendor.deliveryStatistics'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('delivery_statistics');
        $this->assertMatchesRegularExpression('/status=payment_failed".*?Payment failed.*?mdb-status__count">1<.*?Self driven<\/span>\s*<span class="mdb-status__split-value">1</s', $html);
    }

    private function earningTrip(string $drivenBy, float $amount, int $yearsAgo): void
    {
        $trip = $this->trip(['trip_status' => 'completed', 'driven_by' => $drivenBy, 'trip_amount' => $amount]);
        app(TripService::class)->ensureTransaction($trip->fresh(['provider.vendor']));
        DB::table('trip_transactions')->where('trip_id', $trip->id)->update(['created_at' => now()->subYears($yearsAgo)]);
    }

    public function test_all_time_earnings_have_one_point_per_year(): void
    {
        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            $this->markTestSkipped('Needs a super admin wallet.');
        }
        DB::table('stores')->where('id', $this->storeId)->update(['comission' => 10, 'store_business_model' => 'commission']);
        $year = now()->year;
        $overview = fn () => $this->asAdmin()->get(route('admin.rental.dashboard-stats.commission_overview', ['commission_overview' => 'all']),
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $grossBefore = (float) $overview()->json('grossEarning');

        $this->earningTrip('driver', 100, 2);
        $this->earningTrip('self', 40, 0);

        $admin = $overview();
        $labels = array_map('intval', $admin->json('labels'));
        $this->assertSame($year, end($labels));
        $this->assertSame(range($labels[0], $year), $labels, 'consecutive years up to this year');
        $this->assertContains($year - 2, $labels);
        $this->assertEqualsWithDelta($grossBefore + 140, (float) $admin->json('grossEarning'), 0.001);
        $this->assertEqualsWithDelta(array_sum(array_map('floatval', $admin->json('total_sell'))), (float) $admin->json('grossEarning'), 0.001);

        // The vendor's own chart: a year per point, from the year the provider was created.
        DB::table('stores')->where('id', $this->storeId)->update(['created_at' => now()->subYears(3)]);
        $vendor = $this->asVendor()->get(route('vendor.commissionOverview', ['commission_overview' => 'all']), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->assertSame([(string) ($year - 3), (string) ($year - 2), (string) ($year - 1), (string) $year], $vendor->json('labels'));
        preg_match('/data-series="([^"]+)"/', $vendor->json('view'), $match);
        $series = collect(json_decode(html_entity_decode($match[1]), true))->keyBy('name');
        $this->assertEqualsWithDelta(90.0, $series['Driver driven earnings']['data'][1], 0.001);
        $this->assertEqualsWithDelta(36.0, $series['Self driven earnings']['data'][3], 0.001);
        $this->assertEqualsWithDelta(126.0, (float) $vendor->json('grossEarning'), 0.001);

        // This year still means its twelve months.
        $this->assertCount(12, $this->asVendor()->get(route('vendor.commissionOverview', ['commission_overview' => 'this_year']),
            ['X-Requested-With' => 'XMLHttpRequest'])->json('labels'));
    }

    // 5. Permissions (AP-005, VP-020).

    public function test_admin_rental_dashboard_needs_the_dashboard_permission(): void
    {
        $employee = function (array $modules): Admin {
            $role = AdminRole::forceCreate(['name' => 'Role '.Str::random(5), 'modules' => json_encode($modules), 'status' => 1]);

            return Admin::forceCreate([
                'f_name' => 'Emp', 'l_name' => 'Loyee', 'email' => 'emp-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
                'role_id' => $role->id, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
            ]);
        };

        $without = $employee(['trip']);
        $this->asAdmin($without)->get(route('admin.rental.dashboard'))->assertRedirect();
        $this->asAdmin($without)->get(route('admin.rental.dashboard-stats.commission_overview'), ['X-Requested-With' => 'XMLHttpRequest'])->assertRedirect();
        $this->asAdmin($without)->get(route('admin.rental.dashboard-stats.trip_by_trip_type'), ['X-Requested-With' => 'XMLHttpRequest'])->assertRedirect();

        $with = $employee(['dashboard', 'trip']);
        $this->asAdmin($with)->get(route('admin.rental.dashboard'))->assertOk();
        $this->asAdmin($with)->get(route('admin.rental.dashboard-stats.commission_overview'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    }

    public function test_vendor_dashboard_stats_need_the_dashboard_permission(): void
    {
        $employee = function (array $modules): VendorEmployee {
            $role = EmployeeRole::forceCreate(['name' => 'Role '.Str::random(5), 'modules' => json_encode($modules), 'store_id' => $this->storeId, 'vendor_id' => $this->vendor->id]);
            $employee = VendorEmployee::forceCreate([
                'f_name' => 'Emp', 'l_name' => Str::random(4), 'email' => 'emp-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
                'password' => bcrypt('Secret#12345'), 'employee_role_id' => $role->id, 'vendor_id' => $this->vendor->id, 'store_id' => $this->storeId,
                'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
            ]);
            $employee->stores()->sync([$this->storeId]);

            return $employee;
        };
        $as = fn (VendorEmployee $employee) => $this->actingAs($employee, 'vendor_employee')
            ->withSession(['login_remember_token' => $employee->login_remember_token, 'vendor_store_id' => $this->storeId]);
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

        $without = $employee(['trip']);
        $as($without)->get(route('vendor.deliveryStatistics'), $ajax)->assertRedirect();
        $as($without)->get(route('vendor.commissionOverview'), $ajax)->assertRedirect();
        $as($without)->get(route('vendor.providerDashboard'))->assertRedirect(route('vendor.trip.list'));

        $with = $employee(['dashboard', 'trip']);
        $as($with)->get(route('vendor.deliveryStatistics'), $ajax)->assertOk();
        $as($with)->get(route('vendor.commissionOverview'), $ajax)->assertOk();

        // The rental role form offers the permission.
        $this->asVendor()->get(route('vendor.custom-role.list'))->assertOk()->assertSee('value="dashboard"', false);
        $this->asVendor()->get(route('vendor.custom-role.update-employee', EmployeeRole::where('vendor_id', $this->vendor->id)->latest('id')->value('id')))
            ->assertOk()->assertSee('value="dashboard"', false);
    }

    // 6. Cancellation reason list (AP-018, AP-020).

    public function test_cancel_reason_list_sorts_and_pages(): void
    {
        $tag = 'Zq'.Str::random(5);
        foreach (['B', 'C', 'A'] as $index => $letter) {
            DB::table('trip_cancel_reasons')->insert(['reason' => "{$tag} {$letter} reason", 'user_type' => 'customer', 'status' => $index % 2,
                'created_at' => now()->addSeconds($index), 'updated_at' => now()]);
        }
        $page = fn (array $query) => $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'rental-booking', 'search' => $tag] + $query))->assertOk();

        $page([])->assertSeeInOrder(["{$tag} A reason", "{$tag} C reason", "{$tag} B reason"]);
        $page(['sort' => 'reason', 'direction' => 'asc'])->assertSeeInOrder(["{$tag} A reason", "{$tag} B reason", "{$tag} C reason"]);
        $page(['sort' => 'reason', 'direction' => 'desc'])->assertSeeInOrder(["{$tag} C reason", "{$tag} B reason", "{$tag} A reason"])
            ->assertSee('direction=asc', false);
        // An unknown column keeps the default order.
        $page(['sort' => 'id; drop', 'direction' => 'asc'])->assertSeeInOrder(["{$tag} A reason", "{$tag} C reason", "{$tag} B reason"]);

        $page(['per_page' => 10])->assertSee('name="per_page"', false)->assertSee('Showing 1 to 3 of 3', false);
    }

    // 7. Customer overview (AP-065).

    public function test_customer_overview_counts_rental_trips_and_the_rental_tab_sums_completed_only(): void
    {
        $user = User::forceCreate(['f_name' => 'Kpi', 'l_name' => 'User', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'kpi-'.Str::random(6).'@example.com', 'password' => bcrypt('secret')]);
        $this->trip(['user_id' => $user->id, 'is_guest' => 0, 'trip_status' => 'completed', 'trip_amount' => 120]);
        $this->trip(['user_id' => $user->id, 'is_guest' => 0, 'trip_status' => 'canceled', 'trip_amount' => 75]);

        $this->asAdmin()->get(route('admin.users.customer.view', $user->id))->assertOk()->assertSee('Rental trips')
            ->assertSee(route('admin.users.customer.rental.view', ['module' => true, 'user_id' => $user->id]), false);

        $this->asAdmin()->get(route('admin.users.customer.rental.view', ['user_id' => $user->id, 'module' => true]))->assertOk()
            ->assertSee(Helpers::format_currency(120))->assertDontSee(Helpers::format_currency(195));
    }

    // Customer details layout: a long address list shows four with a toggle, and the list's store cell is a normal cell.
    public function test_customer_details_collapses_long_address_lists_and_keeps_table_cells_aligned(): void
    {
        $user = User::forceCreate(['f_name' => 'Many', 'l_name' => 'Addresses', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'addr-'.Str::random(6).'@example.com', 'password' => bcrypt('secret')]);
        foreach (range(1, 5) as $i) {
            DB::table('customer_addresses')->insert(['user_id' => $user->id, 'address_type' => 'home', 'address' => "Street {$i}",
                'contact_person_name' => 'Many', 'contact_person_number' => '1', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->trip(['user_id' => $user->id, 'is_guest' => 0, 'trip_status' => 'completed', 'trip_amount' => 10]);

        foreach ([route('admin.users.customer.view', $user->id), route('admin.users.customer.rental.view', ['user_id' => $user->id, 'module' => true])] as $url) {
            $html = $this->asAdmin()->get($url)->assertOk()->getContent();
            $this->assertSame(5, substr_count($html, 'class="cvw-address"'), $url.': every address is rendered');
            $this->assertSame(1, substr_count($html, 'cvw-address-extra d-none'), $url.': only the first four show');
            $this->assertStringContainsString('View all', $html, $url);
            $this->assertDoesNotMatchRegularExpression('/<tbody>.*<th>/s', $html, $url.': a body cell must not be a <th>');
        }
    }

    // 8 + 10. Document names and deletion (AP-012, AP-017).

    private function document(User $user, string $type, array $files): int
    {
        return DB::table('rental_customer_documents')->insertGetId([
            'user_id' => $user->id, 'type' => $type, 'number' => 'NO-'.$type, 'expiry_date' => now()->addYear()->toDateString(),
            'images' => json_encode(array_map(fn ($name) => ['name' => $name, 'type' => 'image'], $files)),
            'storage' => 'public', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_documents_use_one_name_everywhere(): void
    {
        Storage::fake('public');
        $user = User::forceCreate(['f_name' => 'Doc', 'l_name' => 'Name', 'phone' => '+88016'.random_int(10000000, 99999999),
            'email' => 'docname-'.Str::random(6).'@example.com', 'password' => bcrypt('secret')]);
        $this->document($user, 'driving_license', ['l.png']);
        $this->document($user, 'national_id', ['n.png']);

        $this->asAdmin()->get(route('admin.users.customer.rental.view', ['user_id' => $user->id, 'module' => true]))->assertOk()
            ->assertSee('NID number')->assertSee('License number')->assertSee('National ID')
            ->assertDontSee('National ID number')->assertDontSee('Driving license number')->assertDontSee('NID card');

        $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'rental-booking']))->assertOk()
            ->assertSee('Customer driving license')->assertDontSee('Customer driving license?');
    }

    public function test_deleting_a_customer_deletes_their_documents_and_files(): void
    {
        Storage::fake('public');
        Storage::fake('s3');
        $user = User::forceCreate(['f_name' => 'Gone', 'l_name' => 'User', 'phone' => '+88015'.random_int(10000000, 99999999),
            'email' => 'gone-'.Str::random(6).'@example.com', 'password' => bcrypt('secret')]);
        $keep = User::forceCreate(['f_name' => 'Stay', 'l_name' => 'User', 'phone' => '+88014'.random_int(10000000, 99999999),
            'email' => 'stay-'.Str::random(6).'@example.com', 'password' => bcrypt('secret')]);
        foreach (['front.png', 'back.png', 'other.png'] as $name) {
            Storage::disk('public')->put('rental-customer-document/'.$name, 'x');
        }
        $this->document($user, 'driving_license', ['front.png', 'back.png']);
        $this->document($keep, 'passport', ['other.png']);

        app(\App\Services\Customer\UserService::class)->removeAccount($user);

        $this->assertFalse(DB::table('rental_customer_documents')->where('user_id', $user->id)->exists());
        Storage::disk('public')->assertMissing('rental-customer-document/front.png');
        Storage::disk('public')->assertMissing('rental-customer-document/back.png');
        $this->assertTrue(DB::table('rental_customer_documents')->where('user_id', $keep->id)->exists());
        Storage::disk('public')->assertExists('rental-customer-document/other.png');
    }
}
