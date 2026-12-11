<?php

namespace Tests\Feature;

use App\Http\Resources\Customer\Order\RideOrderResource;
use App\Services\Order\OrderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SweepsRoutes;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * getRideList() loaded driver/vehicle.model/vehicleCategory but not their `storage`, and
 * RideOrderResource serializes the raw model, so the appended *_full_url accessors read the
 * relation and preventLazyLoading threw on the customer ride-order list.
 */
class RideOrderListEagerLoadTest extends TestCase
{
    use BuildsRideFixtures;
    use SweepsRoutes;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Builder::hydrate() arms a model's guard only when the query returned more than one row,
        // and both rides share one category, so the category model would never be armed.
        $this->sweepArmLazyLoadingGuard();
    }

    /**
     * storageFullUrl() returns before it reads `storage` when the column is blank, and the seeded
     * ride categories have no image -- so without this the subject cannot reach the violation.
     */
    private function categoryWithAnImage(): int
    {
        $id = $this->rideVehicleCategoryId();
        DB::table('d_m_vehicles')->where('id', $id)->update(['image' => 'fixture-category.webp']);

        return $id;
    }

    private function filters(): array
    {
        return [
            'user_id' => $this->rideCustomer()->id,
            'module_id' => $this->rideModuleId(),
        ];
    }

    private function render(): array
    {
        $rides = app(OrderService::class)->getRideList($this->filters(), ['limit' => 10, 'offset' => 1]);

        $this->assertGreaterThan(1, $rides->count(),
            'one row is not enough: Eloquent skips the lazy-load guard on a single-row result');

        return RideOrderResource::collection($rides)->resolve();
    }

    public function test_the_ride_list_serializes_without_a_lazy_load_violation(): void
    {
        $category = $this->categoryWithAnImage();
        $this->ride(['vehicle_category_id' => $category]);
        $this->ride(['vehicle_category_id' => $category]);

        $rows = $this->render();

        $this->assertNotEmpty($rows);
        $this->assertSame('ride', $rows[0]['order_type']);
    }

    public function test_the_vehicle_category_image_resolves_against_its_recorded_disk(): void
    {
        $category = $this->categoryWithAnImage();
        $this->ride(['vehicle_category_id' => $category]);
        $this->ride(['vehicle_category_id' => $category]);

        $category = $this->render()[0]['vehicle_category'] ?? null;

        $this->assertIsArray($category, 'vehicleCategory is eager loaded, so the key is present');
        $this->assertArrayHasKey('image_full_url', $category,
            'the appended url is what needs `storage`, so its presence is the thing under test');
    }
}
