<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Console\SeedDemoTrips;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The dev-only demo trips command: every flow, type and status, transactions for completed trips,
 * the panels open with them, and --remove takes everything back out.
 */
class RentalDemoTripsCommandTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        // A second vehicle, so models come back in collections and lazy loading is checked.
        $row = (array) DB::table('vehicles')->where('id', $this->vehicleId)->first();
        unset($row['id']);
        DB::table('vehicles')->insert(['slug' => $row['slug'].'-2'] + $row);
        // As on a dev machine: lazy loading throws.
        \Illuminate\Database\Eloquent\Model::preventLazyLoading(true);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    public function test_it_seeds_every_kind_of_trip_and_removes_them(): void
    {
        $this->artisan('rental:demo-trips', ['--count' => 120, '--provider' => $this->storeId])->assertSuccessful();

        // Scoped to the fixture provider: the dev database may already hold demo trips of its own.
        $trips = DB::table('trips')->where('trip_note', SeedDemoTrips::DEMO_NOTE)->where('provider_id', $this->storeId)->get();
        $this->assertCount(120, $trips);
        $this->assertEqualsCanonicalizing(['driver', 'self'], $trips->pluck('driven_by')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(RentalTripTypes::DRIVER_TYPES, $trips->where('driven_by', 'driver')->pluck('trip_type')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(RentalTripTypes::SELF_TYPES, $trips->where('driven_by', 'self')->pluck('trip_type')->unique()->values()->all());
        $this->assertEqualsCanonicalizing(['pending', 'confirmed', 'ongoing', 'completed', 'canceled'], $trips->pluck('trip_status')->unique()->values()->all());
        $this->assertSame($trips->where('trip_status', 'completed')->count(),
            DB::table('trip_transactions')->whereIn('trip_id', $trips->pluck('id'))->count());
        $this->assertSame($trips->count(), DB::table('trip_details')->whereIn('trip_id', $trips->pluck('id'))->count());

        // The panels render with the demo data.
        $admin = Admin::forceCreate(['f_name' => 'Demo', 'l_name' => 'Admin', 'email' => 'demo-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20)]);
        $asAdmin = fn () => $this->actingAs($admin, 'admin')->withSession(['current_module' => $this->moduleId, 'login_remember_token' => $admin->login_remember_token]);
        $asAdmin()->get(route('admin.rental.dashboard'))->assertOk();
        $asAdmin()->get(route('admin.rental.trip.list', ['status' => 'all']))->assertOk();
        foreach (['completed', 'canceled', 'ongoing'] as $status) {
            $id = $trips->firstWhere('trip_status', $status)->id;
            $asAdmin()->get(route('admin.rental.trip.details', $id))->assertOk();
        }
        $self = $trips->where('driven_by', 'self')->firstWhere('trip_status', 'completed');
        if ($self) {
            $asAdmin()->get(route('admin.rental.trip.details', $self->id))->assertOk();
        }
        $asAdmin()->get(route('admin.transactions.rental.report.trip-report', ['filter' => 'all_time']))->assertOk();

        $this->artisan('rental:demo-trips', ['--remove' => true])->assertSuccessful();
        $this->assertSame(0, DB::table('trips')->where('trip_note', SeedDemoTrips::DEMO_NOTE)->count());
        $this->assertSame(0, DB::table('trip_transactions')->whereIn('trip_id', $trips->pluck('id'))->count());
    }
}
