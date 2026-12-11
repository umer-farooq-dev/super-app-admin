<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A store under review keeps its dashboard and item management (decision #32); for a service
 * provider item management is service management -- the service list, its form and the
 * categories that form reads. QA asked for this one by name (Vendor-31), so it is pinned here:
 * VendorMiddleware::STORE_REVIEW_ROUTES names those routes one by one, because they share the
 * `vendor.service.` prefix with bookings and reports, which do wait for the admin.
 */
class ServiceUnderReviewTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $provider;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Service')) {
            $this->markTestSkipped('the Service addon is not published');
        }

        $template = Store::withoutGlobalScopes()->approved()
            ->whereHas('module', fn ($module) => $module->where('module_type', 'service'))
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved Service provider of an active vendor');
        }

        $this->vendor = Vendor::findOrFail($template->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        $provider = $template->replicate(['slug']);
        $provider->name = 'Pending Service Probe '.Str::random(6);
        $provider->slug = 'pending-service-probe-'.Str::random(8);
        $provider->email = 'pending-service-'.Str::random(8).'@example.test';
        $provider->phone = '+8801'.random_int(100000000, 999999999);
        $provider->store_business_model = 'commission';
        $provider->approval_status = Store::APPROVAL_PENDING;
        $provider->status = 0;
        $provider->save();
        $this->provider = $provider;
    }

    public function test_service_management_opens_while_the_provider_is_under_review(): void
    {
        foreach (['vendor.service.dashboard', 'vendor.service.list', 'vendor.service.add', 'vendor.service.pending-list'] as $route) {
            $this->onProvider()->get(route($route))->assertOk();
        }
    }

    /**
     * The way in is offered, not only reachable: the Catalog panel of the v2 sidebar carries the
     * service list and the add form. Asserted on the sidebar's own ids, not on the route url --
     * the dashboard's "top services" card links `vendor.service.list` too, which made an earlier
     * version of this pass while the sidebar was unusable.
     */
    public function test_the_catalogue_sidebar_is_offered_while_the_provider_is_under_review(): void
    {
        $this->onProvider()->get(route('vendor.service.dashboard'))->assertOk()
            ->assertSee('data-section="service"', false)
            ->assertSee('data-id="ssm-srv-list"', false)
            ->assertSee('data-id="ssm-srv-add"', false);
    }

    /**
     * ...and it is not switched off by CSS. The under-review rule in admin-v2.css makes every
     * section inert bar the dashboard and item management, which the three vendor sidebars each
     * name differently -- `catalog` for a store, `fleet` for a rental provider, `service` for a
     * service provider. `service` was left out, so the pages VendorMiddleware deliberately holds
     * open could not be clicked (Vendor-31). Read off the stylesheet because that is where the
     * list lives; nothing else validates these names.
     */
    public function test_the_under_review_rule_keeps_item_management_clickable_in_all_three_sidebars(): void
    {
        $css = file_get_contents(base_path('public/assets/admin/css/admin-v2.css'));

        $rule = Str::between($css, 'body.v2-chrome.store-review .v2-rail-btn[data-section]', '{');

        preg_match_all('/:not\(\[data-section="([a-z-]+)"\]\)/', $rule, $matches);

        foreach (['dashboard', 'catalog', 'fleet', 'service'] as $section) {
            $this->assertContains($section, $matches[1],
                "the under-review rule makes the '{$section}' section inert, so that sidebar's item management cannot be opened");
        }
    }

    /** Saving a service reaches the controller instead of the review gate's refusal. */
    public function test_saving_a_service_is_not_refused_by_the_review_gate(): void
    {
        $response = $this->onProvider()->post(route('vendor.service.store'), []);

        $this->assertNotSame(403, $response->getStatusCode());
    }

    public function test_the_rest_of_the_panel_still_waits_for_the_admin(): void
    {
        $this->onProvider()->get(route('vendor.service.booking.list'))->assertRedirect(route('vendor.dashboard'));
    }

    private function onProvider(): static
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            StoreContext::SESSION_KEY => $this->provider->id,
        ]);
    }
}
