<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DeliveryMan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The admin delivery-man preview picks its view by tab (one private method per tab). Pins which view each tab renders. */
class AdminDeliveryManPreviewTabsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $admin = Admin::where('role_id', 1)->first();
        $module = DB::table('modules')->orderBy('id')->value('id');
        if (! $admin || ! $module || ! DeliveryMan::where('type', 'zone_wise')->exists()) {
            $this->markTestSkipped('needs a super admin, a module and a zone-wise delivery man');
        }
        $this->withoutMiddleware(\App\Http\Middleware\ActivationCheckMiddleware::class);
        $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token, 'current_module' => $module]);
    }

    public function test_each_tab_renders_its_own_view(): void
    {
        $id = DeliveryMan::where('type', 'zone_wise')->orderBy('id')->value('id');

        foreach ([
            'info' => 'admin-views.delivery-man.view.info',
            'transaction' => 'admin-views.delivery-man.view.transaction',
            'order_list' => 'admin-views.delivery-man.view.order_list',
            'loyalty-point' => 'admin-views.delivery-man.view.loyalty-point',
            'referal-earn' => 'admin-views.delivery-man.view.referral-earn',
            'disbursement' => 'admin-views.delivery-man.view.disbursement',
            'conversation' => 'admin-views.delivery-man.view.conversations',
            'anything-else' => 'admin-views.delivery-man.view.conversations',
        ] as $tab => $view) {
            $this->get("/admin/users/delivery-man/preview/{$id}/{$tab}")->assertOk()->assertViewIs($view);
        }
    }

    public function test_an_unknown_delivery_man_is_a_404_on_every_tab(): void
    {
        foreach (['info', 'transaction', 'loyalty-point', 'anything-else'] as $tab) {
            $this->get("/admin/users/delivery-man/preview/999999999/{$tab}")->assertNotFound();
        }
    }
}
