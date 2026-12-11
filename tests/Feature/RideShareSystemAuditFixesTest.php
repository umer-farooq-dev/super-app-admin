<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RiderVehicle;
use Modules\RideShare\Services\Ride\RideRequestService;
use Modules\RideShare\Services\Vehicle\VehicleService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideShareSystemAuditFixesTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function vehicleWithOwner(): RiderVehicle
    {
        return RiderVehicle::whereNotNull('rider_id')
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('delivery_men')
                ->whereColumn('delivery_men.id', 'rider_vehicles.rider_id'))
            ->firstOrFail();
    }

    public function test_a_driver_cannot_update_another_drivers_vehicle(): void
    {
        $vehicle = $this->vehicleWithOwner();
        $intruder = DeliveryMan::withoutGlobalScopes()
            ->where('is_ride', 1)->where('id', '!=', $vehicle->rider_id)->firstOrFail();

        $this->actingAs($intruder, 'delivery_men');

        $this->assertNull(app(VehicleService::class)->updateByDriver($vehicle->id, $this->payloadFrom($vehicle) + ['licence_plate_number' => 'STOLEN-1']),
            'the plate, VIN, documents and active flag of any driver were writable by any other driver');

        $this->assertNotSame('STOLEN-1', $vehicle->refresh()->licence_plate_number);
    }

    public function test_a_driver_can_still_update_their_own_vehicle(): void
    {
        $vehicle = $this->vehicleWithOwner();
        $owner = DeliveryMan::withoutGlobalScopes()->findOrFail($vehicle->rider_id);

        $this->actingAs($owner, 'delivery_men');

        $updated = app(VehicleService::class)->updateByDriver($vehicle->id, $this->payloadFrom($vehicle));

        $this->assertNotNull($updated, 'the scoping must not lock the owner out of their own vehicle');
        $this->assertSame('OWNER-OK', $updated->refresh()->licence_plate_number);
    }

    private function payloadFrom(RiderVehicle $vehicle): array
    {
        return [
            'translations' => json_encode([['value' => $vehicle->name ?: 'Model']]),
            'brand_id' => $vehicle->brand_id,
            'model_id' => $vehicle->model_id,
            'category_id' => $vehicle->category_id,
            'licence_plate_number' => 'OWNER-OK',
            'licence_expire_date' => $vehicle->licence_expire_date,
            'vin_number' => $vehicle->vin_number,
            'transmission' => $vehicle->transmission,
            'fuel_type' => $vehicle->fuel_type,
            'ownership' => $vehicle->ownership,
        ];
    }

    public function test_the_participant_guard_refuses_an_actor_type_it_does_not_understand(): void
    {
        $trip = $this->ride();

        $this->expectException(InvalidArgumentException::class);

        app(RideRequestService::class)->findForParticipant($trip->id, [
            'user_id' => 999999,
            'type' => 'deliveryman',
        ]);
    }

    public function test_the_participant_guard_accepts_the_driver_spelling_too(): void
    {
        $trip = $this->ride();
        $service = app(RideRequestService::class);

        foreach (['rider', 'driver'] as $spelling) {
            $this->assertNotNull(
                $service->findForParticipant($trip->id, ['user_id' => $trip->driver_id, 'type' => $spelling]),
                "'{$spelling}' must scope to driver_id, not fall through unconstrained"
            );
            $this->assertNull(
                $service->findForParticipant($trip->id, ['user_id' => 999999, 'type' => $spelling])
            );
        }
    }

    public function test_the_ledger_is_indexed_on_the_columns_it_is_queried_by(): void
    {
        $indexed = collect(DB::select('show index from ride_transactions'))->pluck('Column_name')->unique();

        foreach (['ride_request_id', 'driver_id', 'customer_id'] as $column) {
            $this->assertTrue($indexed->contains($column),
                "every earning report filters on {$column} and would scan the whole ledger without an index");
        }
    }
}
