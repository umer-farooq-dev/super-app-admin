<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorConfig;
use App\Navigation\VendorNav;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * QA Vendor-59. Turning the website builder off must close the builder, not just hide its link.
 *
 * The Builder module guards its vendor routes with `module:custom_website`, which resolves through
 * `VendorNav::can()`. `custom_website` was a role key with no unit behind it, so there was no
 * condition to apply: `Helpers::employee_module_permission_check()` answers
 * `storeCapability() ?? true` for an owner, and the owner passed whatever the admin's or the
 * vendor's switch said. Both headers checked `check_website_builder_status()` before drawing the
 * link, so the link vanished and the URL kept working.
 *
 * It is now a unit whose `visible` closure is that same check, with a vendor-wide twin in
 * `applicable()` for the role form.
 */
class WebsiteBuilderAccessTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Builder')) {
            $this->markTestSkipped('the Builder addon is not published');
        }

        $store = Store::withoutGlobalScopes()->approved()
            ->whereHas('module', fn ($m) => $m->whereIn('module_type', ['grocery', 'food', 'pharmacy', 'ecommerce']))
            ->whereHas('vendor', fn ($v) => $v->where('status', 1))
            ->orderBy('id')->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs an approved store of a website-capable module');
        }

        $this->store = $store;
        $this->vendor = Vendor::findOrFail($store->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();
    }

    /** Both switches on, both off, and each one off on its own. */
    public function test_the_builder_opens_only_while_the_feature_is_on(): void
    {
        $route = route('vendor.builder.items.search');

        foreach ([
            'both on' => [1, 1, true],
            'admin off' => [0, 1, false],
            'vendor off' => [1, 0, false],
            'both off' => [0, 0, false],
        ] as $label => [$adminOn, $vendorOn, $shouldOpen]) {
            $this->setSwitches($adminOn, $vendorOn);

            $response = $this->asVendor()->get($route);
            $opened = $response->getStatusCode() === 200;

            $this->assertSame($shouldOpen, $opened,
                "{$label}: the builder must ".($shouldOpen ? 'open' : 'be refused')
                .", got ".$response->getStatusCode());
        }
    }

    /** can() is where the guard reads from, so pin it directly too. */
    public function test_can_custom_website_follows_the_switches(): void
    {
        $this->setSwitches(1, 1);
        $this->asVendor()->get(route('vendor.dashboard'));
        $this->assertTrue(VendorNav::can('custom_website'));

        $this->setSwitches(0, 1);
        $this->asVendor()->get(route('vendor.dashboard'));
        $this->assertFalse(VendorNav::can('custom_website'),
            'with the admin switch off the permission must not resolve, owner included');
    }

    /** With the feature off the role form must not offer the box either. */
    public function test_the_role_form_stops_offering_it_when_the_feature_is_off(): void
    {
        $this->setSwitches(1, 1);
        $this->assertStringContainsString('value="custom_website"',
            $this->asVendor()->get(route('vendor.custom-role.create'))->assertOk()->getContent());

        $this->setSwitches(0, 1);
        $this->assertStringNotContainsString('value="custom_website"',
            $this->asVendor()->get(route('vendor.custom-role.create'))->assertOk()->getContent());
    }

    private function setSwitches(int $admin, int $vendor): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['key' => 'admin_website_builder_status'],
            ['value' => $admin, 'updated_at' => now()]
        );
        VendorConfig::updateOrCreate(
            ['vendor_id' => $this->vendor->id],
            ['website_builder_status' => $vendor]
        );
        DB::table('store_configs')->updateOrInsert(
            ['store_id' => $this->store->id],
            ['website_builder_status' => $vendor, 'updated_at' => now()]
        );

        Helpers::clearBusinessSettingsCache();
        VendorNav::flush();
        StoreContext::forget();
    }

    private function asVendor(): self
    {
        $this->app['auth']->forgetGuards();
        VendorNav::flush();
        StoreContext::forget();

        return $this->actingAs(Vendor::findOrFail($this->vendor->id), 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            StoreContext::SESSION_KEY => $this->store->id,
        ]);
    }
}
