<?php

namespace Tests\Feature;

use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\TripExport;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Round 3 QA fixes: trip list column sorting (AP-042, AP-043, VP-010), the "N Drivers assigned"
 * label, customer order / trip counts on trip details (AP-049), driver assignment rules and copy
 * (AP-058), and who cancelled on the vendor trip details (VP-014).
 */
class RentalTripRound3FixTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Vendor $vendor;

    private int $customerId;

    /** @var array<string, int> */
    private array $trips = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1, 'auth_token' => Str::random(40)])->save();

        $this->customerId = DB::table('users')->insertGetId([
            'f_name' => 'Aaron', 'l_name' => 'Round3', 'email' => 'r3-'.Str::random(6).'@example.com',
            'phone' => '+8801666'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->trips['a'] = $this->trip(['trip_amount' => 300, 'trip_status' => 'completed', 'trip_type' => 'hourly',
            'created_at' => '2026-03-01 10:00:00', 'schedule_at' => '2026-03-25 10:00:00'], [1]);
        $this->trips['b'] = $this->trip(['trip_amount' => 100, 'trip_status' => 'pending', 'trip_type' => 'round_way',
            'user_id' => $this->customerId, 'is_guest' => 0,
            'created_at' => '2026-03-03 10:00:00', 'schedule_at' => '2026-03-05 10:00:00'], [2, 3]);
        $this->trips['c'] = $this->trip(['trip_amount' => 200, 'trip_status' => 'confirmed', 'trip_type' => 'day_wise',
            'created_at' => '2026-03-02 10:00:00', 'schedule_at' => '2026-03-15 10:00:00'], [2]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function trip(array $overrides, array $quantities): int
    {
        $id = DB::table('trips')->insertGetId($overrides + [
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'pickup_zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => 9100019, 'is_guest' => 1, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'scheduled' => 0,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(), 'checked' => 1,
            'user_info' => json_encode(['contact_person_name' => 'Guest', 'contact_person_number' => '1', 'contact_person_email' => 'g@x.y']),
        ]);

        foreach ($quantities as $quantity) {
            DB::table('trip_details')->insert([
                'trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => $quantity,
                'vehicle_details' => json_encode(['name' => 'Test sedan']), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    private function vendorHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    private function adminOrder(array $query): array
    {
        $trips = $this->actingAsRentalAdmin()
            ->get(route('admin.rental.trip.list', $query + ['status' => 'all', 'provider_ids' => [$this->storeId]]))
            ->assertOk()->viewData('trips');

        return collect($trips->items())->pluck('id')->all();
    }

    private function ids(string ...$keys): array
    {
        return array_map(fn ($key) => $this->trips[$key], $keys);
    }

    public function test_admin_list_sorts_by_whitelisted_columns_and_keeps_filters(): void
    {
        $this->assertSame($this->ids('b', 'c', 'a'), $this->adminOrder([]), 'default: newest booking first');
        $this->assertSame($this->ids('b', 'c', 'a'), $this->adminOrder(['sort' => 'trip_amount', 'direction' => 'asc']));
        $this->assertSame($this->ids('a', 'c', 'b'), $this->adminOrder(['sort' => 'trip_amount', 'direction' => 'desc']));
        $this->assertSame($this->ids('a', 'c', 'b'), $this->adminOrder(['sort' => 'created_at']));
        $this->assertSame($this->ids('b', 'c', 'a'), $this->adminOrder(['sort' => 'schedule_at']));
        $this->assertSame($this->ids('b', 'c', 'a'), $this->adminOrder(['sort' => 'trip_status']), 'status follows the trip flow');
        $this->assertSame($this->ids('b', 'c', 'a'), $this->adminOrder(['sort' => 'item_quantity', 'direction' => 'desc']));
        $this->assertSame($this->ids('a', 'b', 'c'), $this->adminOrder(['sort' => 'id', 'direction' => 'asc']));
        // Unknown column / injection attempt: ignored, default order.
        $this->assertSame($this->ids('b', 'c', 'a'), $this->adminOrder(['sort' => 'trip_amount; drop table trips', 'direction' => 'asc']));
        // Combined with a filter.
        $this->assertSame($this->ids('b', 'c'), $this->adminOrder(['sort' => 'trip_amount', 'tripStatus' => ['pending', 'confirmed']]));
        $this->assertSame($this->ids('b', 'a', 'c'), $this->adminOrder(['sort' => 'customer']), 'Aaron (customer) before Guest (guest contact name)');

        $response = $this->actingAsRentalAdmin()
            ->get(route('admin.rental.trip.list', ['status' => 'all', 'sort' => 'trip_amount', 'direction' => 'desc', 'provider_ids' => [$this->storeId]]))
            ->assertOk();
        $response->assertSee('tio-arrow-downward', false);
        // The filter sidebar and the search form carry the sort.
        $response->assertSee('name="sort" value="trip_amount"', false);
        $response->assertSee('name="direction" value="desc"', false);
        // Export link carries it too.
        $response->assertSee('sort=trip_amount', false);
    }

    public function test_per_page_combines_with_sort_and_is_whitelisted(): void
    {
        $page = fn (array $query) => $this->actingAsRentalAdmin()
            ->get(route('admin.rental.trip.list', $query + ['status' => 'all', 'provider_ids' => [$this->storeId]]))->assertOk()->viewData('trips');

        $this->assertSame(10, $page(['per_page' => 10])->perPage());
        $this->assertSame((int) config('default_pagination'), $page(['per_page' => 7])->perPage());

        $response = $this->actingAsRentalAdmin()
            ->get(route('admin.rental.trip.list', ['status' => 'all', 'per_page' => 20, 'sort' => 'trip_amount', 'provider_ids' => [$this->storeId]]))->assertOk();
        // The page-size form keeps the sort and filters; the filter sidebar keeps the page size.
        $response->assertSee('name="per_page"', false)->assertSee('name="provider_ids[]" value="'.$this->storeId.'"', false)
            ->assertSee('name="per_page" value="20"', false);

        $vendor = $this->asVendor()->get(route('vendor.trip.list', ['status' => 'all', 'per_page' => 50]))->assertOk();
        $this->assertSame(50, $vendor->viewData('trips')->perPage());
    }

    public function test_exports_follow_the_list_sort(): void
    {
        $query = ['status' => 'all', 'provider_ids' => [$this->storeId], 'sort' => 'item_quantity', 'direction' => 'desc'];

        Excel::fake();
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.export', $query + ['type' => 'excel']));
        Excel::assertDownloaded('trips_'.now()->format('Y-m-d').'.xlsx', function (TripExport $export) {
            return collect($export->view()->getData()['data']['data'])->pluck('id')->all() === $this->ids('b', 'c', 'a');
        });

        Excel::fake();
        $this->asVendor()->get(route('vendor.trip.export', ['status' => 'all', 'sort' => 'trip_amount', 'direction' => 'asc', 'type' => 'excel']));
        Excel::assertDownloaded('trips_'.now()->format('Y-m-d').'.xlsx', function (TripExport $export) {
            $ids = collect($export->view()->getData()['data']['data'])->pluck('id')->all();

            return array_values(array_intersect($ids, $this->ids('a', 'b', 'c'))) === $this->ids('b', 'c', 'a');
        });
    }

    public function test_vendor_list_sorts_and_ignores_the_vendor_column(): void
    {
        $order = fn (array $query) => array_values(array_intersect(
            collect($this->asVendor()->get(route('vendor.trip.list', $query + ['status' => 'all']))->assertOk()->viewData('trips')->items())->pluck('id')->all(),
            $this->ids('a', 'b', 'c')
        ));

        $this->assertSame($this->ids('b', 'c', 'a'), $order(['sort' => 'trip_amount']));
        $this->assertSame($this->ids('a', 'c', 'b'), $order(['sort' => 'trip_amount', 'direction' => 'desc']));
        $this->assertSame($this->ids('c', 'b'), $order(['sort' => 'trip_amount', 'direction' => 'desc', 'tripStatus' => ['pending', 'confirmed']]));
        $this->assertSame($this->ids('b', 'c', 'a'), $order(['sort' => 'provider', 'direction' => 'desc']), 'no vendor sort for a vendor: default order');

        $this->asVendor()->get(route('vendor.trip.list', ['status' => 'all', 'sort' => 'schedule_at']))->assertOk()
            ->assertSee('tio-arrow-upward fs-12', false)
            ->assertSee('name="sort" value="schedule_at"', false);
    }

    public function test_driver_column_says_how_many_drivers_are_assigned(): void
    {
        $trip = $this->trips['c'];
        foreach ([1, 2] as $n) {
            $driver = DB::table('vehicle_drivers')->insertGetId(['provider_id' => $this->storeId, 'vendor_id' => DB::table('stores')->where('id', $this->storeId)->value('vendor_id'), 'zone_id' => DB::table('stores')->where('id', $this->storeId)->value('zone_id'), 'first_name' => 'Drv'.$n, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('trip_vehicle_details')->insert(['trip_id' => $trip, 'vehicle_id' => $this->vehicleId, 'vehicle_driver_id' => $driver, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.list', ['status' => 'all', 'provider_ids' => [$this->storeId]]))
            ->assertOk()->assertSee('2 '.translate('messages.Drivers assigned'));
        $this->asVendor()->get(route('vendor.trip.list', ['status' => 'all']))
            ->assertOk()->assertSee('2 '.translate('messages.Drivers assigned'));
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip))->assertOk()
            ->assertSee(translate('messages.Drivers assigned'));
    }

    public function test_details_customer_card_shows_order_and_trip_counts(): void
    {
        $trip = $this->trips['b'];

        $admin = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip))->assertOk();
        $customer = $admin->viewData('trip')->customer;
        $this->assertSame(1, (int) $customer->trips_count);
        $this->assertSame(0, (int) $customer->orders_count);
        $admin->assertSee(translate('messages.Orders'))->assertSee(translate('messages.Trip'));

        $this->asVendor()->get(route('vendor.trip.details', $trip))->assertOk()
            ->assertSee(translate('messages.Orders'));
    }

    public function test_driver_assignment_lists_and_accepts_only_active_drivers(): void
    {
        $trip = $this->trips['c'];
        $row = DB::table('trip_vehicle_details')->insertGetId(['trip_id' => $trip, 'vehicle_id' => $this->vehicleId,
            'vehicle_identity_id' => DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->value('id'),
            'created_at' => now(), 'updated_at' => now()]);
        $row2 = DB::table('trip_vehicle_details')->insertGetId(['trip_id' => $trip, 'vehicle_id' => $this->vehicleId, 'created_at' => now(), 'updated_at' => now()]);
        $active = DB::table('vehicle_drivers')->insertGetId(['provider_id' => $this->storeId, 'vendor_id' => DB::table('stores')->where('id', $this->storeId)->value('vendor_id'), 'zone_id' => DB::table('stores')->where('id', $this->storeId)->value('zone_id'), 'first_name' => 'Activezq', 'last_name' => 'Drv', 'phone' => '1', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $inactive = DB::table('vehicle_drivers')->insertGetId(['provider_id' => $this->storeId, 'vendor_id' => DB::table('stores')->where('id', $this->storeId)->value('vendor_id'), 'zone_id' => DB::table('stores')->where('id', $this->storeId)->value('zone_id'), 'first_name' => 'Sleepyzq', 'last_name' => 'Drv', 'phone' => '2', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        // The modal lists the active driver only, with the right placeholder and singular copy.
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip))->assertOk()
            ->assertSee('Activezq')->assertDontSee('Sleepyzq')
            ->assertDontSee(translate('Select vendors'))
            ->assertSee(translate('messages.vehicles need a driver'));
        $this->asVendor()->get(route('vendor.trip.details', $trip))->assertOk()
            ->assertSee('Activezq')->assertDontSee('Sleepyzq');

        // Server side: inactive refused in admin, vendor panel and vendor API.
        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.driver'), ['trip_id' => $trip, 'driver_ids' => [$row => $inactive]])->assertRedirect();
        $this->assertNull(DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));
        $this->asVendor()->post(route('vendor.trip.assign.driver'), ['trip_id' => $trip, 'driver_ids' => [$row => $inactive]])->assertRedirect();
        $this->assertNull(DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));
        $this->putJson('/api/v1/rental/vendor/trip/assign-driver', ['trip_id' => $trip, 'driver_ids' => json_encode([$row => $inactive])], $this->vendorHeaders())
            ->assertStatus(403);
        $this->assertNull(DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));

        // One driver on two vehicles of the trip: refused.
        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.driver'), ['trip_id' => $trip, 'driver_ids' => [$row => $active, $row2 => $active]])->assertRedirect();
        $this->assertNull(DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));

        // Active: accepted.
        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.driver'), ['trip_id' => $trip, 'driver_ids' => [$row => $active]])->assertRedirect();
        $this->assertSame($active, (int) DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));

        // A driver switched off after assignment can be kept on the same row (re-saving the modal), and stays listed for it.
        DB::table('vehicle_drivers')->where('id', $active)->update(['status' => 0]);
        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.driver'), ['trip_id' => $trip, 'driver_ids' => [$row => $active]])
            ->assertSessionHasNoErrors();
        $this->assertSame($active, (int) DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip))->assertOk()
            ->assertSee('1 '.translate('messages.Driver assigned'));
    }

    public function test_vendor_details_show_who_cancelled_and_why(): void
    {
        $byCustomer = $this->trip(['trip_status' => 'canceled', 'canceled_by' => 'user', 'cancellation_reason' => 'Incorrect Or Incomplete Address',
            'cancellation_note' => 'Wrong pin'], [1]);
        $byAdmin = $this->trip(['trip_status' => 'canceled', 'canceled_by' => 'admin'], [1]);

        $this->asVendor()->get(route('vendor.trip.details', $byCustomer))->assertOk()
            ->assertSee(translate('Canceled by'))->assertSee(translate('customer'))
            ->assertSee('Incorrect Or Incomplete Address')->assertSee('Wrong pin')
            ->assertDontSee('data-target="#tripDenyModal"', false);

        $this->asVendor()->get(route('vendor.trip.details', $byAdmin))->assertOk()
            ->assertSee(translate('Canceled by'))->assertSee(translate('admin'));

        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $byAdmin))->assertOk()
            ->assertSee(translate('Canceled by'));
    }
}
