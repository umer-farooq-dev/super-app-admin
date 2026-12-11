<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Services\DeliveryMan\DeliveryManService;
use App\Models\ProvideDMEarning;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideRequest;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideDriverDeletionGuardTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    /**
     * Without login_remember_token in the session every admin request 302s to the login page, and a
     * delete test then passes having deleted nothing.
     */
    private function asAdmin(): static
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ]);
    }

    public function test_removing_a_provided_earning_row_does_not_delete_a_driver(): void
    {
        $earning = ProvideDMEarning::withoutGlobalScopes()->firstOrFail();
        $collateral = DeliveryMan::withoutGlobalScopes()->find($earning->id);

        $this->assertNotNull($collateral,
            'this test only means something while a delivery_men row shares an id with an earning row');

        $this->asAdmin()
            ->delete(route('admin.transactions.provide-deliveryman-earnings.destroy', $earning->id))
            ->assertRedirect();

        $this->assertNotNull(DeliveryMan::withoutGlobalScopes()->find($earning->id),
            'destroy() deleted the delivery man whose id matched the earning row');
        $this->assertNull(ProvideDMEarning::withoutGlobalScopes()->find($earning->id),
            'the earning row it was asked to remove must be gone');
    }

    public function test_a_rider_with_rides_cannot_be_deleted_from_the_admin_list(): void
    {
        $driverId = $this->ride()->driver_id;

        $this->asAdmin()
            ->delete(route('admin.users.rider.delete', $driverId))
            ->assertRedirect();

        $this->assertNotNull(DeliveryMan::withoutGlobalScopes()->find($driverId),
            'deleting a rider with rides orphans every trip and ledger row they earned on');
    }

    public function test_every_delivery_man_delete_path_checks_ride_history(): void
    {
        $withRides = $this->ride()->driver_id;
        $service = app(DeliveryManService::class);

        $this->assertTrue($service->hasRideHistory($withRides));
        $this->assertFalse($service->hasRideHistory(99999999));

        $unguarded = [];

        foreach ([
            'app/Http/Controllers/Admin/DeliveryMan/DeliveryManController.php' => 'delete',
            'app/Http/Controllers/Api/V1/Vendor/DeliveryMan/DeliveryManController.php' => 'destroy',
            'Modules/RideShare/Http/Controllers/Web/Admin/Rider/RiderController.php' => 'delete',
        ] as $file => $method) {
            $rm = new \ReflectionMethod(
                $this->classIn(base_path($file)),
                $method
            );
            $body = implode('', array_slice(file($rm->getFileName()), $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1));

            if (! str_contains($body, 'hasRideHistory')) {
                $unguarded[] = $file.'::'.$method;
            }
        }

        $this->assertSame([], $unguarded,
            'with no foreign keys, these guards are the only thing stopping a delete from orphaning trips');
    }

    private function classIn(string $path): string
    {
        $src = file_get_contents($path);
        preg_match('/^namespace\s+([^;]+);/m', $src, $ns);
        preg_match('/^class\s+(\w+)/m', $src, $class);

        return $ns[1].'\\'.$class[1];
    }

}
