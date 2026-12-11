<?php

namespace Tests\Unit;

use Modules\RideShare\Support\VehicleCategoryType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The mapping that replaced two scattered string comparisons.
 *
 * Both of those tested one value and treated everything else as the opposite case, which is only
 * correct while exactly two kinds of vehicle exist. These assertions are what stops a sixth type
 * being added later without someone deciding which lane it belongs in.
 */
class VehicleCategoryTypeTest extends TestCase
{
    public static function drivingModes(): array
    {
        return [
            'a car drives' => ['car', 'DRIVE'],
            'a truck drives' => ['truck', 'DRIVE'],
            'a motorbike takes the two-wheeler lane' => ['motor_bike', 'TWO_WHEELER'],
            'a bicycle is not an offered type, so it drives' => ['bicycle', 'DRIVE'],
        ];
    }

    #[DataProvider('drivingModes')]
    public function test_each_type_maps_to_a_driving_mode(string $type, string $expected): void
    {
        $this->assertSame($expected, VehicleCategoryType::drivingMode($type));
    }

    /**
     * An unknown type must not be guessed into the two-wheeler lane.
     *
     * The shared table lets a core delivery admin type `type` free-hand, so values outside this
     * list do reach the mapping. A car route for a moped is merely longer; a motorbike route for a
     * truck can be undrivable.
     */
    public function test_an_unknown_type_falls_back_to_drive(): void
    {
        $this->assertSame('DRIVE', VehicleCategoryType::drivingMode('hovercraft'));
        $this->assertSame('DRIVE', VehicleCategoryType::drivingMode(null));
    }

    public function test_the_fare_lane_follows_the_driving_mode(): void
    {
        $this->assertTrue(VehicleCategoryType::usesDriveFare('truck'), 'a truck bills off the car leg');
        $this->assertFalse(VehicleCategoryType::usesDriveFare('motor_bike'));
    }

    /**
     * The estimate's `vehicle_category_type` key still answers only Car or Motorbike.
     *
     * The apps switch on it, so widening it to five values would be a breaking payload change; the
     * real type travels in `type`.
     */
    public function test_the_fare_label_stays_binary_for_the_apps(): void
    {
        $this->assertSame('Car', VehicleCategoryType::fareLabel('truck'));
        $this->assertSame('Car', VehicleCategoryType::fareLabel('car'));
        $this->assertSame('Motorbike', VehicleCategoryType::fareLabel('motor_bike'));
        $this->assertSame('Car', VehicleCategoryType::fareLabel('bicycle'));
    }

    public function test_every_offered_type_has_a_label_and_a_hint(): void
    {
        foreach (VehicleCategoryType::values() as $type) {
            $this->assertNotSame($type, VehicleCategoryType::label($type), "{$type} needs a label");
            $this->assertNotSame('', VehicleCategoryType::hint($type), "{$type} needs a hint");
        }
    }
}
