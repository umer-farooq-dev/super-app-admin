<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A store under review keeps its dashboard and item management (decision #32); for a rental
 * provider item management is vehicle management -- vehicles, their categories and brands. The
 * rest of the panel still waits for the admin.
 */
class RentalVehicleUnderReviewTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $provider;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon is not published');
        }

        $template = Store::withoutGlobalScopes()->approved()->withModuleType('rental')
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved Rental provider of an active vendor');
        }

        $this->vendor = Vendor::findOrFail($template->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        $provider = $template->replicate(['slug']);
        $provider->name = 'Pending Rental Probe '.Str::random(6);
        $provider->slug = 'pending-rental-probe-'.Str::random(8);
        $provider->email = 'pending-rental-'.Str::random(8).'@example.test';
        $provider->phone = '+8801'.random_int(100000000, 999999999);
        $provider->store_business_model = 'commission';
        $provider->approval_status = Store::APPROVAL_PENDING;
        $provider->status = 0;
        $provider->save();
        $this->provider = $provider;
    }

    public function test_vehicle_management_opens_while_the_provider_is_under_review(): void
    {
        foreach (['vendor.vehicle.list', 'vendor.vehicle.create', 'vendor.vehicle_category.list', 'vendor.vehicle_brand.list'] as $route) {
            $this->onProvider()->get(route($route))->assertOk();
        }
    }

    /** Saving a vehicle reaches the controller instead of the review gate's refusal. */
    public function test_saving_a_vehicle_is_not_refused_by_the_review_gate(): void
    {
        // An empty form: the controller's own validation answers, not the gate's 403.
        $this->onProvider()->postJson(route('vendor.vehicle.store'), [])->assertStatus(422);
    }

    /** A Rental or Service store is a "provider" in its own module, under review too. */
    public function test_the_review_notice_and_request_page_say_provider(): void
    {
        $this->onProvider()->get(route('vendor.providerDashboard'))->assertOk()
            ->assertSee('Your Provider Is Under Review')
            ->assertSee('View provider request')
            ->assertDontSee('Your Store Is Under Review');

        $this->onProvider()->get(route('vendor.business.stores.show', $this->provider->id))->assertOk()
            ->assertSee('Provider Details')
            ->assertDontSee('Store Details');
    }

    public function test_the_rest_of_the_panel_still_waits_for_the_admin(): void
    {
        $this->onProvider()->get(route('vendor.trip.list'))->assertRedirect(route('vendor.dashboard'));
    }

    private function onProvider(): static
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            StoreContext::SESSION_KEY => $this->provider->id,
        ]);
    }
}
