<?php

namespace Tests\Feature;

use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use App\Models\Admin;
use App\Models\Module;
use App\Services\Zone\ModuleZoneService;
use App\Models\Zone;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The admin add-store form's business type follows the chosen zone.
 *
 * It used to list every module and leave `AdminStoreAddRequest::placementErrors()` to refuse the
 * pair on submit -- a store in a module its zone does not serve could never be reached by a
 * customer -- so the admin could pick a combination that was never going to be accepted. The
 * picker now answers from the same rule, and starts disabled because before a zone is chosen
 * there is nothing it could truthfully list.
 */
class AdminStoreModulePickerTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Admin::where('role_id', 1)->first();

        if (! $admin) {
            $this->markTestSkipped('dataset needs the master admin');
        }

        $this->admin = $admin;
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token]);
    }

    private function zoneWithModules(): ?Zone
    {
        foreach (Zone::withoutGlobalScopes()->orderBy('id')->get() as $zone) {
            $connected = app(ModuleZoneService::class)->connectedModuleIds($zone->id);

            $usable = Module::where('status', 1)
                ->whereIn('module_type', AdminStoreAddRequest::VENDOR_PAGE_MODULE_TYPES)
                ->whereIn('id', $connected)
                ->exists();

            if ($usable) {
                return $zone;
            }
        }

        return null;
    }

    public function test_it_answers_only_with_modules_the_zone_serves(): void
    {
        $zone = $this->zoneWithModules();

        if (! $zone) {
            $this->markTestSkipped('dataset needs a zone connected to a storefront module');
        }

        $rows = $this->asAdmin()
            ->getJson(route('admin.users.vendor.store-modules', ['zone_id' => $zone->id]))
            ->assertOk()
            ->json();

        $this->assertNotEmpty($rows, 'the zone has a usable module, so the picker must offer it');

        $connected = app(ModuleZoneService::class)->connectedModuleIds($zone->id);

        foreach ($rows as $row) {
            $this->assertArrayHasKey('id', $row);
            $this->assertArrayHasKey('name', $row);

            $module = Module::findOrFail($row['id']);

            $this->assertContains((int) $row['id'], array_map('intval', $connected), 'an unconnected module was offered');
            $this->assertContains($module->module_type, AdminStoreAddRequest::VENDOR_PAGE_MODULE_TYPES, 'a module type this form cannot create was offered');
            $this->assertSame(1, (int) $module->status);
        }
    }

    public function test_no_zone_means_no_options(): void
    {
        $this->assertSame(
            [],
            $this->asAdmin()->getJson(route('admin.users.vendor.store-modules'))->assertOk()->json()
        );
    }

    public function test_the_picker_starts_disabled_on_the_form(): void
    {
        $vendor = \App\Models\Vendor::where('approval_status', \App\Models\Vendor::APPROVAL_APPROVED)->orderBy('id')->first();

        if (! $vendor) {
            $this->markTestSkipped('dataset needs an approved vendor');
        }

        $html = $this->asAdmin()->get(route('admin.users.vendor.add-store', $vendor->id))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<select[^>]*id="store_module_id"[^>]*\bdisabled\b/s',
            $html,
            'the business type picker must start disabled until a zone is chosen'
        );
    }
}
