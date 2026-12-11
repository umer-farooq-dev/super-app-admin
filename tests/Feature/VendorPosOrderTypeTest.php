<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\Order\OrderService;
use App\Services\System\BusinessSettingService;
use App\Support\Cache\ApiCache;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Vendor POS: Home delivery / Take away picker.
 *
 * QA saw a store with both switches on whose POS could only ever produce a take away: picking a
 * customer without pinning an address silently saved the order as take away. The POS now offers
 * both when the store AND the platform allow both, and a home delivery without a pinned address is
 * refused instead of being turned into a take away.
 */
class VendorPosOrderTypeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        StoreContext::forget();
        $this->platform(1, 1);
    }

    protected function tearDown(): void
    {
        StoreContext::forget();
        // The settings live in a shared cache too; drop the test's values before the rollback.
        ApiCache::forget('business_settings', 'all_data');
        BusinessSettingService::forgetCache();
        parent::tearDown();
    }

    private function platform(int $homeDelivery, int $takeaway): void
    {
        DB::table('business_settings')->where('key', 'home_delivery_status')->update(['value' => $homeDelivery]);
        DB::table('business_settings')->where('key', 'takeaway_status')->update(['value' => $takeaway]);
        ApiCache::forget('business_settings', 'all_data');
        BusinessSettingService::forgetCache();
    }

    private function service(): OrderService
    {
        return app(OrderService::class);
    }

    public function test_a_store_gets_only_the_types_both_it_and_the_platform_allow(): void
    {
        $both = new Store(['delivery' => 1, 'take_away' => 1]);
        $this->assertSame(['take_away', 'delivery'], $this->service()->posOrderTypes($both));
        $this->assertSame(['delivery'], $this->service()->posOrderTypes(new Store(['delivery' => 1, 'take_away' => 0])));

        $this->platform(1, 0);
        $this->assertSame(['delivery'], $this->service()->posOrderTypes($both));
    }

    public function test_the_picked_type_wins_and_take_away_is_the_default(): void
    {
        $both = new Store(['delivery' => 1, 'take_away' => 1]);

        session()->forget('order_type');
        $this->assertSame('take_away', $this->service()->posOrderType($both));

        session(['order_type' => 'delivery']);
        $this->assertSame('delivery', $this->service()->posOrderType($both));

        session(['order_type' => 'parcel']);
        $this->assertSame('take_away', $this->service()->posOrderType($both), 'a type the store does not offer falls back');
    }

    public function test_a_store_offering_only_one_type_keeps_the_old_implicit_rule(): void
    {
        session(['order_type' => 'delivery']);

        $this->assertNull($this->service()->posOrderType(new Store(['delivery' => 1, 'take_away' => 0])));
        $this->assertNull($this->service()->posOrderType(new Store(['delivery' => 0, 'take_away' => 1])));
    }

    /** A single-store owner whose store allows both types, logged into the panel. */
    private function actingOwner(): Store
    {
        $store = Store::query()->where('delivery', 1)->where('take_away', 1)->where('status', 1)
            ->whereIn('vendor_id', DB::table('stores')->select('vendor_id')->groupBy('vendor_id')->havingRaw('count(*) = 1'))
            ->first();
        $vendor = $store ? Vendor::find($store->vendor_id) : null;

        if (! $vendor) {
            $this->markTestSkipped('no single-store owner whose store allows both order types');
        }

        $this->actingAs($vendor, 'vendor')->withSession(['login_remember_token' => $vendor->login_remember_token]);

        return $store;
    }

    public function test_the_pos_screen_shows_both_types_with_take_away_picked(): void
    {
        $this->actingOwner();

        $html = $this->withSession(['order_type' => null])->get(route('vendor.pos.index'))->assertOk()->getContent();

        $this->assertStringContainsString('name="order_type" value="take_away" hidden checked', $html);
        $this->assertStringContainsString('name="order_type" value="delivery" hidden ', $html);
        $this->assertStringContainsString('id="pos-delivery-block"', $html);
    }

    public function test_the_picker_route_stores_an_allowed_type_and_refuses_any_other(): void
    {
        $this->actingOwner();

        $this->post(route('vendor.pos.order_type.set'), ['order_type' => 'delivery'])
            ->assertOk()->assertSessionHas('order_type', 'delivery');

        $this->withSession(['delivery_type' => 'express', 'delivery_type_charge' => 5])
            ->post(route('vendor.pos.order_type.set'), ['order_type' => 'take_away'])
            ->assertOk()->assertSessionHas('order_type', 'take_away')
            ->assertSessionMissing('delivery_type');

        $this->post(route('vendor.pos.order_type.set'), ['order_type' => 'parcel'])
            ->assertForbidden()->assertSessionHas('order_type', 'take_away');
    }

    public function test_a_home_delivery_without_a_pinned_address_is_refused_not_saved_as_take_away(): void
    {
        $store = $this->actingOwner();
        $userId = (int) DB::table('users')->value('id');
        $orders = DB::table('orders')->where('store_id', $store->id)->count();

        // Exactly the QA video: customer picked, address carries only their name and phone.
        $this->withSession([
            'order_type' => 'delivery',
            'cart' => [['id' => 1, 'quantity' => 1, 'price' => 20]],
            'address' => ['contact_person_name' => 'A', 'contact_person_number' => '1', 'latitude' => '', 'longitude' => '', 'distance' => 0],
        ])->get(route('vendor.pos.index'));

        $result = $this->service()->placePosOrder(['type' => 'cash', 'user_id' => $userId]);

        $this->assertSame(['refusal' => 'no_delivery_address'], $result);
        $this->assertSame($orders, DB::table('orders')->where('store_id', $store->id)->count());
    }
}
