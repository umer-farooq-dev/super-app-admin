<?php

namespace Tests\Feature;

use App\Events\Account\DeliveryManCashPaidOnline;
use App\Events\Order\OrderPaidOnline;
use App\Models\AccountTransaction;
use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Modules\Rental\Entities\PartialPayment;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Events\TripPaymentStatusChanged;
use RuntimeException;
use Tests\TestCase;

class PaymentHookNotificationFailureTest extends TestCase
{
    use DatabaseTransactions;

    private bool $brokenListenerRan = false;

    public function test_a_broken_order_notification_does_not_fail_the_paid_order_callback(): void
    {
        // Not a cancelled one: order_place() refuses to confirm an order the customer already
        // cancelled, so that fixture would never reach the notification this test is about.
        $order = Order::where('payment_status', 'unpaid')
            ->where('payment_method', '!=', 'partial_payment')
            ->where('order_status', '!=', 'canceled')
            ->first();

        if (! $order) {
            $this->markTestSkipped('dataset has no unpaid order');
        }

        $this->breakListenersOf(OrderPaidOnline::class);

        order_place((object) ['attribute_id' => $order->id, 'payment_method' => 'stripe']);

        $order->refresh();
        $this->assertTrue($this->brokenListenerRan, 'the paid order callback never dispatched OrderPaidOnline');
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
    }

    public function test_a_broken_trip_notification_still_settles_the_partial_payment(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('Rental addon is not published');
        }

        $trip = Trips::where('payment_method', '!=', 'partial_payment')->first();

        if (! $trip) {
            $this->markTestSkipped('dataset has no trip');
        }

        $trip->forceFill(['payment_status' => 'unpaid'])->saveQuietly();
        PartialPayment::where('trip_id', $trip->id)->delete();
        $partial = PartialPayment::create(['trip_id' => $trip->id, 'amount' => 10, 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment']);
        $this->breakListenersOf(TripPaymentStatusChanged::class);

        trip_payment_success((object) ['attribute_id' => $trip->id, 'payment_method' => 'stripe', 'transaction_ref' => 'txn-test']);

        $this->assertTrue($this->brokenListenerRan, 'the trip payment callback never dispatched TripPaymentStatusChanged');
        $this->assertSame('paid', $trip->refresh()->payment_status);
        $this->assertSame('paid', $partial->refresh()->payment_status);
    }

    public function test_a_broken_cash_notification_does_not_fail_the_collect_cash_callback(): void
    {
        $deliveryMan = DeliveryMan::withoutGlobalScope('delivery_only')->first();

        if (! $deliveryMan || ! Admin::where('role_id', 1)->exists()) {
            $this->markTestSkipped('dataset has no delivery man or no super admin');
        }

        $this->breakListenersOf(DeliveryManCashPaidOnline::class);
        $transactions = AccountTransaction::where('from_type', 'deliveryman')->where('from_id', $deliveryMan->id)->count();

        $result = collect_cash_success((object) [
            'attribute' => 'deliveryman_collect_cash_payments',
            'attribute_id' => $deliveryMan->id,
            'payment_method' => 'stripe',
            'payment_amount' => 0,
        ]);

        $this->assertTrue($this->brokenListenerRan, 'the collect cash callback never dispatched DeliveryManCashPaidOnline');
        $this->assertTrue($result);
        $this->assertSame($transactions + 1, AccountTransaction::where('from_type', 'deliveryman')->where('from_id', $deliveryMan->id)->count());
    }

    private function breakListenersOf(string $event): void
    {
        Event::listen($event, function () {
            $this->brokenListenerRan = true;

            throw new RuntimeException('listener broke');
        });
    }
}
