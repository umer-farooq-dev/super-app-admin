<?php

namespace Tests\Concerns;

use App\Models\EmployeeRole;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Navigation\VendorNav;
use App\Support\Vendor\StoreContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fixtures for the vendor role-permission tests (phase 3, QA Vendor-44/45/46/47).
 *
 * The same shape the rest of this suite uses: find a real approved store, copy the row onto a
 * throwaway vendor and mutate the copy. Nothing is built from scratch -- `stores` has too many
 * non-null columns and too much module wiring for a factory to stand in for a real row.
 *
 * Every copy trades on commission: a subscription copy needs its package row cloned too, and the
 * `Subscription` middleware turns away a subscription store with no live plan, so half the panel
 * would answer 302 for a reason that has nothing to do with permissions.
 */
trait BuildsVendorRoleFixtures
{
    /** An approved store of this module type, owned by an active vendor, to copy from. */
    protected function storeTemplate(string $moduleType): ?Store
    {
        return Store::withoutGlobalScopes()->approved()
            ->whereHas('module', fn ($module) => $module->where('module_type', $moduleType))
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->whereNotNull('zone_id')
            ->orderBy('id')->first();
    }

    protected function storeTemplateOrSkip(string $moduleType): Store
    {
        return $this->storeTemplate($moduleType)
            ?? $this->markTestSkipped("dataset needs an approved {$moduleType} store of an active vendor");
    }

    protected function makeVendor(int $zoneId): Vendor
    {
        return Vendor::forceCreate([
            'f_name' => 'Role', 'l_name' => 'Probe',
            'email' => 'role-probe-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED,
            'status' => 1,
            'zone_id' => $zoneId,
            'login_remember_token' => Str::random(40),
        ]);
    }

    /** A copy of $template owned by $vendor: approved, active, on commission. */
    protected function copyStoreTo(Vendor $vendor, Store $template, array $overrides = []): Store
    {
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);

        $raw = array_merge($raw, [
            'vendor_id' => $vendor->id,
            'name' => 'Role probe store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'role-store-'.Str::random(6).'@example.test',
            'slug' => 'role-probe-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'active' => 1,
            'store_business_model' => 'commission',
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }

    protected function makeRole(Vendor $vendor, array $modules, ?Store $store = null): EmployeeRole
    {
        return EmployeeRole::forceCreate([
            'name' => 'Probe role '.Str::random(6),
            'modules' => json_encode(array_values($modules)),
            'store_id' => $store?->id,
            'vendor_id' => $vendor->id,
            'status' => 1,
        ]);
    }

    protected function makeEmployee(Vendor $vendor, EmployeeRole $role, ?Store $store = null): VendorEmployee
    {
        return VendorEmployee::forceCreate([
            'f_name' => 'Probe', 'l_name' => 'Employee',
            'email' => 'probe-emp-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'),
            'employee_role_id' => $role->id,
            'vendor_id' => $vendor->id,
            'store_id' => $store?->id,
            'is_logged_in' => 1,
            'login_remember_token' => Str::random(40),
        ]);
    }

    /**
     * Act as the owner. The vendor is re-fetched every time on purpose: a `Vendor` instance
     * caches its `stores` relation, so a store created after the instance was loaded is invisible
     * to it -- which has cost this project two debugging sessions already.
     */
    protected function asVendor(Vendor $vendor, mixed $store = StoreContext::BUSINESS): self
    {
        $fresh = Vendor::findOrFail($vendor->id);

        $this->forgetActor();

        return $this->actingAs($fresh, 'vendor')->withSession([
            'login_remember_token' => $fresh->login_remember_token,
            StoreContext::SESSION_KEY => $store instanceof Store ? $store->id : $store,
        ]);
    }

    protected function asEmployee(VendorEmployee $employee, mixed $store = StoreContext::BUSINESS): self
    {
        $fresh = VendorEmployee::findOrFail($employee->id);

        $this->forgetActor();

        return $this->actingAs($fresh, 'vendor_employee')->withSession([
            'login_remember_token' => $fresh->login_remember_token,
            StoreContext::SESSION_KEY => $store instanceof Store ? $store->id : $store,
        ]);
    }

    /**
     * Drop the actor the previous act() left behind.
     *
     * `actingAs()` sets the user on the guard instance, and the container is not rebuilt between
     * requests in one test -- so after acting as the owner the `vendor` guard still answers
     * check(), VendorMiddleware takes its branch first, finds the session token now belongs to
     * the employee and logs everyone out to the login page. Costs an hour to find; forgetting the
     * guards (and the two memos) is the whole fix.
     */
    protected function forgetActor(): void
    {
        $this->app['auth']->forgetGuards();
        StoreContext::forget();
        VendorNav::flush();
    }

    /** The permission keys the role form offers, scraped out of the rendered checkboxes. */
    protected function offeredBoxes(string $html): array
    {
        preg_match_all('/name="modules\[\]" value="([a-z_]+)"/', $html, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * Follow redirects by hand, with a cap.
     *
     * `followingRedirects()` loops until the chain ends, so a redirect loop -- the exact failure
     * mode QA Vendor-47's guards could introduce -- would hang the suite instead of failing it.
     * Ten hops is far more than any legitimate chain here.
     */
    protected function followTo(string $url, int $max = 10): \Illuminate\Testing\TestResponse
    {
        $response = $this->get($url);

        for ($hop = 0; $response->isRedirect(); $hop++) {
            $this->assertLessThan($max, $hop, "redirect loop following {$url}: ".$response->headers->get('Location'));
            $response = $this->get($response->headers->get('Location'));
        }

        return $response;
    }
}
