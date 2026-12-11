<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Http\Resources\Ride\RideRequestResource;
use Tests\Concerns\SweepsRoutes;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * income-statement passed no relations to trips(), so RideRequestResource read
 * customerReceivedReview off a DB-hydrated row and preventLazyLoading threw. The endpoint had no
 * test at all, which is why it shipped.
 */
class RiderIncomeStatementEagerLoadTest extends TestCase
{
    use BuildsRideFixtures;
    use SweepsRoutes;
    use DatabaseTransactions;

    private const URI = 'api/v1/rideshare/rider/income-statement';

    protected function setUp(): void
    {
        parent::setUp();

        $this->sweepArmLazyLoadingGuard();
    }

    private function paidRide(): void
    {
        $this->ride(['payment_status' => 'paid', 'current_status' => 'completed']);
    }

    private function fetch(int $limit): \Illuminate\Testing\TestResponse
    {
        return $this->getJson(
            self::URI.'?limit='.$limit.'&offset=1&token='.$this->driverToken(),
            $this->rideApiHeadersJsonZone(),
        );
    }

    public function test_the_statement_renders_rows_read_back_from_the_database(): void
    {
        // Two, not one: Eloquent skips the lazy-load guard on a single-row result, so a one-ride
        // page renders fine even with no relations loaded at all.
        $this->paidRide();
        $this->paidRide();

        $response = $this->fetch(10);

        $response->assertOk();
        $this->assertNotEmpty($response->json('content.data'), 'the driver has a paid ride, so the page is not empty');
        $this->assertArrayHasKey('customer_review', $response->json('content.data.0'));
    }

    public function test_the_relations_are_eager_loaded_rather_than_fetched_per_row(): void
    {
        $this->paidRide();
        $this->fetch(10);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->fetch(10)->assertOk();
        $one = count(DB::getQueryLog());

        $this->paidRide();
        $this->paidRide();

        DB::flushQueryLog();
        $this->fetch(10)->assertOk();
        $three = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($one, $three,
            'eager loading is per relation, so two more rides must not cost more queries');
    }

    public function test_the_resource_declares_every_relation_it_reads_unconditionally(): void
    {
        foreach (['customerReceivedReview', 'driverReceivedReview', 'coupon', 'discount',
            'customerSafetyAlert', 'driverSafetyAlert', 'sharedRides'] as $relation) {
            $relations = RideRequestResource::relations();

            $this->assertTrue(
                in_array($relation, $relations, true) || array_key_exists($relation, $relations),
                $relation.' must be eager loaded, as a plain name or a constrained closure',
            );
        }
    }
}
