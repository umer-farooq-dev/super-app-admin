<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Rental\Entities\Vehicle;
use Tests\TestCase;

/**
 * The vehicle form's Driver driven / Self driven sections (rental::shared._vehicle-pricing-step).
 * A flow the admin or the vehicle's provider does not offer is left out entirely, rather than
 * shown with "No trip type of this option is offered…" -- unless the vehicle still holds fares
 * saved for it, which the section lists as read-only.
 */
class RentalVehicleFlowSectionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_flow_with_nothing_offered_is_hidden_and_an_offered_one_shown(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon is not published');
        }

        $vehicle = Vehicle::withoutGlobalScopes()->first();

        if (! $vehicle) {
            $this->markTestSkipped('dataset needs a vehicle');
        }

        $html = view('rental::shared._vehicle-pricing-step', [
            'vehicle' => $vehicle,
            'distanceUnitLabel' => 'km',
            'allowedTripTypes' => ['driver' => ['hourly'], 'self' => []],
        ])->render();

        $this->assertMatchesRegularExpression('/rental-flow-block\s*"\s+data-flow="driver"/', $html, 'an offered flow is shown');
        $this->assertMatchesRegularExpression('/rental-flow-block d-none"\s+data-flow="self"/', $html, 'a flow with nothing offered is hidden');
    }

    public function test_driver_driven_is_hidden_the_same_way_when_nothing_is_offered(): void
    {
        if (! addon_published_status('Rental') || ! ($vehicle = Vehicle::withoutGlobalScopes()->first())) {
            $this->markTestSkipped('needs the Rental addon and a vehicle');
        }

        $vehicle->setRelation('prices', collect());

        $html = view('rental::shared._vehicle-pricing-step', [
            'vehicle' => $vehicle,
            'distanceUnitLabel' => 'km',
            'allowedTripTypes' => ['driver' => [], 'self' => ['hourly']],
        ])->render();

        $this->assertMatchesRegularExpression('/rental-flow-block d-none"\s+data-flow="driver"/', $html, 'driver driven is hidden');
        $this->assertMatchesRegularExpression('/rental-flow-block\s*"\s+data-flow="self"/', $html, 'self driven is shown');
    }
}
