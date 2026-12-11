<?php

namespace Tests\Feature;

use App\Contracts\Repositories\RiderRepositoryInterface;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The admin rider preview picks its view by tab (one private method per tab). Pins which view each tab renders. */
class AdminRiderPreviewTabsTest extends TestCase
{
    private $riderId;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = Admin::where('role_id', 1)->first();
        $module = DB::table('modules')->where('module_type', 'ride-share')->value('id') ?? DB::table('modules')->orderBy('id')->value('id');
        $this->riderId = app(RiderRepositoryInterface::class)->getFirstWhere(params: ['type' => 'zone_wise'])?->id;
        if (! $admin || ! $module || ! $this->riderId) {
            $this->markTestSkipped('needs a super admin, a module and a zone-wise rider');
        }
        $this->withoutMiddleware(\App\Http\Middleware\ActivationCheckMiddleware::class);
        $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token, 'current_module' => $module]);
    }

    public function test_each_tab_renders_its_own_view(): void
    {
        $base = 'ride-share::admin.rider-management.rider.view.';

        foreach ([
            'info' => 'ride-info',
            'transaction' => 'transaction',
            'order_list' => 'order_list',
            'ride_list' => 'ride_list',
            'vehicle' => 'rider_vehicle',
            'disbursement' => 'disbursement',
            'conversation' => 'conversations',
            'anything-else' => 'conversations',
        ] as $tab => $view) {
            $this->get("/admin/users/rider/preview/{$this->riderId}/{$tab}")->assertOk()->assertViewIs($base.$view);
        }
    }

    public function test_an_unknown_rider_is_a_404_on_every_tab(): void
    {
        foreach (['info', 'transaction', 'vehicle', 'anything-else'] as $tab) {
            $this->get("/admin/users/rider/preview/999999999/{$tab}")->assertNotFound();
        }
    }
}
