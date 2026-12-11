<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\SharedRideMatchService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * The admin ride export is the list it exports.
 *
 * It used to select both legs of a shared ride while the list showed one, so a spreadsheet summed
 * every shared fare twice; and each money column read the carrier row alone, so the figures in the
 * file disagreed with the figures on the screen they came from.
 */
class SharedRideExportTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function corridor(float $from, float $to): string
    {
        $points = [];

        for ($i = 0; $i <= 20; $i++) {
            $points[] = [$from + ($to - $from) * $i / 20, 90.40];
        }

        return Polyline::encode($points);
    }

    private function sharedRide(): RideRequest
    {
        RideFare::query()
            ->where('zone_id', $this->rideFareZoneId())
            ->where('vehicle_category_id', $this->rideVehicleCategoryId())
            ->firstOrFail()
            ->forceFill([
                'is_active' => 1,
                'shared_base_fare_discount_percent' => 20,
                'shared_fare_per_km_discount_percent' => 20,
            ])->save();

        $carrier = $this->ride([
            'current_status' => ONGOING,
            'is_shareable' => 1,
            'ongoing_at' => now(),
            'encoded_polyline' => $this->corridor(23.75, 23.85),
            'pickup_coordinates' => new Point(23.75, 90.40),
            'destination_coordinates' => new Point(23.85, 90.40),
        ]);

        $joiner = $this->ride([
            'customer_id' => $this->anotherCustomer()->id,
            'current_status' => 'pending',
            'is_shareable' => 1,
            'driver_id' => null,
            'ongoing_at' => null,
            'encoded_polyline' => $this->corridor(23.78, 23.84),
            'pickup_coordinates' => new Point(23.78, 90.40),
            'destination_coordinates' => new Point(23.84, 90.40),
        ]);

        $this->assertTrue(app(SharedRideMatchService::class)->pair($carrier, $joiner));

        // Settled after pairing: the matcher will not pair a ride that has already finished.
        $carrier->fresh()->forceFill([
            'current_status' => COMPLETED, 'completed_at' => now(),
            'actual_fare' => 400, 'paid_fare' => 400, 'vat_tax' => 10,
        ])->save();

        $joiner->fresh()->forceFill([
            'current_status' => COMPLETED, 'completed_at' => now(),
            'actual_fare' => 250, 'paid_fare' => 250, 'vat_tax' => 5,
        ])->save();

        return $carrier->fresh();
    }

    private function export(): string
    {
        $admin = Admin::find(1);

        $response = $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->get(route('admin.ride-share.ride.export').'?file=csv');

        $response->assertOk();

        return $response->streamedContent();
    }

    public function test_a_shared_ride_is_one_row_with_both_passengers_and_the_journey_total(): void
    {
        $ride = $this->sharedRide()->load('sharedRides.customer');
        $joiner = $ride->shared_with;

        $csv = $this->export();

        // The id has to be matched in its Trip ID column, not anywhere in the file: CSV quotes every
        // value, and the joining leg's id legitimately appears again in the "Shared with" column.
        $tripIds = collect(explode("\n", $csv))
            ->map(fn ($line) => str_getcsv($line)[1] ?? null)
            ->filter()
            ->values();

        $this->assertTrue($tripIds->contains((string) $ride->getKey()),
            'the carrier leg is the row that represents the shared ride');
        $this->assertFalse($tripIds->contains((string) $joiner->getKey()),
            'the joining leg had a row of its own, so every shared fare was counted twice');

        foreach ([$ride->customer, $joiner->customer] as $passenger) {
            $this->assertStringContainsString($passenger->f_name, $csv,
                'one row for two passengers must still name both of them');
        }
    }

    public function test_the_money_columns_total_the_journey_like_the_list_does(): void
    {
        $ride = $this->sharedRide();

        $csv = $this->export();
        $row = collect(explode("\n", $csv))->first(fn ($line) => str_contains($line, '"'.$ride->getKey().'"'));

        $this->assertNotNull($row, 'the shared ride must appear in the file');

        $this->assertSame(650.0, $ride->sharedSum('actual_fare'),
            'the fixture is a 400 + 250 journey');
        $this->assertSame(15.0, $ride->sharedSum('vat_tax'));

        $this->assertStringContainsString('650', $row,
            'the row carries the journey total, not the carrier leg alone');
        $this->assertStringNotContainsString('400.00', $row,
            '400 is the carrier leg; exporting it put a number in the file the list never showed');
        $this->assertStringContainsString('15.00', $row, 'VAT is 10 + 5 across the legs');
    }

    /**
     * Columns O to R: the status pair, the passenger count and the partner leg.
     *
     * The two status columns went through `ucwords()` and never `translate()`, so a non-English
     * panel exported English; and a shared ride that is half settled reads `partially_paid`, which
     * `ucwords` alone printed with its underscore showing.
     */
    public function test_the_status_columns_are_translated_and_carry_no_underscores(): void
    {
        $ride = $this->sharedRide();
        $ride->forceFill(['payment_status' => PAID])->save();

        $this->assertSame('partially_paid', $ride->fresh()->combined_payment_status,
            'one leg paid of two is the state that exposed the underscore');

        $csv = $this->export();
        $row = collect(explode("\n", $csv))->first(fn ($line) => str_contains($line, '"'.$ride->getKey().'"'));

        $cells = str_getcsv($row);

        $this->assertSame(ucwords(translate('partially paid')), $cells[14],
            'the payment status column must read as words, not a column name');
        $this->assertStringNotContainsString('_', $cells[14]);
        $this->assertSame(ucwords(translate('completed')), $cells[15]);
        $this->assertSame('2', $cells[16], 'the passenger count');
        $this->assertSame((string) $ride->shared_with->getKey(), $cells[17], 'the partner leg');
    }

    public function test_an_ordinary_ride_still_exports_its_own_figures(): void
    {
        $ride = $this->ride(['current_status' => COMPLETED, 'actual_fare' => 300, 'paid_fare' => 300]);

        $this->assertSame(300.0, $ride->sharedSum('actual_fare'),
            'an unshared ride sums to itself, so the export is unchanged for it');

        $this->assertStringContainsString((string) $ride->getKey(), $this->export());
    }
}
