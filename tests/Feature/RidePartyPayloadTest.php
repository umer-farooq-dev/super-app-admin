<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Http\Resources\User\CustomerResource;
use Modules\RideShare\Http\Resources\User\DriverResource;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RidePartyPayloadTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private const DRIVER_PRIVATE = [
        'email', 'identification_number', 'identification_type', 'identification_image',
        'old_identification_image', 'other_documents', 'date_of_birth', 'fcm_token', 'remember_token',
    ];

    private const DRIVER_EARNINGS = [
        'trip_income', 'total_commission', 'total_earning', 'total_tips',
        'paid_amount', 'level_up_reward_amount',
    ];

    private function trip(): RideRequest
    {
        return $this->ride();
    }

    public function test_a_passenger_does_not_receive_the_drivers_documents_or_push_token(): void
    {
        $trip = $this->trip();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id);

        $this->actingAs(User::find($trip->customer_id), 'api');
        $payload = DriverResource::make($driver)->toArray(request());

        foreach (self::DRIVER_PRIVATE as $key) {
            $this->assertArrayHasKey($key, $payload);
            $this->assertNull($payload[$key], $key.' reached the counterparty');
        }
    }

    public function test_a_passenger_does_not_receive_the_drivers_earnings(): void
    {
        $trip = $this->trip();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id);

        $this->actingAs(User::find($trip->customer_id), 'api');
        $payload = DriverResource::make($driver)->toArray(request());

        foreach (self::DRIVER_EARNINGS as $key) {
            $this->assertSame(0, (int) $payload[$key], $key.' reached the counterparty');
        }
    }

    public function test_the_driver_still_sees_their_own_documents_and_earnings(): void
    {
        $trip = $this->trip();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id);
        $driver->forceFill(['identity_number' => 'NID-77'])->save();

        $this->ride(['payment_status' => 'paid', 'paid_fare' => 800, 'admin_commission' => 80]);

        $this->actingAs($driver, 'delivery_men');
        $payload = DriverResource::make($driver->fresh())->toArray(request());

        $this->assertSame('NID-77', $payload['identification_number']);
        $this->assertGreaterThan(0, (float) $payload['total_earning'],
            'the earnings block only sums paid trips, so the fixture has to settle one');
    }

    public function test_the_driver_does_not_receive_the_customers_private_fields(): void
    {
        $trip = $this->trip();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id);
        $customer = User::findOrFail($trip->customer_id);

        $this->actingAs($driver, 'delivery_men');
        $payload = CustomerResource::make($customer)->toArray(request());

        foreach (['email', 'fcm_token', 'remember_token', 'date_of_birth'] as $key) {
            $this->assertNull($payload[$key], $key.' reached the counterparty');
        }
    }

    public function test_serialising_a_driver_to_a_passenger_does_not_load_every_trip_they_ever_drove(): void
    {
        $trip = $this->trip();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id);

        $this->actingAs(User::find($trip->customer_id), 'api');

        DB::enableQueryLog();
        DriverResource::make($driver)->toArray(request());
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame([], array_values(array_filter($queries, fn ($q) => str_contains($q['query'], 'ride_requests'))),
            'the earnings block loaded the driver\'s whole trip history into every passenger payload');
    }
}
