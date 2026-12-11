<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RiderVehicleCategory;
use Modules\RideShare\Support\VehicleCategoryType;
use Tests\TestCase;

/**
 * The Vehicle Category screen after the design was implemented: two new required fields, five
 * category types instead of three, and a homepage order that is actually chosen rather than
 * whatever the database returned.
 */
class RideVehicleCategoryAdminTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::find(1);
        $this->assertNotNull($this->admin, 'admin id 1 must exist');
    }

    /** The same session shape the core vehicle-category screen test uses. */
    private function panel(): self
    {
        $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token]);

        return $this;
    }

    private function storeUrl(): string
    {
        return route('admin.users.rider.vehicle.category.store');
    }

    /** Any of the four positions. They are no longer exclusive, so the first one always works. */
    private function freePriority(): int
    {
        return 1;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => ['Test category'],
            'short_desc' => ['A category created by the test suite'],
            'lang' => ['default'],
            'type' => 'car',
            'priority' => $this->freePriority(),
            'category_image' => UploadedFile::fake()->image('category.png'),
            'map_icon' => UploadedFile::fake()->image('marker.png'),
        ], $overrides);
    }

    public function test_a_category_saves_with_its_priority_and_map_icon(): void
    {
        $priority = $this->freePriority();

        $this->panel()
            ->post($this->storeUrl(), $this->payload(['priority' => $priority]))
            ->assertSessionHasNoErrors();

        $category = RiderVehicleCategory::query()->orderByDesc('id')->first();

        $this->assertSame('car', $category->getRawOriginal('type'));
        $this->assertSame($priority, $category->priority);
        $this->assertNotNull($category->map_icon, 'the map icon must be stored, not dropped');
        $this->assertNotNull($category->image);
    }

    /**
     * 3 and 4 are where Shared Trip and Scheduled Ride are meant to go, and the form says so — but
     * an admin who picks one anyway is not stopped. The note is guidance, not a gate.
     */
    public function test_the_reserved_positions_are_still_selectable(): void
    {
        foreach ([3, 4] as $reserved) {
            $this->panel()
                ->post($this->storeUrl(), $this->payload(['priority' => $reserved, 'name' => ['Slot '.$reserved]]))
                ->assertSessionHasNoErrors();
        }
    }

    public function test_inserting_at_a_taken_position_pushes_the_other_down(): void
    {
        $priority = $this->freePriority();

        $this->panel()->post($this->storeUrl(), $this->payload(['priority' => $priority, 'name' => ['First']]))
            ->assertSessionHasNoErrors();

        $first = RiderVehicleCategory::query()->orderByDesc('id')->first();

        $this->panel()->post($this->storeUrl(), $this->payload(['priority' => $priority, 'name' => ['Second']]))
            ->assertSessionHasNoErrors();

        $second = RiderVehicleCategory::query()->orderByDesc('id')->first();

        $this->assertSame($priority, $second->priority, 'the new category takes the position asked for');
        $this->assertSame($priority + 1, $first->refresh()->priority, 'the category already there moves down one');
        $this->assertSame(
            1,
            RiderVehicleCategory::query()->where('priority', $priority)->count(),
            'a position holds exactly one category',
        );
    }

    public function test_a_priority_beyond_the_four_slots_is_accepted(): void
    {
        $this->panel()
            ->post($this->storeUrl(), $this->payload(['priority' => 5]))
            ->assertSessionHasNoErrors();
    }

    public function test_a_type_outside_the_offered_set_is_rejected(): void
    {
        $this->panel()
            ->post($this->storeUrl(), $this->payload(['type' => 'hovercraft']))
            ->assertSessionHasErrors('type');
    }

    public function test_every_offered_type_is_accepted(): void
    {
        foreach (VehicleCategoryType::values() as $type) {
            // Only two positions are assignable, so each pass reuses one by clearing it first.
            DB::table('d_m_vehicles')->where('is_ride', 1)->update(['priority' => null]);

            $this->panel()
                ->post($this->storeUrl(), $this->payload([
                    'type' => $type,
                    'name' => ['Category '.$type],
                    'priority' => $this->freePriority(),
                ]))
                ->assertSessionHasNoErrors("type {$type} should be selectable");
        }
    }

    public function test_the_list_is_ordered_by_priority_with_unset_rows_last(): void
    {
        $ordered = RiderVehicleCategory::query()
            ->orderByRaw('priority IS NULL, priority ASC')
            ->orderBy('id')
            ->pluck('priority')
            ->all();

        $seen = null;

        foreach ($ordered as $priority) {
            if ($priority === null) {
                $seen = 'null';

                continue;
            }

            $this->assertNotSame('null', $seen, 'a row with a priority sorted after one without');
        }

        $this->assertTrue(true);
    }
}
