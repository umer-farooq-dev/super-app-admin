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
 * QA fixes for the admin and vendor trip lists and their exports (AP-042…AP-045, VP-010): the
 * shared filter builder, the new filters, search, the item quantity column and export parity.
 */
class RentalTripListFixTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Vendor $vendor;

    private int $otherStoreId;

    private int $customerId;

    /** @var array<string, int> */
    private array $trips = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();

        $this->otherStoreId = DB::table('stores')->insertGetId([
            'name' => 'Cityride Zqx Rental', 'phone' => '01799887766', 'vendor_id' => $this->vendor->id,
            'zone_id' => $this->zoneId, 'module_id' => $this->moduleId, 'status' => 1, 'active' => 1,
            'store_business_model' => 'commission', 'latitude' => $this->lat, 'longitude' => $this->lng,
            'minimum_order' => 0, 'tax' => 0, 'approval_status' => 'approved', 'delivery_time' => '10-20 min',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->customerId = DB::table('users')->insertGetId([
            'f_name' => 'Qwyzzle', 'l_name' => 'Customer', 'email' => 'qwyzzle-'.Str::random(5).'@example.com',
            'phone' => '+8801555'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // own store: A driver hourly pending unpaid instant (qty 1+2), B driver round_way confirmed
        // paid scheduled (qty 3), C self hourly completed paid instant; other store: D driver day_wise.
        $this->trips['a'] = $this->trip(['trip_status' => 'pending', 'payment_status' => 'unpaid', 'user_id' => $this->customerId, 'is_guest' => 0,
            'created_at' => '2026-03-01 10:00:00', 'schedule_at' => '2026-03-05 10:00:00'], [1, 2]);
        $this->trips['b'] = $this->trip(['trip_type' => 'round_way', 'trip_status' => 'confirmed', 'scheduled' => 1,
            'created_at' => '2026-03-10 10:00:00', 'schedule_at' => '2026-03-20 10:00:00'], [3]);
        $this->trips['c'] = $this->trip(['driven_by' => 'self', 'trip_status' => 'completed',
            'created_at' => '2026-03-15 10:00:00', 'schedule_at' => '2026-03-15 12:00:00'], [1]);
        $this->trips['d'] = $this->trip(['provider_id' => $this->otherStoreId, 'trip_type' => 'day_wise', 'payment_status' => 'partially_paid',
            'created_at' => '2026-04-01 10:00:00', 'schedule_at' => '2026-04-02 10:00:00'], [1]);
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
            'user_id' => 9100009, 'is_guest' => 1, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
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

    /** Admin list ids, always narrowed to this test's two stores (the DB is shared). */
    private function adminIds(array $query = []): array
    {
        $query += ['status' => 'all', 'provider_ids' => [$this->storeId, $this->otherStoreId]];
        $trips = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.list', $query))->assertOk()->viewData('trips');

        return collect($trips->items())->pluck('id')->sort()->values()->all();
    }

    private function vendorIds(array $query = []): array
    {
        $trips = $this->asVendor()->get(route('vendor.trip.list', $query + ['status' => 'all']))->assertOk()->viewData('trips');

        return collect($trips->items())->pluck('id')->sort()->values()->all();
    }

    private function ids(string ...$keys): array
    {
        return collect($keys)->map(fn ($key) => $this->trips[$key])->sort()->values()->all();
    }

    public function test_admin_filters_alone_and_combined(): void
    {
        $this->assertSame($this->ids('a', 'b', 'c', 'd'), $this->adminIds());
        $this->assertSame($this->ids('b'), $this->adminIds(['trip_type' => 'round_way']));
        $this->assertSame($this->ids('b', 'c'), $this->adminIds(['payment_status' => 'paid']));
        $this->assertSame($this->ids('a', 'd'), $this->adminIds(['payment_status' => 'unpaid']), 'partially paid counts as unpaid');
        $this->assertSame($this->ids('b'), $this->adminIds(['booking_type' => 'scheduled']));
        $this->assertSame($this->ids('a', 'c', 'd'), $this->adminIds(['booking_type' => 'instant']));
        $this->assertSame($this->ids('b', 'c'), $this->adminIds(['from_date' => '2026-03-10', 'to_date' => '2026-03-31']));
        $this->assertSame($this->ids('c', 'b'), $this->adminIds(['schedule_from' => '2026-03-15', 'schedule_to' => '2026-03-20']));
        $this->assertSame($this->ids('d'), $this->adminIds(['provider_ids' => [$this->otherStoreId]]));
        $this->assertSame($this->ids('a', 'b', 'c', 'd'), $this->adminIds(['zone_ids' => [$this->zoneId]]));
        $this->assertSame($this->ids('a', 'b', 'c', 'd'), $this->adminIds(['vehicle_ids' => [$this->vehicleId]]));
        $this->assertSame($this->ids('b'), $this->adminIds(['status' => 'confirmed']));

        // Combined.
        $this->assertSame($this->ids('c'), $this->adminIds(['driven_by' => 'self', 'payment_status' => 'paid', 'booking_type' => 'instant', 'trip_type' => 'hourly']));
        $this->assertSame($this->ids('a'), $this->adminIds(['driven_by' => 'driver', 'trip_type' => 'hourly', 'payment_status' => 'unpaid', 'schedule_from' => '2026-03-01']));
        // Self-driven is never one way / round way: the pair is kept and matches no trip (an empty list).
        $this->assertSame([], $this->adminIds(['driven_by' => 'self', 'trip_type' => 'round_way']));
    }

    public function test_admin_filters_by_vehicle_ids(): void
    {
        $otherVehicleId = DB::table('vehicles')->insertGetId([
            'name' => 'Other van', 'provider_id' => $this->otherStoreId, 'zone_id' => $this->zoneId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->where('trip_id', $this->trips['d'])->update(['vehicle_id' => $otherVehicleId]);

        $this->assertSame($this->ids('d'), $this->adminIds(['vehicle_ids' => [$otherVehicleId]]));
        $this->assertSame($this->ids('a', 'b', 'c'), $this->adminIds(['vehicle_ids' => [$this->vehicleId]]));
        $this->assertSame($this->ids('a', 'b', 'c', 'd'), $this->adminIds(['vehicle_ids' => [$this->vehicleId, $otherVehicleId]]));
    }

    public function test_admin_vehicle_picker_narrows_by_zone_and_provider(): void
    {
        $otherVehicleId = DB::table('vehicles')->insertGetId([
            'name' => 'Qwyzzle van', 'provider_id' => $this->otherStoreId, 'zone_id' => $this->zoneId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['name' => 'Qwyzzle sedan']);

        $all = $this->actingAsRentalAdmin()
            ->getJson(route('admin.rental.provider.vehicle.get-vehicles', ['q' => 'Qwyzzle']))
            ->assertOk()->json();
        $this->assertSame([$this->vehicleId, $otherVehicleId], collect($all)->pluck('id')->sort()->values()->all());

        $scoped = $this->actingAsRentalAdmin()
            ->getJson(route('admin.rental.provider.vehicle.get-vehicles', ['q' => 'Qwyzzle', 'provider_ids' => [$this->otherStoreId]]))
            ->assertOk()->json();
        $this->assertSame([$otherVehicleId], collect($scoped)->pluck('id')->all());
    }

    public function test_admin_invalid_date_range_is_rejected_with_a_toast(): void
    {
        $response = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.list', [
            'status' => 'all', 'provider_ids' => [$this->storeId, $this->otherStoreId], 'from_date' => '2026-03-31', 'to_date' => '2026-03-01',
        ]))->assertOk();

        $this->assertCount(0, $response->viewData('trips')->items(), 'an inverted range matches no trip');
        $this->assertNotEmpty(session('toastr::messages'));
        $this->assertSame('2026-03-31', $response->viewData('filters')['from_date']);

        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.export', ['type' => 'excel', 'schedule_from' => '2026-03-31', 'schedule_to' => '2026-03-01']))
            ->assertRedirect();
    }

    public function test_admin_search_covers_vendor_name_phone_and_customer(): void
    {
        $this->assertSame($this->ids('d'), $this->adminIds(['search' => 'Cityride Zqx']));
        $this->assertSame($this->ids('d'), $this->adminIds(['search' => '01799887766']));
        $phone = DB::table('users')->where('id', $this->customerId)->value('phone');
        $this->assertSame($this->ids('a'), $this->adminIds(['search' => substr($phone, -6)]));
        $this->assertSame($this->ids('a'), $this->adminIds(['search' => 'Qwyzzle Customer']));
        $this->assertSame($this->ids('b'), $this->adminIds(['search' => (string) $this->trips['b'], 'trip_type' => 'round_way']));
    }

    public function test_admin_export_rows_equal_list_rows_and_name_has_the_date(): void
    {
        $query = ['status' => 'all', 'provider_ids' => [$this->storeId, $this->otherStoreId], 'payment_status' => 'paid', 'zone_ids' => [$this->zoneId], 'search' => 'Test'];
        DB::table('stores')->where('id', $this->storeId)->update(['name' => 'Test rental provider']);
        $listIds = $this->adminIds($query);
        $this->assertSame($this->ids('b', 'c'), $listIds);

        Excel::fake();
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.export', $query + ['type' => 'excel']));

        Excel::assertDownloaded('trips_'.now()->format('Y-m-d').'.xlsx', function (TripExport $export) use ($listIds) {
            $rows = collect($export->view()->getData()['data']['data'])->pluck('id')->sort()->values()->all();

            return $rows === $listIds;
        });

        // The provider details page exports through provider_id.
        Excel::fake();
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.export', ['type' => 'csv', 'provider_id' => $this->otherStoreId]));
        Excel::assertDownloaded('cityride_zqx_rental_trips_'.now()->format('Y-m-d').'.csv', function (TripExport $export) {
            return collect($export->view()->getData()['data']['data'])->pluck('id')->all() === [$this->trips['d']];
        });
    }

    public function test_admin_list_columns_quantity_self_driver_and_confirmed_badge(): void
    {
        $response = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.list', ['status' => 'all', 'provider_ids' => [$this->storeId]]))->assertOk();

        $byId = collect($response->viewData('trips')->items())->keyBy('id');
        $this->assertSame(3, (int) $byId[$this->trips['a']]->item_quantity);
        $this->assertSame(3, (int) $byId[$this->trips['b']]->item_quantity);

        $html = $response->getContent();
        $this->assertStringContainsString(translate('messages.Item quantity'), $html);
        $this->assertStringContainsString('badge badge-soft-primary', $html, 'confirmed is not styled as pending');
        $this->assertMatchesRegularExpression('/<div class="text-muted">-<\/div>/', $html, 'self-driven trips show "-" for the driver');
        $this->assertStringContainsString('name="trip_type"', $html);
        $this->assertStringContainsString('name="schedule_from"', $html);
    }

    public function test_vendor_filters_are_scoped_and_render(): void
    {
        $this->assertSame($this->ids('a', 'b', 'c'), $this->vendorIds(), 'the other store\'s trip never shows');
        $this->assertSame($this->ids('b'), $this->vendorIds(['trip_type' => 'round_way']));
        $this->assertSame($this->ids('a'), $this->vendorIds(['payment_status' => 'unpaid']));
        $this->assertSame($this->ids('b'), $this->vendorIds(['booking_type' => 'scheduled']));
        $this->assertSame($this->ids('a', 'c'), $this->vendorIds(['status' => 'instant']));
        $this->assertSame($this->ids('c'), $this->vendorIds(['from_date' => '2026-03-11', 'to_date' => '2026-03-31', 'payment_status' => 'paid']));
        $this->assertSame($this->ids('b'), $this->vendorIds(['schedule_from' => '2026-03-16']));
        $this->assertSame([], $this->vendorIds(['provider_ids' => [$this->otherStoreId], 'trip_type' => 'day_wise']), 'admin-only filters cannot widen the scope');
        $phone = DB::table('users')->where('id', $this->customerId)->value('phone');
        $this->assertSame($this->ids('a'), $this->vendorIds(['search' => $phone]));

        $html = $this->asVendor()->get(route('vendor.trip.list', ['status' => 'all']))->assertOk()->getContent();
        $this->assertStringContainsString('datatableFilterSidebar', $html);
        $this->assertStringContainsString(translate('messages.Item quantity'), $html);

        $response = $this->asVendor()->get(route('vendor.trip.list', ['status' => 'all', 'from_date' => '2026-03-31', 'to_date' => '2026-03-01']))->assertOk();
        $this->assertCount(0, $response->viewData('trips')->items(), 'an inverted range matches no trip');
        $this->assertNotEmpty(session('toastr::messages'));
    }

    public function test_vendor_export_matches_the_list_including_the_instant_tab(): void
    {
        foreach ([['status' => 'instant'], ['status' => 'all', 'trip_type' => 'hourly', 'payment_status' => 'paid'], ['status' => 'scheduled']] as $query) {
            $listIds = $this->vendorIds($query);

            Excel::fake();
            $this->asVendor()->get(route('vendor.trip.export', $query + ['type' => 'excel']));
            Excel::assertDownloaded('trips_'.now()->format('Y-m-d').'.xlsx', function (TripExport $export) use ($listIds) {
                return collect($export->view()->getData()['data']['data'])->pluck('id')->sort()->values()->all() === $listIds;
            });
        }

        $this->assertSame($this->ids('a', 'c'), $this->vendorIds(['status' => 'instant']));
    }

    public function test_export_view_renders_new_columns(): void
    {
        Excel::fake();
        $this->asVendor()->get(route('vendor.trip.export', ['status' => 'all', 'type' => 'excel']));
        Excel::assertDownloaded('trips_'.now()->format('Y-m-d').'.xlsx', function (TripExport $export) {
            $html = $export->view()->render();

            return str_contains($html, '<td>'.$this->trips['a'].'</td>') && str_contains($html, '<td>3</td>');
        });
    }
}
