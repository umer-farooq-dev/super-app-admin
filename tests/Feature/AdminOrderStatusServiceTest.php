<?php

namespace Tests\Feature;

use App\Events\Order\OrderRefundRequestReviewed;
use App\Events\Order\OrderStatusChanged;
use App\Models\Order;
use App\Services\Order\AdminOrderStatusService;
use App\Services\Order\DeliveryVerificationOtpService;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * What an admin status change does, pinned on real dev orders inside a rolled-back transaction (AdminOrderStatusService, from
 * Admin\OrderController::status). The full old-against-new comparison of 43 scenarios was run when the code moved (doc section 162).
 */
class AdminOrderStatusServiceTest extends TestCase
{
    use DatabaseTransactions;

    public static array $otp = [];

    private function ids(): array
    {
        $a = DB::table('orders as o')->join('modules as m', 'm.id', '=', 'o.module_id')->where('o.order_type', 'delivery')->where('o.is_guest', 0)
            ->whereNotNull('o.delivery_man_id')->whereIn('m.module_type', ['grocery', 'pharmacy', 'ecommerce'])
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('order_details as d')->whereColumn('d.order_id', 'o.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('order_details as d')->leftJoin('items as i', 'i.id', '=', 'd.item_id')->whereColumn('d.order_id', 'o.id')->whereNull('i.id'))
            ->value('o.id');
        $b = DB::table('orders as o')->join('modules as m', 'm.id', '=', 'o.module_id')->where('o.order_type', 'delivery')->where('o.is_guest', 0)
            ->whereNull('o.delivery_man_id')->where('m.module_type', 'food')->value('o.id');
        if (! $a || ! $b) {
            $this->markTestSkipped('needs a stock-module delivery order with a delivery man and a food order without one');
        }

        return [$a, $b];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([OrderStatusChanged::class, OrderRefundRequestReviewed::class, \App\Events\Wallet\LoyaltyPointsEarned::class, \App\Events\Account\DeliveryManLoyaltyPointsChanged::class]);
        self::$otp = [];
        $this->app->instance(DeliveryVerificationOtpService::class, new class extends DeliveryVerificationOtpService {
            public function send($order)
            {
                AdminOrderStatusServiceTest::$otp[] = $order->id;
            }
        });
    }

    private function change(int $id, array $in, array $orderFields = [], array $settings = []): array
    {
        if ($orderFields) {
            DB::table('orders')->where('id', $id)->update($orderFields);
        }
        foreach ($settings as $key => $value) {
            app(BusinessSettingService::class)->saveValue($key, $value);
        }
        \App\Support\Cache\ApiCache::bustAll();

        // The module scope the CurrentModule middleware sets for the panel request.
        $module = \App\Models\Module::find(DB::table('orders')->where('id', $id)->value('module_id'));
        config(['module.current_module_id' => $module->id, 'module.current_module_type' => $module->module_type, 'module.current_module_name' => $module->module_name]);

        $notices = [];
        app(AdminOrderStatusService::class)->change(
            app(\App\Services\Order\OrderService::class)->adminStatusTarget($id),
            $in,
            function ($type, $message) use (&$notices) {
                $notices[] = $type.':'.$message;
            }
        );

        return $notices;
    }

    public function test_the_refusals_leave_the_order_alone(): void
    {
        [$a, $b] = $this->ids();
        $warn = fn (string $key) => ['warning:'.translate($key)];

        $this->assertSame($warn('messages.You can not change the status of this order'), $this->changeMissing());
        $this->assertSame($warn('messages.You can not change the status of a completed order'), $this->change($a, ['order_status' => 'canceled', 'reason' => 'r'], ['order_status' => 'refunded']));
        $this->assertSame($warn('messages.You can not cancel a completed order'), $this->change($a, ['order_status' => 'canceled', 'reason' => 'r'], ['order_status' => 'delivered']));
        $this->assertSame($warn('messages.Please assign deliveryman first'), $this->change($b, ['order_status' => 'out_for_delivery']));
        $this->assertSame($warn('messages.Add your paymen ref first'), $this->change($a, ['order_status' => 'delivered'], ['payment_method' => 'ssl_commerz_payment', 'transaction_reference' => null, 'order_status' => 'handover']));
        $this->assertSame($warn('messages.You can not refund a cod order'), $this->change($a, ['order_status' => 'refunded'], ['payment_status' => 'unpaid', 'order_status' => 'delivered'], ['refund_active_status' => 1]));
        $this->assertSame($warn('Refund Option is not active. Please active it from Refund Settings'), $this->change($a, ['order_status' => 'confirmed'], ['order_status' => 'refund_requested'], ['refund_active_status' => 0]));

        $this->assertSame('refund_requested', DB::table('orders')->where('id', $a)->value('order_status'), 'a refusal changes nothing');
        Event::assertNotDispatched(OrderStatusChanged::class);
    }

    private function changeMissing(): array
    {
        $notices = [];
        app(AdminOrderStatusService::class)->change(null, ['order_status' => 'confirmed'], function ($type, $message) use (&$notices) {
            $notices[] = $type.':'.$message;
        });

        return $notices;
    }

    public function test_a_plain_status_moves_the_order_stamps_it_and_tells_the_customer_once(): void
    {
        [, $b] = $this->ids();

        $this->assertSame(['success:'.translate('messages.Order status updated')], $this->change($b, ['order_status' => 'processing', 'processing_time' => 25], ['order_status' => 'confirmed']));

        $row = DB::table('orders')->where('id', $b)->first();
        $this->assertSame('processing', $row->order_status);
        $this->assertSame('25', (string) $row->processing_time);
        $this->assertNotNull($row->processing);
        Event::assertDispatchedTimes(OrderStatusChanged::class, 1);
    }

    public function test_delivering_a_cash_order_creates_its_transaction_and_marks_it_paid(): void
    {
        [$a] = $this->ids();
        DB::table('order_transactions')->where('order_id', $a)->delete();

        $this->assertSame(['success:'.translate('messages.Order status updated')], $this->change($a, ['order_status' => 'delivered'], ['payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'transaction_reference' => null, 'order_status' => 'picked_up']));

        $this->assertSame('paid', DB::table('orders')->where('id', $a)->value('payment_status'));
        $this->assertSame(1, DB::table('order_transactions')->where('order_id', $a)->count());
    }

    public function test_a_wallet_refund_does_not_return_delivery_charges_or_tips(): void
    {
        [$a] = $this->ids();
        $userId = DB::table('orders')->where('id', $a)->value('user_id');
        $before = (float) DB::table('users')->where('id', $userId)->value('wallet_balance');

        $notices = $this->change($a, ['order_status' => 'refunded'], ['payment_status' => 'paid', 'order_status' => 'refund_requested', 'order_amount' => 250.55, 'delivery_charge' => 20, 'delivery_type_charge' => 3, 'dm_tips' => 5],
            ['refund_active_status' => 1, 'wallet_status' => 1, 'wallet_add_refund' => 1]);

        $this->assertSame(['info:'.translate('Refunded amount added to customer wallet'), 'success:'.translate('messages.Order status updated')], $notices);
        $this->assertEquals(round($before + 222.55, 2), round((float) DB::table('users')->where('id', $userId)->value('wallet_balance'), 2));
        Event::assertDispatched(OrderRefundRequestReviewed::class);
    }

    public function test_cancelling_records_who_and_why_and_puts_the_stock_back(): void
    {
        [$a] = $this->ids();
        $line = DB::table('order_details')->where('order_id', $a)->whereNotNull('item_id')->first();
        $stockBefore = $line ? DB::table('items')->where('id', $line->item_id)->value('stock') : null;

        $this->assertSame(['success:'.translate('messages.Order status updated')], $this->change($a, ['order_status' => 'canceled', 'reason' => 'out of stock'], ['order_status' => 'pending']));

        $row = DB::table('orders')->where('id', $a)->first();
        $this->assertSame('admin', $row->canceled_by);
        $this->assertSame('out of stock', $row->cancellation_reason);
        if ($line && $stockBefore !== null) {
            $this->assertEquals($stockBefore + $line->quantity, DB::table('items')->where('id', $line->item_id)->value('stock'));
        }
    }

    public function test_picked_up_sends_the_delivery_code_for_a_delivery_order_only(): void
    {
        [$a] = $this->ids();

        $this->change($a, ['order_status' => 'picked_up'], ['order_status' => 'handover']);

        $this->assertSame([$a], self::$otp);
    }
}
