<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\User;
use App\Services\Admin\AdminService;
use App\Services\Payment\SettingService;
use App\Services\System\BulkSummaryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The three helper bodies lifted into services in doc section 118.
 *
 * `bulkDataSummary` → `BulkSummaryService::forQuery()`,
 * `module_permission_check` → `AdminService::modulePermission()`,
 * `checkCurrency` → `SettingService::checkCurrency()`. Each helper is now a one-line delegate and
 * keeps its callers (12, 495 and a handful respectively).
 *
 * These assertions are on the services directly, not on the screens that use them, because a probe
 * over those screens **did not detect** a broken `bulkDataSummary`: setting `total` to 0 changed no
 * rendered byte on `admin/addon`, `admin/addon/bulk-import` or `admin/addon/bulk-export`. The two
 * other bodies were caught by the screens, that one was not, so none of them is trusted to the
 * screens here.
 */
class LiftedHelperBodiesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_bulk_summary_matches_separately_computed_aggregates(): void
    {
        $summary = app(BulkSummaryService::class)->forQuery(User::query());

        $this->assertSame(
            ['total', 'min_id', 'max_id', 'first_created_at', 'last_created_at'],
            array_keys($summary)
        );

        $this->assertSame(User::count(), $summary['total'], 'total must be the row count');
        $this->assertIsInt($summary['total'], 'total is cast to int by the body');

        if ($summary['total'] > 0) {
            $this->assertEquals(User::min('id'), $summary['min_id']);
            $this->assertEquals(User::max('id'), $summary['max_id']);
        }

        $this->assertSame(
            $summary,
            Helpers::bulkDataSummary(User::query()),
            'the helper must remain a pure delegate'
        );
    }

    public function test_the_bulk_summary_of_an_empty_query_is_zero_not_null(): void
    {
        $summary = app(BulkSummaryService::class)->forQuery(User::whereRaw('1 = 0'));

        $this->assertSame(0, $summary['total'], 'the int cast turns a null COUNT into 0');
        $this->assertNull($summary['min_id']);
    }

    /**
     * Every admin in the dataset, so the branches are actually reached.
     *
     * A role_id 1 admin short-circuits the whole body to true, so testing only as a super admin
     * would pass with the body gutted.
     */
    public function test_module_permission_agrees_with_the_helper_for_every_admin(): void
    {
        $admins = Admin::select('id', 'role_id', 'zone_id')->orderBy('id')->get();
        if ($admins->isEmpty()) {
            $this->markTestSkipped('no admins');
        }

        $seen = [];
        foreach ($admins as $actor) {
            $this->actingAs($actor, 'admin');

            foreach (['zone', 'order', 'item', 'nonexistent_module'] as $module) {
                $viaService = app(AdminService::class)->modulePermission($module);
                $this->assertSame(Helpers::module_permission_check($module), $viaService,
                    "admin #{$actor->id} / {$module}: the helper must remain a pure delegate");
                $seen[] = $viaService;
            }
        }

        $this->assertContains(true, $seen, 'the dataset must contain at least one permitted case');
        $this->assertContains(false, $seen,
            'and at least one refused case, or this test cannot tell a working body from "return true"');
    }

    /** A zone-scoped admin is refused the zone module outright, whatever the role carries. */
    public function test_a_zone_scoped_admin_is_refused_the_zone_module(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('no super admin');
        }

        $this->actingAs($admin, 'admin');
        $this->assertTrue(app(AdminService::class)->modulePermission('zone'),
            'without a zone, a super admin may manage zones');

        // set in memory only -- the guard reads the authenticated instance, so no write is needed
        $admin->zone_id = 1;
        $this->actingAs($admin, 'admin');

        $this->assertFalse(app(AdminService::class)->modulePermission('zone'),
            'a zone-scoped admin is refused the zone module even as role_id 1');
        $this->assertTrue(app(AdminService::class)->modulePermission('order'),
            'and only that one module -- the zone clause must not refuse everything');
    }

    /**
     * `checkCurrency()` answers `true`, or the name of the first gateway that cannot take it.
     *
     * The gateway name is the contract, not a boolean: `SystemController@system_currency` prints it
     * back to the admin.
     */
    public function test_check_currency_returns_true_or_an_offending_gateway_name(): void
    {
        $service = app(SettingService::class);
        $results = [];

        foreach (['USD', 'BDT', 'EUR', 'XYZ'] as $currency) {
            $viaService = $service->checkCurrency($currency);
            $this->assertSame(Helpers::checkCurrency($currency), $viaService,
                "{$currency}: the helper must remain a pure delegate");

            $this->assertTrue($viaService === true || is_string($viaService),
                'the answer is true or a gateway name');
            $results[] = $viaService;
        }

        $this->assertNotSame([true, true, true, true], $results,
            'if every currency passes, this test cannot tell a working body from "return true"');
    }

    /** The ~600-line gateway/currency table reaches the service through the trait, as it did Helpers. */
    public function test_the_gateway_currency_table_is_mixed_into_the_service(): void
    {
        $this->assertTrue(method_exists(SettingService::class, 'getPaymentGatewaySupportedCurrencies'));
        $this->assertArrayHasKey('BDT', SettingService::getPaymentGatewaySupportedCurrencies('bkash'));
        $this->assertSame([], SettingService::getPaymentGatewaySupportedCurrencies('no_such_gateway'));
    }
}
