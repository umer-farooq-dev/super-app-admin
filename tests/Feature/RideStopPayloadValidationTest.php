<?php

namespace Tests\Feature;

use App\Models\User;
use App\Rules\AddressList;
use App\Rules\CoordinatePairList;
use Illuminate\Support\Facades\Validator;
use Modules\RideShare\Http\Requests\Customer\Ride\RideCreateRequest;
use Tests\TestCase;

class RideStopPayloadValidationTest extends TestCase
{
    private function coordinatesPass(mixed $value): bool
    {
        return Validator::make(
            ['intermediate_coordinates' => $value],
            ['intermediate_coordinates' => ['sometimes', 'nullable', new CoordinatePairList]],
        )->passes();
    }

    private function addressesPass(mixed $value): bool
    {
        return Validator::make(
            ['intermediate_addresses' => $value],
            ['intermediate_addresses' => ['sometimes', 'nullable', new AddressList]],
        )->passes();
    }

    public static function shapesTheAppActuallySends(): array
    {
        return [
            'no stops chosen' => ['', '["",""]'],
            'one stop chosen' => ['[[23.78,90.40]]', '["Banani",""]'],
            'two stops chosen' => ['[[23.78,90.40],[23.79, 90.42]]', '["Banani","Gulshan 1"]'],
        ];
    }

    /** @dataProvider shapesTheAppActuallySends */
    public function test_the_shapes_the_customer_app_sends_are_accepted(string $coordinates, string $addresses): void
    {
        $this->assertTrue($this->coordinatesPass($coordinates),
            'the app sends an empty string for no stops, not "[]"');
        $this->assertTrue($this->addressesPass($addresses),
            'the addresses array is always length two, padded with empty strings');
    }

    public function test_an_absent_or_null_field_is_accepted(): void
    {
        $this->assertTrue(Validator::make([], [
            'intermediate_coordinates' => ['sometimes', 'nullable', new CoordinatePairList],
        ])->passes());

        $this->assertTrue($this->coordinatesPass(null));
        $this->assertTrue($this->coordinatesPass('[]'));
        $this->assertTrue($this->addressesPass('[]'));
    }

    public function test_a_space_after_the_comma_is_still_accepted(): void
    {
        $this->assertTrue($this->coordinatesPass('[[23.79, 90.425]]'),
            'the app builds this string by interpolation, not jsonEncode, so the second pair carries a space');
    }

    public function test_a_real_array_is_accepted_so_a_later_app_release_cannot_break(): void
    {
        $this->assertTrue($this->coordinatesPass([[23.78, 90.40]]));
        $this->assertTrue($this->addressesPass(['Banani', '']));
    }

    public function test_a_swapped_or_out_of_range_pair_is_rejected(): void
    {
        $this->assertFalse($this->coordinatesPass('[[90.40,23.78]]'),
            'a latitude beyond 90 is the signature of a [lng,lat] payload');
        $this->assertFalse($this->coordinatesPass('[[23.78,190.40]]'));
    }

    public function test_a_malformed_payload_is_rejected_instead_of_reaching_the_service(): void
    {
        $this->assertFalse($this->coordinatesPass('[[, ]]'));
        $this->assertFalse($this->coordinatesPass('[{"latitude":23.78,"longitude":90.40}]'),
            'objects instead of pairs used to be indexed unvalidated and fatal');
        $this->assertFalse($this->coordinatesPass('[[23.78]]'));
        $this->assertFalse($this->addressesPass('[["Banani"]]'));
    }

    public function test_more_than_two_stops_is_rejected(): void
    {
        $this->assertFalse($this->coordinatesPass('[[23.78,90.40],[23.79,90.41],[23.80,90.42]]'),
            'the booking screen offers exactly two stop slots');
        $this->assertFalse($this->addressesPass('["a","b","c"]'));
    }

    private function createRulesFor(array $payload): array
    {
        $request = RideCreateRequest::create('/', 'POST', $payload);

        return $request->rules();
    }

    private function createFails(array $payload): bool
    {
        return Validator::make($payload, $this->createRulesFor($payload))->fails();
    }

    public function test_a_new_booking_cannot_omit_the_fields_the_service_indexes(): void
    {
        foreach (['estimated_distance', 'estimated_time', 'estimated_fare', 'pickup_address', 'destination_address'] as $field) {
            $this->assertTrue($this->createFails([
                'bid' => false,
                'type' => 'ride_request',
            ]), $field.' must be required on a new booking');
        }

        $this->assertTrue($this->createFails(['bid' => false, 'type' => 'ride_request']),
            'required_if:ride_request_id,null never fired when the key was absent, so create 500d on a missing distance');
    }

    public function test_a_negative_fare_is_rejected(): void
    {
        $base = [
            'bid' => true,
            'type' => 'ride_request',
            'ride_request_id' => 7,
            'actual_fare' => -500,
        ];

        $this->assertTrue($this->createFails($base),
            'a negative bid produced a negative commission and a negative tax row');

        $this->assertTrue($this->createFails(['bid' => false, 'type' => 'ride_request', 'ride_request_id' => 7, 'estimated_fare' => -1]));
    }

    public function test_a_repricing_call_does_not_demand_the_new_booking_fields(): void
    {
        $payload = [
            'bid' => true,
            'type' => 'ride_request',
            'ride_request_id' => 7,
            'actual_fare' => 300,
            'zone_id' => 1,
        ];

        $this->assertFalse($this->createFails($payload),
            'raising the fare on an existing pending ride must still be accepted');
    }

    public function test_a_surge_fee_cannot_be_negative(): void
    {
        $this->assertTrue($this->createFails([
            'bid' => false,
            'type' => 'ride_request',
            'ride_request_id' => 7,
            'extra_fare_fee' => -20,
        ]));
    }
}
