<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Services\Ride\RideRequestService;
use Tests\Concerns\SweepsRoutes;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideResumeStatusTest extends TestCase
{
    use BuildsRideFixtures;
    use DatabaseTransactions;
    use SweepsRoutes;

    private const URI = '/api/v1/rideshare/customer/ride/ride-resume-status';

    private function openRideWithPictures(): void
    {
        $category = $this->rideVehicleCategoryId();
        DB::table('d_m_vehicles')->where('id', $category)->update(['image' => 'fixture-category.webp']);
        DB::table('delivery_men')->where('id', $this->rideDriver()->id)->update(['image' => 'fixture-driver.webp']);
        DB::table('users')->where('id', $this->rideCustomer()->id)->update(['image' => 'fixture-customer.webp']);

        $this->ride(['current_status' => 'ongoing', 'ongoing_at' => now(), 'vehicle_category_id' => $category]);
        $this->ride(['current_status' => 'accepted', 'vehicle_category_id' => $category]);
    }

    public function test_the_resume_payload_renders_without_a_lazy_load_violation(): void
    {
        $this->openRideWithPictures();
        $this->sweepArmLazyLoadingGuard();

        $this->actingAs($this->rideCustomer(), 'api')
            ->getJson(self::URI, $this->rideApiHeadersJsonZone())
            ->assertOk()
            ->assertJsonPath('content.is_shared_ride', false);
    }

    public function test_the_resume_relations_cover_every_picture_the_contract_renders(): void
    {
        $this->openRideWithPictures();
        $this->sweepArmLazyLoadingGuard();

        $ride = app(RideRequestService::class)->resumeRideFor($this->rideCustomer()->id);

        $this->assertNotNull($ride, 'an ongoing ride is resumable');

        foreach (['driver', 'vehicleCategory', 'customer'] as $relation) {
            $this->assertTrue($ride->{$relation}->relationLoaded('storage'),
                $relation.' renders an appended *_full_url, which resolves against its storage row');
        }
    }
}
