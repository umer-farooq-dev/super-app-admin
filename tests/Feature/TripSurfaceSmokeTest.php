<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideRequest;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class TripSurfaceSmokeTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    public function test_trip_surfaces_render(): void
    {
        $admin = Admin::find(1);
        $m = DB::table('modules')->where('module_type', 'ride-share')->value('id');
        $session = ['current_module' => $m, 'login_remember_token' => $admin->login_remember_token];
        $trip = $this->ride();
        $rider = $trip->driver_id;

        $uris = [
            'admin/ride-share/ride/list/all',
            'admin/ride-share/ride/details/'.$trip->id,
            'admin/ride-share/ride/invoice/'.$trip->id,
            'admin/ride-share/ride/export?file=excel',
            'admin/ride-share',
            'admin/transactions/ride-share/transaction',
            'admin/users/rider/preview/'.$rider.'/ride_list',
            'admin/users/rider/reviews',
        ];

        $bad = 0;
        foreach ($uris as $uri) {
            $r = $this->actingAs($admin, 'admin')->withSession($session)->get('/'.$uri);
            $e = $r->baseResponse->exception ?? null;
            $code = $r->getStatusCode();
            if ($code >= 400) { $bad++; }
            fwrite(STDERR, PHP_EOL.str_pad($uri, 52).$code.($e ? '  '.substr($e->getMessage(), 0, 100) : ''));
        }
        fwrite(STDERR, PHP_EOL);
        $this->assertSame(0, $bad, 'a trip surface did not render');
    }

    public function test_every_status_has_a_time_the_log_page_can_print(): void
    {
        $trip = $this->ride();

        $trip->forceFill([
            'accepted_at' => now(), 'ongoing_at' => now(),
            'completed_at' => now(), 'cancelled_at' => now(),
        ])->save();

        $blank = [];
        foreach (['pending', 'accepted', 'ongoing', 'completed', 'cancelled'] as $status) {
            if (! $trip->statusAt($status)) {
                $blank[] = $status;
            }
        }

        $this->assertSame([], $blank,
            "admin/ride-share/ride/details/{id}?page=log prints date('h:i A', strtotime(statusAt(...))).\n"
            ."A null there renders 06:00 AM, not an error -- the page still returns 200.\n"
            .'pending has no column of its own and must fall back to created_at: '.implode(',', $blank));
    }
}
