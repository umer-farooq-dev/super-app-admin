<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\Order\OrderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Delivery men belong to the VENDOR and work in one zone (plan decision #33, revised 2026-10-18).
 * There is no store assignment: a courier carries the orders of every store of their vendor that
 * sits in their zone and runs its own delivery. The zone decides, when orders are matched.
 */
class VendorWideDeliveryManTest extends TestCase
{
    use DatabaseTransactions;

    private Store $storeA;

    private Store $storeB;

    private Store $otherZone;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()->approved()->runsOwnDelivery()
            ->whereNotNull('zone_id')->whereNotNull('vendor_id')->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved self-delivery store with a vendor and a zone');
        }

        $otherZoneId = DB::table('zones')->where('id', '!=', $template->zone_id)->value('id');

        if (! $otherZoneId) {
            $this->markTestSkipped('dataset needs a second zone');
        }

        $this->storeA = $template;
        $this->storeB = $this->siblingStore($template, $template->zone_id);
        $this->otherZone = $this->siblingStore($template, $otherZoneId);
    }

    public function test_the_eligible_stores_are_the_vendors_self_delivery_stores(): void
    {
        $ids = $this->service()->eligibleStores($this->storeA->vendor_id)->pluck('id')->all();

        $this->assertContains($this->storeA->id, $ids);
        $this->assertContains($this->storeB->id, $ids);
        $this->assertContains($this->otherZone->id, $ids);

        $foreign = Store::withoutGlobalScopes()->where('vendor_id', '!=', $this->storeA->vendor_id)->value('id');
        $this->assertNotContains($foreign, $ids);
    }

    public function test_a_store_that_does_not_deliver_for_itself_is_not_eligible(): void
    {
        $this->storeB->forceFill(['self_delivery_system' => 0])->saveQuietly();

        $this->assertNotContains($this->storeB->id, $this->service()->eligibleStores($this->storeA->vendor_id)->pluck('id')->all());
    }

    public function test_a_pending_store_is_not_eligible(): void
    {
        $this->storeB->forceFill(['approval_status' => Store::APPROVAL_PENDING])->saveQuietly();

        $this->assertNotContains($this->storeB->id, $this->service()->eligibleStores($this->storeA->vendor_id)->pluck('id')->all());
    }

    /** The flag is shared schema; a module that sells no items has nothing to deliver. */
    public function test_a_non_delivery_module_store_is_not_eligible_even_with_the_flag_on(): void
    {
        $moduleId = DB::table('modules')->where('module_type', 'rental')->value('id');

        if (! $moduleId) {
            $this->markTestSkipped('dataset needs a rental module');
        }

        $this->storeB->forceFill(['module_id' => $moduleId, 'self_delivery_system' => 1])->saveQuietly();

        $this->assertNotContains($this->storeB->id, $this->service()->eligibleStores($this->storeA->vendor_id)->pluck('id')->all());
        $this->assertFalse(DeliveryMan::forStore($this->storeB->id)->whereKey($this->courier()->id)->exists());
    }

    public function test_a_courier_serves_every_self_delivery_store_of_the_vendor_in_their_zone(): void
    {
        $courier = $this->courier();

        $this->assertTrue(DeliveryMan::forStore($this->storeA->id)->whereKey($courier->id)->exists());
        $this->assertTrue(DeliveryMan::forStore($this->storeB->id)->whereKey($courier->id)->exists());
    }

    public function test_a_courier_does_not_serve_a_store_in_another_zone(): void
    {
        $this->assertFalse(DeliveryMan::forStore($this->otherZone->id)->whereKey($this->courier()->id)->exists());
    }

    public function test_a_courier_does_not_serve_another_vendors_store_in_the_same_zone(): void
    {
        $foreignVendor = Vendor::where('id', '!=', $this->storeA->vendor_id)->value('id');

        if (! $foreignVendor) {
            $this->markTestSkipped('dataset needs a second vendor');
        }

        $this->storeB->forceFill(['vendor_id' => $foreignVendor])->saveQuietly();

        $this->assertFalse(DeliveryMan::forStore($this->storeB->id)->whereKey($this->courier()->id)->exists());
    }

    public function test_a_store_that_stops_delivering_for_itself_loses_its_couriers(): void
    {
        $courier = $this->courier();
        $this->storeB->forceFill(['self_delivery_system' => 0])->saveQuietly();

        $this->assertFalse(DeliveryMan::forStore($this->storeB->id)->whereKey($courier->id)->exists());
    }

    public function test_moving_a_courier_to_another_zone_moves_the_stores_they_serve(): void
    {
        $courier = $this->courier();

        $this->service()->update($courier->id, ['zone_id' => $this->otherZone->zone_id, 'f_name' => 'Probe'], ['vendor_id' => $this->storeA->vendor_id]);

        $this->assertFalse(DeliveryMan::forStore($this->storeA->id)->whereKey($courier->id)->exists());
        $this->assertTrue(DeliveryMan::forStore($this->otherZone->id)->whereKey($courier->id)->exists());
    }

    public function test_every_courier_of_a_vendor_is_listed_at_the_business_level(): void
    {
        $here = $this->courier();
        $there = $this->courier($this->otherZone->zone_id);

        $ids = $this->service()->getPanelList(['vendor_id' => $this->storeA->vendor_id], ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($here->id, $ids);
        $this->assertContains($there->id, $ids);
    }

    public function test_the_app_lists_orders_of_every_eligible_store_in_the_couriers_zone_only(): void
    {
        $courier = $this->courier();
        $inZone = $this->confirmedOrder($this->storeB);
        $elsewhere = $this->confirmedOrder($this->otherZone);

        $ids = app(OrderService::class)->getDeliveryManAssignableList($courier, ['per_page' => 500, 'page' => 1])->pluck('id')->all();

        $this->assertContains($inZone->id, $ids);
        $this->assertNotContains($elsewhere->id, $ids);
    }

    /** The order id comes from the app; a courier cannot accept an order their list never offered. */
    public function test_a_courier_cannot_accept_an_order_outside_their_zone(): void
    {
        // Offline, so an order that passes the zone check stops on the next one instead.
        $courier = $this->courier();
        $courier->forceFill(['active' => 0])->saveQuietly();

        $refused = app(OrderService::class)->acceptForDeliveryMan($courier, ['order_id' => $this->confirmedOrder($this->otherZone)->id]);
        $passed = app(OrderService::class)->acceptForDeliveryMan($courier, ['order_id' => $this->confirmedOrder($this->storeB)->id]);

        $this->assertSame('order', data_get($refused, 'errors.0.code') ?? data_get($refused, 'code'), json_encode($refused));
        $this->assertSame('active_status', data_get($passed, 'errors.0.code') ?? data_get($passed, 'code'), json_encode($passed));
    }

    public function test_the_push_topic_is_the_vendors_couriers_in_the_zone(): void
    {
        $courier = $this->courier();

        $this->assertSame(
            DeliveryMan::vendorTopic($this->storeA->vendor_id, $this->storeA->zone_id),
            $this->service()->notificationTopics($courier, 'is_delivery')['topic']
        );
    }

    public function test_the_app_adds_a_courier_with_a_zone_and_no_store_from_the_business_level(): void
    {
        $vendor = Vendor::findOrFail($this->storeA->vendor_id);
        $vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();
        $headers = ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
        $email = 'api-courier-'.Str::random(8).'@example.test';

        $this->postJson('/api/v1/vendor/delivery-man/store', [
            'f_name' => 'Api', 'l_name' => 'Courier', 'email' => $email,
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'password' => 'Secret#12345', 'zone_id' => $this->storeA->zone_id,
        ], $headers)->assertSuccessful();

        $row = DeliveryMan::withoutGlobalScopes()->where('email', $email)->firstOrFail();
        $this->assertSame((int) $vendor->id, (int) $row->vendor_id);
        $this->assertSame((int) $this->storeA->zone_id, (int) $row->zone_id);
        $this->assertNull($row->store_id);

        $this->postJson('/api/v1/vendor/delivery-man/store', [
            'f_name' => 'No', 'email' => 'api-courier-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6), 'password' => 'Secret#12345',
        ], $headers)->assertStatus(422);
    }

    /** The platform's own riders stay the platform's: no vendor. */
    public function test_zone_wise_couriers_are_untouched(): void
    {
        $this->assertSame(0, DeliveryMan::withoutGlobalScopes()->where('type', 'zone_wise')->whereNotNull('vendor_id')->count());
    }

    private function service(): DeliveryManService
    {
        return app(DeliveryManService::class);
    }

    private function courier(?int $zoneId = null): DeliveryMan
    {
        return $this->service()->create([
            'f_name' => 'Probe', 'l_name' => 'Courier',
            'email' => 'courier-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_number' => 'ID-'.Str::random(6), 'identity_type' => 'nid',
            'password' => 'Secret#12345',
            'vendor_id' => $this->storeA->vendor_id,
            'zone_id' => $zoneId ?? $this->storeA->zone_id,
        ]);
    }

    /** Another approved store for the same vendor, in the given zone. */
    private function siblingStore(Store $template, int $zoneId): Store
    {
        $store = $template->replicate(['slug']);
        $store->name = 'DM Probe '.Str::random(6);
        $store->slug = 'dm-probe-'.Str::random(8);
        $store->email = 'dm-probe-'.Str::random(8).'@example.test';
        $store->phone = '+8801'.random_int(100000000, 999999999);
        $store->zone_id = $zoneId;
        $store->approval_status = Store::APPROVAL_APPROVED;
        $store->status = 1;
        $store->save();

        return $store;
    }

    private function confirmedOrder(Store $store): Order
    {
        $raw = (array) DB::table('orders')->where('order_type', 'delivery')->orderBy('id')->first();

        if ($raw === []) {
            $this->markTestSkipped('dataset needs a delivery order to copy');
        }

        unset($raw['id']);
        $raw = array_merge($raw, [
            'store_id' => $store->id, 'zone_id' => $store->zone_id, 'module_id' => $store->module_id,
            'order_status' => 'confirmed', 'delivery_man_id' => null, 'scheduled' => 0,
            'payment_method' => 'digital_payment', 'dm_vehicle_id' => null,
            'created_at' => now(), 'updated_at' => now(), 'schedule_at' => now(),
        ]);

        return Order::withoutGlobalScopes()->findOrFail(DB::table('orders')->insertGetId($raw));
    }
}
