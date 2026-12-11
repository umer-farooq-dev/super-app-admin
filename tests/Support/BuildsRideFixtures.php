<?php

namespace Tests\Support;

use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideTransaction;
use Modules\RideShare\Entities\RiderVehicle;
use Modules\RideShare\Entities\UserLastLocation;

trait BuildsRideFixtures
{
    private ?User $fixtureCustomer = null;

    private ?DeliveryMan $fixtureDriver = null;

    protected function rideCustomer(): User
    {
        return $this->fixtureCustomer ??= User::query()->orderBy('id')->firstOrFail();
    }

    /**
     * A second customer who can actually book.
     *
     * This used to be "the lowest id that is not the first customer", which is a live row whose
     * state the test does not own. `createRideRequest()` refuses a customer who still has an
     * unfinished ride (`incompleteRide()`), so one leftover `pending` row against that particular
     * user turned every shared-ride test red at the second booking with `incomplete_ride_403` --
     * a failure in the fixture reading as a failure in the engine.
     *
     * Excluding the customers that guard would refuse makes the choice depend on the data the test
     * controls rather than on whatever the database happens to be holding.
     */
    protected function anotherCustomer(): User
    {
        return User::query()
            ->where('id', '!=', $this->rideCustomer()->id)
            ->whereNotIn('id', $this->customersWithAnUnfinishedRide())
            ->orderBy('id')
            ->firstOrFail();
    }

    /** The customers `incompleteRide()` would refuse a new booking to. */
    private function customersWithAnUnfinishedRide(): array
    {
        return RideRequest::query()
            ->whereNotNull('customer_id')
            ->where('type', RIDE_REQUEST)
            ->where(fn ($query) => $query
                ->whereNotIn('current_status', ['completed', 'cancelled'])
                ->orWhere(fn ($settled) => $settled
                    ->whereNotNull('driver_id')
                    ->where(fn ($who) => $who->where('cancelled_by', '!=', 'driver')->orWhereNull('cancelled_by'))
                    ->whereNotNull('ongoing_at')
                    ->whereIn('current_status', ['completed', 'cancelled'])
                    ->where('payment_status', 'unpaid')))
            ->distinct()
            ->pluck('customer_id')
            ->all();
    }

    protected function rideDriver(): DeliveryMan
    {
        return $this->fixtureDriver ??= DeliveryMan::withoutGlobalScopes()
            ->where('is_ride', 1)
            ->whereHas('rider_vehicle')
            ->orderBy('id')
            ->first()
            ?? DeliveryMan::withoutGlobalScopes()->where('is_ride', 1)->orderBy('id')->firstOrFail();
    }

    protected function anotherDriver(): DeliveryMan
    {
        return DeliveryMan::withoutGlobalScopes()
            ->where('is_ride', 1)
            ->where('id', '!=', $this->rideDriver()->id)
            ->orderBy('id')
            ->firstOrFail();
    }

    protected function rideZoneId(): int
    {
        return (int) DB::table('zones')->orderBy('id')->value('id');
    }

    protected function rideModuleId(): int
    {
        return (int) DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id');
    }

    protected function rideVehicleCategoryId(): int
    {
        return (int) (DB::table('ride_fares')->orderBy('id')->value('vehicle_category_id')
            ?: DB::table('d_m_vehicles')->where('is_ride', 1)->orderBy('id')->value('id'));
    }

    protected function rideFareZoneId(): int
    {
        return (int) (DB::table('ride_fares')->orderBy('id')->value('zone_id') ?: $this->rideZoneId());
    }

    protected function ride(array $overrides = []): RideRequest
    {
        return $this->makeRide($overrides);
    }

    protected function makeRide(array $overrides = []): RideRequest
    {
        $customer = $this->rideCustomer();
        $driver = $this->rideDriver();

        $trip = new RideRequest;

        $trip->forceFill($overrides + [
            'customer_id' => $customer->id,
            'driver_id' => $driver->id,
            'zone_id' => $this->rideFareZoneId(),
            'module_id' => $this->rideModuleId(),
            'vehicle_category_id' => $this->rideVehicleCategoryId(),
            'type' => 'ride_request',
            'current_status' => 'completed',
            'payment_status' => 'unpaid',
            'payment_method' => 'cash',
            'estimated_fare' => 500,
            'estimated_distance' => 10,
            'estimated_time' => 20,
            'actual_fare' => 500,
            'paid_fare' => 500,
            'actual_distance' => 10,
            'actual_time' => 20,
            'vat_tax' => 0,
            'admin_commission' => 50,
            'tips' => 0,
            'otp' => '1234',
            'encoded_polyline' => null,
            'pickup_coordinates' => new Point(23.8372, 90.3757),
            'pickup_address' => 'Fixture pickup',
            'destination_coordinates' => new Point(23.7771, 90.3804),
            'destination_address' => 'Fixture destination',
            'customer_request_coordinates' => new Point(23.8372, 90.3757),
            'start_coordinates' => new Point(23.8372, 90.3757),
            'drop_coordinates' => new Point(23.7771, 90.3804),
        ]);

        $trip->save();

        return $trip->refresh();
    }

    protected function rideWithLedger(array $tripOverrides = [], array $ledgerOverrides = []): RideRequest
    {
        $trip = $this->ride($tripOverrides);

        $this->rideLedger($trip, $ledgerOverrides);

        return $trip;
    }

    protected function rideLedger(RideRequest $trip, array $overrides = []): RideTransaction
    {
        $ledger = new RideTransaction;

        $ledger->forceFill($overrides + [
            'transaction_id' => 'fixture-'.$trip->id,
            'ride_request_id' => $trip->id,
            'driver_id' => $trip->driver_id,
            'customer_id' => $trip->customer_id,
            'zone_id' => $trip->zone_id,
            'module_id' => $trip->module_id ?: $this->rideModuleId(),
            'actual_fare' => $trip->actual_fare,
            'coupon_amount' => 0,
            'discount_amount' => $trip->discount_amount ?? 0,
            'cancellation_fee' => 0,
            'return_fee' => 0,
            'waiting_fee' => 0,
            'idle_fee' => 0,
            'delay_fee' => 0,
            'vat_tax' => $trip->vat_tax,
            'tips' => $trip->tips,
            'admin_commission' => $trip->admin_commission,
            'admin_earning' => $trip->admin_commission,
            'admin_expense' => 0,
            'driver_earning' => $trip->paid_fare - $trip->admin_commission,
            'total_ride_amount' => $trip->paid_fare,
            'payment_status' => $trip->payment_status,
        ]);

        $ledger->save();

        return $ledger;
    }

    protected function driverLocation(
        ?DeliveryMan $driver = null,
        float $latitude = 23.8372,
        float $longitude = 90.3757,
    ): UserLastLocation {
        $driver ??= $this->rideDriver();

        $location = UserLastLocation::query()
            ->where('user_id', $driver->id)
            ->where('type', 'rider')
            ->first() ?? new UserLastLocation;

        $location->forceFill([
            'user_id' => $driver->id,
            'type' => 'rider',
            'latitude' => $latitude,
            'longitude' => $longitude,
            'zone_id' => $this->rideFareZoneId(),
        ]);

        $location->save();

        return $location->refresh();
    }

    protected function collidingRider(): DeliveryMan
    {
        return DeliveryMan::withoutGlobalScopes()
            ->where('is_ride', 1)
            ->whereIn('id', DB::table('users')->select('id'))
            ->orderBy('id')
            ->firstOrFail();
    }

    protected function customerLocation(int $userId): UserLastLocation
    {
        $location = new UserLastLocation;

        $location->forceFill([
            'user_id' => $userId,
            'type' => 'customer',
            'latitude' => 23.8100,
            'longitude' => 90.4100,
            'zone_id' => $this->rideFareZoneId(),
        ]);

        $location->save();

        return $location->refresh();
    }

    protected function driverVehicle(?DeliveryMan $driver = null): ?RiderVehicle
    {
        return RiderVehicle::query()->where('rider_id', ($driver ?? $this->rideDriver())->id)->first();
    }

    protected function rideApiHeaders(): array
    {
        return [
            'zoneId' => (string) $this->rideFareZoneId(),
            'moduleId' => (string) $this->rideModuleId(),
        ];
    }

    protected function rideApiHeadersJsonZone(): array
    {
        return [
            'zoneId' => json_encode([$this->rideFareZoneId()]),
            'moduleId' => (string) $this->rideModuleId(),
            'Accept' => 'application/json',
        ];
    }

    protected function driverToken(?DeliveryMan $driver = null): string
    {
        $driver ??= $this->rideDriver();
        $token = 'ride-fixture-token-'.$driver->id;

        DB::table('delivery_men')->where('id', $driver->id)->update(['auth_token' => $token]);

        return $token;
    }
}
