<?php

namespace Tests\Feature;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RiderVehicle;
use Modules\RideShare\Entities\RiderVehicleBrand;
use Modules\RideShare\Entities\RiderVehicleModel;
use Modules\RideShare\Services\Vehicle\VehicleBrandService;
use Modules\RideShare\Services\Vehicle\VehicleCategoryService;
use Modules\RideShare\Services\Vehicle\VehicleModelService;
use Modules\RideShare\Services\Vehicle\VehicleService;
use Tests\TestCase;

/**
 * Pins the VehicleManagement services now that they query Eloquent directly.
 *
 * The filters in VehicleService::filtered() were previously an array handed to a generic
 * repository, which meant nothing at the call site said what `draft => true` or `status =>
 * 'active'` actually did. They are a real query now, so the rules are asserted here.
 */
class RideShareVehicleServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function vehicles(): VehicleService
    {
        return app(VehicleService::class);
    }

    /**
     * `rider_vehicles.rider_id` carries a foreign key since 2026_09_28_000001, so a synthetic rider
     * id needs a matching row. It is created inside the test transaction and rolls back with it.
     */
    private function rider(int $id): int
    {
        if (! DB::table('delivery_men')->where('id', $id)->exists()) {
            DB::table('delivery_men')->insert([
                'id' => $id,
                'f_name' => 'Probe',
                'l_name' => (string) $id,
                'phone' => '+8800'.$id,
                'identity_image' => '[]',
                'password' => bcrypt('probe'),
                'is_ride' => 1,
                'is_delivery' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $id;
    }

    private function vehicle(array $attributes = []): RiderVehicle
    {
        $attributes['rider_id'] = $this->rider((int) ($attributes['rider_id'] ?? 900001));

        return RiderVehicle::create($attributes + [
            'name' => 'probe',
            'brand_id' => RiderVehicleBrand::value('id'),
            'model_id' => RiderVehicleModel::value('id'),
            'category_id' => DB::table('d_m_vehicles')->where('is_ride', 1)->value('id'),
            'licence_plate_number' => 'PLATE-'.uniqid(),
            'licence_expire_date' => now()->addYear()->toDateString(),
            'vin_number' => 'VIN-'.uniqid(),
            'transmission' => 'manual',
            'fuel_type' => 'petrol',
            'ownership' => 'own',
            'rider_id' => 900001,
            'vehicle_request_status' => 'approved',
            'is_active' => 1,
        ]);
    }

    public function test_the_status_filter_splits_active_from_inactive(): void
    {
        $active = $this->vehicle(['is_active' => 1, 'rider_id' => 900010]);
        $inactive = $this->vehicle(['is_active' => 0, 'rider_id' => 900011]);

        $activeIds = $this->vehicles()->filtered(['status' => 'active'])->pluck('id')->all();
        $inactiveIds = $this->vehicles()->filtered(['status' => 'inactive'])->pluck('id')->all();

        $this->assertContains($active->id, $activeIds);
        $this->assertNotContains($inactive->id, $activeIds);
        $this->assertContains($inactive->id, $inactiveIds);
        $this->assertNotContains($active->id, $inactiveIds);
    }

    /** 'all' is the admin's unfiltered tab and must not narrow anything. */
    public function test_the_status_filter_all_returns_both(): void
    {
        $active = $this->vehicle(['is_active' => 1, 'rider_id' => 900012]);
        $inactive = $this->vehicle(['is_active' => 0, 'rider_id' => 900013]);

        $ids = $this->vehicles()->filtered(['status' => 'all'])->pluck('id')->all();

        $this->assertContains($active->id, $ids);
        $this->assertContains($inactive->id, $ids);
    }

    public function test_the_request_status_filter_drives_the_approval_queue(): void
    {
        $pending = $this->vehicle(['vehicle_request_status' => 'pending', 'rider_id' => 900014]);
        $approved = $this->vehicle(['vehicle_request_status' => 'approved', 'rider_id' => 900015]);

        $ids = $this->vehicles()->filtered(['vehicle_request_status' => 'pending'])->pluck('id')->all();

        $this->assertContains($pending->id, $ids);
        $this->assertNotContains($approved->id, $ids);
    }

    /** The pending-edits queue is "carries a draft at all", not a draft of any shape. */
    public function test_the_draft_filter_selects_vehicles_with_a_pending_edit(): void
    {
        $edited = $this->vehicle(['rider_id' => 900016, 'draft' => ['licence_plate_number' => 'OLD-1']]);
        $clean = $this->vehicle(['rider_id' => 900017]);

        $ids = $this->vehicles()->filtered(['draft' => true])->pluck('id')->all();

        $this->assertContains($edited->id, $ids);
        $this->assertNotContains($clean->id, $ids);
    }

    public function test_search_matches_the_plate_and_the_vin(): void
    {
        $vehicle = $this->vehicle(['rider_id' => 900018, 'licence_plate_number' => 'ZZQQ-PLATE', 'vin_number' => 'ZZQQ-VIN']);
        $other = $this->vehicle(['rider_id' => 900019]);

        $byPlate = $this->vehicles()->filtered(['search' => 'ZZQQ-PLATE'])->pluck('id')->all();
        $byVin = $this->vehicles()->filtered(['search' => 'ZZQQ-VIN'])->pluck('id')->all();

        $this->assertSame([$vehicle->id], $byPlate);
        $this->assertSame([$vehicle->id], $byVin);
        $this->assertNotContains($other->id, $byPlate);
    }

    public function test_filters_combine_rather_than_replace_each_other(): void
    {
        $wanted = $this->vehicle(['rider_id' => 900020, 'is_active' => 1, 'vehicle_request_status' => 'pending']);
        $wrongStatus = $this->vehicle(['rider_id' => 900021, 'is_active' => 0, 'vehicle_request_status' => 'pending']);

        $ids = $this->vehicles()->filtered([
            'status' => 'active',
            'vehicle_request_status' => 'pending',
        ])->pluck('id')->all();

        $this->assertContains($wanted->id, $ids);
        $this->assertNotContains($wrongStatus->id, $ids);
    }

    public function test_a_limit_paginates_and_no_limit_returns_everything(): void
    {
        $all = $this->vehicles()->filtered();
        $this->assertInstanceOf(Collection::class, $all);

        $page = $this->vehicles()->filtered(limit: 2, offset: 1);
        $this->assertInstanceOf(LengthAwarePaginator::class, $page);
        $this->assertLessThanOrEqual(2, count($page->items()));
        $this->assertSame($all->count(), $page->total());
    }

    public function test_one_vehicle_per_rider_is_detectable(): void
    {
        $vehicle = $this->vehicle(['rider_id' => 900022]);

        $this->assertTrue($this->vehicles()->riderHasVehicle(900022));
        $this->assertFalse($this->vehicles()->riderHasVehicle(900023));
    }

    /** Approving a pending edit keeps the new values and only drops the snapshot. */
    public function test_approving_a_draft_clears_the_snapshot_and_keeps_the_new_values(): void
    {
        $vehicle = $this->vehicle([
            'rider_id' => 900024,
            'licence_plate_number' => 'NEW-PLATE',
            'draft' => ['licence_plate_number' => 'OLD-PLATE'],
        ]);

        $returned = $this->vehicles()->approveDraft($vehicle->id);

        $this->assertNotNull($returned, 'the caller needs the model back to notify the driver');
        $this->assertNull($vehicle->fresh()->draft);
        $this->assertSame('NEW-PLATE', $vehicle->fresh()->licence_plate_number);
    }

    /** Rejecting a pending edit puts the snapshot back onto the vehicle. */
    public function test_reverting_a_draft_restores_the_previous_values(): void
    {
        $vehicle = $this->vehicle([
            'rider_id' => 900025,
            'licence_plate_number' => 'NEW-PLATE',
            'draft' => ['licence_plate_number' => 'OLD-PLATE'],
        ]);

        $this->vehicles()->revertDraft($vehicle->id);

        $fresh = $vehicle->fresh();
        $this->assertSame('OLD-PLATE', $fresh->licence_plate_number, 'the old plate comes back');
        $this->assertNull($fresh->draft, 'and the snapshot is cleared');
    }

    public function test_reverting_a_vehicle_with_no_draft_just_clears_it(): void
    {
        $vehicle = $this->vehicle(['rider_id' => 900026, 'licence_plate_number' => 'KEEP-ME']);

        $this->vehicles()->revertDraft($vehicle->id);

        $this->assertSame('KEEP-ME', $vehicle->fresh()->licence_plate_number);
        $this->assertNull($vehicle->fresh()->draft);
    }

    public function test_a_missing_vehicle_answers_null_rather_than_throwing(): void
    {
        $this->assertNull($this->vehicles()->find(99999999));
        $this->assertNull($this->vehicles()->approveDraft(99999999));
        $this->assertNull($this->vehicles()->revertDraft(99999999));
    }

    public function test_brands_offered_to_drivers_exclude_inactive_ones(): void
    {
        $brand = RiderVehicleBrand::create(['name' => 'probe brand', 'is_active' => 0]);

        $ids = app(VehicleBrandService::class)->getList(paginate: ['per_page' => 500])->pluck('id')->all();

        $this->assertNotContains($brand->id, $ids);
    }

    /**
     * Pins a KNOWN DEFECT, deliberately.
     *
     * The model endpoint asks for active models only, but asked through a generic index() that
     * silently dropped the filter, so inactive models have always been served. Preserved in the
     * conversion rather than quietly fixed, because filtering now would change what a shipped
     * driver app receives. When that is decided, this test is the one to flip.
     */
    public function test_the_model_list_still_includes_inactive_models(): void
    {
        $model = RiderVehicleModel::create([
            'name' => 'probe model',
            'brand_id' => RiderVehicleBrand::value('id'),
            'is_active' => 0,
        ]);

        $ids = app(VehicleModelService::class)->getList(paginate: ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($model->id, $ids,
            'behaviour frozen: the endpoint has never applied its is_active filter');
    }

    public function test_categories_are_scoped_to_ride_share(): void
    {
        $categories = app(VehicleCategoryService::class)->allCategories();

        $this->assertGreaterThan(0, $categories->count());
        $this->assertSame([], DB::table('d_m_vehicles')
            ->whereIn('id', $categories->pluck('id'))
            ->where('is_ride', '!=', 1)
            ->pluck('id')->all(), 'the is_ride global scope must still apply');
    }
}
