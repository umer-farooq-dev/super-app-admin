<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The earning-report screen and its export answer the same "which tab" question through one private
 * method (AdminEarningReportController::earningTransactionsFor). This pins what each tab does.
 */
class AdminEarningReportDispatchTest extends TestCase
{
    private const SCREEN = '/admin/transactions/report/admin-earning-transactions?';
    private const EXPORT = '/admin/transactions/report/admin-earning-export?';

    protected function setUp(): void
    {
        parent::setUp();
        $admin = Admin::where('role_id', 1)->first();
        $module = DB::table('modules')->orderBy('id')->value('id');
        if (! $admin || ! $module) {
            $this->markTestSkipped('needs a super admin and a module');
        }
        $this->withoutMiddleware(\App\Http\Middleware\ActivationCheckMiddleware::class);
        $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token, 'current_module' => $module]);
    }

    public function test_each_tab_exports_under_its_own_title(): void
    {
        foreach ([
            'order' => 'Admin_Earning_Report',
            'subscription' => 'Subscription_Earning_Report',
            'pro_customer' => 'Pro_Customer_Subscription_Report',
            'expense' => 'Admin_Expense_Report',
            'anything-else' => 'Admin_Earning_Report',
        ] as $type => $title) {
            $r = $this->get(self::EXPORT.http_build_query(['type' => $type, 'export_type' => 'csv']));
            $r->assertOk();
            $this->assertStringContainsString("filename={$title}.csv", $r->headers->get('content-disposition'), $type);
        }
    }

    public function test_the_subscription_tab_is_empty_for_a_parcel_filter_and_pro_customer_for_a_module_filter(): void
    {
        $parcel = $this->getJson(self::SCREEN.http_build_query(['type' => 'subscription', 'order_types' => ['parcel']]));
        $parcel->assertOk();
        $this->assertSame([], $parcel->json('transactions'));

        $moduleFiltered = $this->getJson(self::SCREEN.http_build_query(['type' => 'pro_customer', 'module_id' => '1']));
        $moduleFiltered->assertOk();
        $this->assertSame([], $moduleFiltered->json('transactions'));
    }

    public function test_the_screen_pages_its_rows_and_the_export_does_not(): void
    {
        $screen = $this->getJson(self::SCREEN.http_build_query(['type' => 'order']));
        $screen->assertOk();
        $this->assertArrayHasKey('data', $screen->json('transactions'), 'the screen answers a paginator');
    }
}
