<?php

namespace Tests\Feature;

use App\Http\Controllers\VendorController;
use App\Models\Module;
use App\Models\Zone;
use App\Services\System\ModuleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Builder\Entities\TenantDomainConfig;
use Modules\Builder\Http\Controllers\BuilderController;
use Modules\Builder\Services\BuilderSetupService;
use Tests\TestCase;

/**
 * Row 7: two queries that sat in non-panel controllers now live in services. Each test runs the
 * literal old query next to the new call and demands the same rows. Read-only.
 */
class NonPanelModelQueryMovesTest extends TestCase
{
    /** The store-registration module picker returns what the old inline query returned. */
    public function test_registration_module_search_matches_the_old_inline_query(): void
    {
        $zones = Zone::query()->pluck('id');
        if ($zones->isEmpty()) {
            $this->markTestSkipped('No zones.');
        }

        $checked = 0;
        foreach ($zones as $zoneId) {
            foreach (['', 'a', 'food', 'zzz-none', '%'] as $term) {
                $request = Request::create('/x', 'GET', ['zone_id' => $zoneId, 'q' => $term]);
                $old = Module::translateOnly('module_name')
                    ->select('modules.id', 'modules.module_name')
                    ->Active()->whereHas('zones', function ($query) use ($request) {
                        $query->where('zone_id', $request->zone_id);
                    })->notParcel()->notRideShare()
                    ->where('modules.module_name', 'like', '%'.$request->q.'%')
                    ->limit(8)->get()->map(fn ($m) => ['id' => $m->id, 'text' => $m->module_name]);

                $this->assertSame(
                    response()->json($old)->getContent(),
                    app(VendorController::class)->get_all_modules($request)->getContent(),
                    "zone {$zoneId}, term '{$term}'"
                );
                $this->assertSame($old->all(), app(ModuleService::class)->searchForRegistration($zoneId, $term)->all());
                $checked++;
            }
        }
        $this->assertGreaterThan(0, $checked);
    }

    /** The dev data is too small to reach `limit 8` or a ride-share module, so compare the SQL itself. */
    public function test_registration_module_search_sends_the_same_sql_as_the_old_inline_query(): void
    {
        $capture = function (callable $run): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $run();
            $log = array_map(fn ($q) => [$q['query'], $q['bindings']], DB::getQueryLog());
            DB::disableQueryLog();

            return $log;
        };

        $request = Request::create('/x', 'GET', ['zone_id' => 3, 'q' => 'fo']);
        $old = $capture(fn () => Module::translateOnly('module_name')
            ->select('modules.id', 'modules.module_name')
            ->Active()->whereHas('zones', function ($query) use ($request) {
                $query->where('zone_id', $request->zone_id);
            })->notParcel()->notRideShare()
            ->where('modules.module_name', 'like', '%'.$request->q.'%')
            ->limit(8)->get());
        $new = $capture(fn () => app(ModuleService::class)->searchForRegistration(3, 'fo'));

        $this->assertNotEmpty($old);
        $this->assertStringContainsString('limit 8', $old[0][0]);
        $this->assertSame($old, $new);
    }

    /** The "domain owned by another storefront" lookup equals the old inline query, for every scope. */
    public function test_domain_lookup_matches_the_old_inline_query(): void
    {
        $rows = TenantDomainConfig::query()->get(['domain', 'tenant_id', 'sub_tenant_id']);
        if ($rows->isEmpty()) {
            $this->markTestSkipped('No domain rows.');
        }

        $domains = $rows->pluck('domain')->filter()->map(fn ($d) => strtolower(trim((string) $d)))->push('nobody-owns-this.test')->all();
        $scopes = $rows->map(fn ($r) => [$r->tenant_id, $r->sub_tenant_id])->push([null, null], [999999, 999999])->unique()->values();

        foreach ($scopes as [$tenantId, $subTenantId]) {
            $old = TenantDomainConfig::query()
                ->whereIn(DB::raw('LOWER(domain)'), $domains)
                ->whereNot(fn ($query) => $query
                    ->where('tenant_id', $tenantId)
                    ->where('sub_tenant_id', $subTenantId))
                ->pluck('domain')
                ->map(fn ($domain) => strtolower(trim((string) $domain)))
                ->flip();

            $this->assertSame($old->all(), app(BuilderSetupService::class)->domainsOwnedByOthers($domains, $tenantId, $subTenantId)->all());
        }
    }

    /** The controller still turns a taken domain into the same per-row error. */
    public function test_a_domain_owned_elsewhere_is_still_rejected_per_row(): void
    {
        $row = TenantDomainConfig::query()->whereNotNull('domain')->first();
        if (! $row) {
            $this->markTestSkipped('No domain rows.');
        }

        $method = new \ReflectionMethod(BuilderController::class, 'assertDomainsUnique');
        $method->setAccessible(true);
        $data = ['group' => 'domain-settings', 'data' => ['domains_list' => [['value' => strtoupper($row->domain)]]]];

        try {
            $method->invoke(app(BuilderController::class), $data, 999999, 999999);
            $this->fail('expected a ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame(['data.domains_list.0.value' => [__('This domain is already in use by another storefront.')]], $e->errors());
        }

        // The owner's own scope may keep it.
        $method->invoke(app(BuilderController::class), $data, $row->tenant_id, $row->sub_tenant_id);
        $this->addToAssertionCount(1);
    }
}
