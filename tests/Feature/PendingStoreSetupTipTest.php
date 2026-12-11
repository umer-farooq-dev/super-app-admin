<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A pending store's dashboard points at the one menu it can use -- items, vehicles or services --
 * once each time the store is selected, until the admin approves or denies it.
 */
class PendingStoreSetupTipTest extends TestCase
{
    use DatabaseTransactions;

    private const KINDS = [
        'grocery' => ['addon' => null, 'route' => 'vendor.dashboard', 'section' => 'catalog', 'title' => 'Item setup'],
        'food' => ['addon' => null, 'route' => 'vendor.dashboard', 'section' => 'catalog', 'title' => 'Item setup'],
        'pharmacy' => ['addon' => null, 'route' => 'vendor.dashboard', 'section' => 'catalog', 'title' => 'Item setup'],
        'ecommerce' => ['addon' => null, 'route' => 'vendor.dashboard', 'section' => 'catalog', 'title' => 'Item setup'],
        'rental' => ['addon' => 'Rental', 'route' => 'vendor.providerDashboard', 'section' => 'fleet', 'title' => 'Vehicle setup'],
        'service' => ['addon' => 'Service', 'route' => 'vendor.service.dashboard', 'section' => 'service', 'title' => 'Service setup'],
    ];

    /** Once per selection: a reload does not show it again, switching away and back does. */
    public function test_a_pending_store_sees_the_tip_once_each_time_it_is_selected(): void
    {
        foreach ($this->kinds() as $kind => [$spec, $template]) {
            [$vendor, $store] = $this->copyOf($template, Store::APPROVAL_PENDING);
            $this->flushSession();

            $this->on($vendor, $store)->get(route($spec['route']))->assertOk()
                ->assertSee('id="pending-setup-tip"', false)
                ->assertSee('.v2-rail-btn[data-section="'.$spec['section'].'"]', false)
                ->assertSee($spec['title']);

            // A reload of the same store.
            $this->get(route($spec['route']))->assertOk()
                ->assertDontSee('id="pending-setup-tip"', false);

            // Away to the Business level and back through the store switcher.
            $this->get(route('vendor.switch', StoreContext::BUSINESS))->assertRedirect();
            $this->get(route('vendor.switch', $store->id))->assertRedirect(route('vendor.dashboard'));
            $this->get(route($spec['route']))->assertOk()
                ->assertSee('id="pending-setup-tip"', false);
        }
    }

    public function test_a_denied_or_approved_store_gets_no_tip(): void
    {
        foreach ($this->kinds() as $kind => [$spec, $template]) {
            foreach ([Store::APPROVAL_DENIED, Store::APPROVAL_APPROVED] as $status) {
                [$vendor, $store] = $this->copyOf($template, $status);
                $this->flushSession();

                // No setup tip of any kind: the dashboard's own first-visit one is gone (2026-11-18).
                $this->on($vendor, $store)->get(route($spec['route']))->assertOk()
                    ->assertDontSee('id="pending-setup-tip"', false)
                    ->assertDontSee('id="item-setup-tip"', false);
            }
        }
    }

    /** Each module with an approved store of an active vendor to copy; the rest are left out. */
    private function kinds(): array
    {
        $kinds = [];

        foreach (self::KINDS as $kind => $spec) {
            if ($spec['addon'] && ! addon_published_status($spec['addon'])) {
                continue;
            }

            $template = Store::withoutGlobalScopes()->approved()->withModuleType($kind)
                ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))->orderBy('id')->first();

            if ($template) {
                $kinds[$kind] = [$spec, $template];
            }
        }

        if ($kinds === []) {
            $this->markTestSkipped('dataset needs an approved store of an active vendor');
        }

        return $kinds;
    }

    private function copyOf(Store $template, string $status): array
    {
        $vendor = Vendor::findOrFail($template->vendor_id);
        $vendor->forceFill(['login_remember_token' => $vendor->login_remember_token ?: Str::random(40)])->saveQuietly();

        $store = $template->replicate(['slug']);
        $store->name = 'Setup Tip Probe '.Str::random(6);
        $store->slug = 'setup-tip-probe-'.Str::random(8);
        $store->email = 'setup-tip-'.Str::random(8).'@example.test';
        $store->phone = '+8801'.random_int(100000000, 999999999);
        $store->store_business_model = 'commission';
        $store->approval_status = $status;
        $store->status = $status === Store::APPROVAL_APPROVED ? 1 : 0;
        $store->save();

        return [$vendor, $store];
    }

    private function on(Vendor $vendor, Store $store): static
    {
        return $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            StoreContext::SESSION_KEY => $store->id,
        ]);
    }
}
