<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The Business sidebar's Employee section (settled 2026-10-18, matched against the base
 * product's layout): two groups -- "Employee role" (role list, add new role) and "Employees"
 * (employee list, add new employee) -- not one flat "Overview" group.
 *
 * The old single group had no link to the role LIST at all, only straight to "add new", under
 * the bare label "Employee role" -- a vendor with existing roles had no way to see them from
 * here. Employees stay off every STORE sidebar throughout (decision #25, unchanged by this fix):
 * one employee works across several of a vendor's stores, so the section belongs to the Business
 * level alone.
 */
class VendorBusinessEmployeeSidebarTest extends TestCase
{
    use DatabaseTransactions;

    private function withLogin(Vendor $vendor): self
    {
        $this->actingAs($vendor, 'vendor');
        session(['login_remember_token' => $vendor->login_remember_token]);

        return $this;
    }

    private function vendorWithApprovedStore(): Vendor
    {
        $vendor = Vendor::whereHas('stores', fn ($q) => $q->where('approval_status', 'approved'))->first();

        if (! $vendor) {
            $this->markTestSkipped('dataset needs a vendor with an approved store');
        }

        return $vendor;
    }

    public function test_the_business_sidebar_offers_both_the_role_list_and_adding_one(): void
    {
        $vendor = $this->vendorWithApprovedStore();

        $html = $this->withLogin($vendor)->get('/vendor-panel/business')->assertOk()->getContent();

        $this->assertStringContainsString('Employee section', $html);
        $this->assertStringContainsString(route('vendor.custom-role.index'), $html, 'the role LIST must be reachable, not just "add new"');
        $this->assertStringContainsString(route('vendor.custom-role.create'), $html);
        $this->assertStringContainsString(route('vendor.employee.list'), $html);
        $this->assertStringContainsString(route('vendor.employee.add-new'), $html);
    }

    public function test_the_store_sidebar_still_has_no_employee_section(): void
    {
        $vendor = $this->vendorWithApprovedStore();
        $store = Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->where('approval_status', 'approved')->first();

        $this->withLogin($vendor)->get('/vendor-panel/switch/'.$store->id);
        $html = $this->get('/vendor-panel/')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-panel="team"', $html);
        $this->assertStringNotContainsString('data-section="team"', $html);
    }
}
