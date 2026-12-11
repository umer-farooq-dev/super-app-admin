<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Store;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\Marketing\NewsletterService;
use App\Services\Order\OrderService;
use App\Services\Order\RefundService;
use App\Services\Store\StoreScheduleService;
use App\Services\Store\StoreService;
use App\Services\System\BusinessSettingService;
use App\Services\System\ModuleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Model queries that left the API, web and module controllers for services (doc section 147). Each move is proven identical by
 * AST; these check the services against hand-written SQL or a known row, and the write moves actually write.
 */
class NonPanelMovesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_newsletter_count_and_create_round_trip(): void
    {
        $svc = app(NewsletterService::class);
        $email = 'row7-'.uniqid().'@example.test';
        DB::table('newsletters')->where('email', $email)->delete();

        $this->assertSame(0, $svc->countByEmail($email));
        $svc->createFromInput(['email' => $email]);

        $this->assertSame(1, $svc->countByEmail($email));
        $this->assertSame(1, DB::table('newsletters')->where('email', $email)->count());
    }

    public function test_the_payment_order_lookups_and_the_callback_write(): void
    {
        $order = DB::table('orders')->where('user_id', '>', 0)->first();
        if (! $order) {
            $this->markTestSkipped('needs an order with a user');
        }
        $svc = app(OrderService::class);

        $this->assertSame((int) $order->id, (int) $svc->firstByIdAndUser($order->id, $order->user_id)?->id);
        $this->assertNull($svc->firstByIdAndUser($order->id, 0));

        $svc->setCallback($order->id, 'https://example.test/back?x=1');
        $this->assertSame('https://example.test/back?x=1', DB::table('orders')->where('id', $order->id)->value('callback'));
        $this->assertSame(1, DB::table('orders')->where('callback', 'https://example.test/back?x=1')->count());
    }

    public function test_the_repeat_series_container_is_created_linked_and_removed(): void
    {
        $store = Store::withoutGlobalScopes()->first();
        $orderRow = DB::table('orders')->whereNull('parent_order_id')->first();
        if (! $store || ! $orderRow) {
            $this->markTestSkipped('needs a store and an order');
        }
        $svc = app(OrderService::class);

        $container = $svc->createRepeatContainer($store, 'delivery', 'cash_on_delivery', 'weekly', '2030-01-01 10:00:00');
        $this->assertSame('weekly', DB::table('orders')->where('id', $container->id)->value('repeat_type'));
        $this->assertSame((int) $store->id, (int) DB::table('orders')->where('id', $container->id)->value('store_id'));

        $svc->attachToRepeatSeries($orderRow->id, 'weekly', $container->id, 3);
        $row = DB::table('orders')->where('id', $orderRow->id)->first();
        $this->assertSame((int) $container->id, (int) $row->parent_order_id);
        $this->assertSame('weekly', $row->repeat_type);
        $this->assertSame(Order::repeatDisplayId($container->id, 3), $row->display_id);

        $this->assertSame((int) $container->id, (int) $svc->findIgnoringScopesOrFail($container->id)->id);
        $svc->deleteIgnoringScopes($container->id);
        $this->assertSame(0, DB::table('orders')->where('id', $container->id)->count());
    }

    public function test_store_and_vendor_lookups_match_the_tables(): void
    {
        $store = DB::table('stores')->first();
        if (! $store) {
            $this->markTestSkipped('needs a store');
        }

        $this->assertSame((int) $store->id, (int) app(StoreService::class)->vendorAppFindStore($store->id)->id);
        $this->assertSame((int) $store->id, (int) app(StoreService::class)->findStoreById($store->id)->id);

        $stores = app(StoreService::class)->erpStoreCounts();
        $this->assertSame(DB::table('stores')->count(), (int) $stores->total);
        $this->assertSame(DB::table('stores')->where('status', 1)->count(), (int) $stores->approved);
        $this->assertSame(DB::table('refunds')->count(), app(RefundService::class)->erpRefundCount());
        $this->assertSame(
            DB::table('delivery_men')->whereNull('store_id')->whereNull('vendor_id')->where('earning', 0)->count(),
            app(DeliveryManService::class)->erpFreelancerCount()
        );
    }

    public function test_setting_slot_referral_and_module_zone_lookups_match_the_tables(): void
    {
        $setting = DB::table('business_settings')->first();
        $this->assertSame($setting->id, app(BusinessSettingService::class)->firstRowByKey($setting->key)->id);
        $this->assertNull(app(BusinessSettingService::class)->firstRowByKey('no-such-key-'.uniqid()));

        // Two slots that differ only by closing time: the lookup has to tell them apart.
        $storeId = DB::table('stores')->value('id');
        if ($storeId) {
            DB::table('store_schedule')->where('store_id', $storeId)->where('day', 6)->delete();
            $first = DB::table('store_schedule')->insertGetId(['store_id' => $storeId, 'day' => 6, 'opening_time' => '01:00:00', 'closing_time' => '02:00:00']);
            $second = DB::table('store_schedule')->insertGetId(['store_id' => $storeId, 'day' => 6, 'opening_time' => '01:00:00', 'closing_time' => '03:00:00']);
            $svc = app(StoreScheduleService::class);

            $this->assertSame((int) $first, (int) $svc->scheduledSlotId($storeId, 6, '01:00:00', '02:00:00'));
            $this->assertSame((int) $second, (int) $svc->scheduledSlotId($storeId, 6, '01:00:00', '03:00:00'));
            $this->assertNull($svc->scheduledSlotId($storeId, 6, '01:00:00', '04:00:00'));
        }

        $dm = DB::table('delivery_men')->whereNotNull('ref_code')->where('ref_code', '!=', '')->first();
        if ($dm) {
            $this->assertSame((int) $dm->id, (int) app(DeliveryManService::class)->findRiderByRefCode($dm->ref_code)?->id);
        }
        $this->assertNull(app(DeliveryManService::class)->findByRefCode('NO-SUCH-CODE-'.uniqid()));

        $mz = DB::table('module_zone')->first();
        if ($mz) {
            $this->assertTrue(app(ModuleService::class)->moduleServesZone($mz->module_id, $mz->zone_id));
            $this->assertFalse(app(ModuleService::class)->moduleServesZone($mz->module_id, 0));
        }
    }
}
