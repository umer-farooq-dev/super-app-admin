<?php

namespace Tests\Feature;

use App\Events\Order\OrderPaidOnline;
use App\Models\Order;
use App\Models\PaymentRequest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Razorpay captures a UPI payment as soon as the customer authorises it, so a confirmation can
 * reach order_place() after the customer has already cancelled the order it belongs to.
 */
class PaidAfterCancelTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_payment_that_lands_after_the_cancellation_does_not_revive_the_order(): void
    {
        Event::fake([OrderPaidOnline::class]);
        $order = $this->order(['order_status' => 'canceled', 'payment_status' => 'unpaid']);

        order_place((object) ['attribute_id' => $order->id, 'payment_method' => 'razor_pay', 'transaction_id' => 'pay_LATE']);

        $order->refresh();
        $this->assertSame('canceled', $order->order_status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('pay_LATE', $order->transaction_reference);
        Event::assertNotDispatched(OrderPaidOnline::class);
    }

    public function test_the_same_payment_reported_twice_only_pays_the_order_once(): void
    {
        Event::fake([OrderPaidOnline::class]);
        $order = $this->order(['order_status' => 'failed', 'payment_status' => 'unpaid']);

        order_place((object) ['attribute_id' => $order->id, 'payment_method' => 'razor_pay']);
        order_place((object) ['attribute_id' => $order->id, 'payment_method' => 'razor_pay']);

        $this->assertSame('confirmed', $order->refresh()->order_status);
        Event::assertDispatchedTimes(OrderPaidOnline::class, 1);
    }

    /**
     * The new branch in cancel() must not disturb a genuine cancellation: with no Razorpay order
     * id on the request there is nothing to check, so the customer still gets the failure page
     * and the payment stays unpaid.
     */
    public function test_a_cancel_without_a_razorpay_order_id_still_reports_failure(): void
    {
        $order = $this->order(['order_status' => 'failed', 'payment_status' => 'unpaid']);

        $paymentRequest = new PaymentRequest();
        $paymentRequest->forceFill([
            'payment_amount' => $order->order_amount,
            'currency_code' => 'INR',
            'success_hook' => 'order_place',
            'failure_hook' => 'order_failed',
            'attribute' => 'order',
            'attribute_id' => $order->id,
            'payment_platform' => 'app',
            'is_paid' => 0,
        ])->save();

        // Cast: HasUuidTrait puts a Uuid object on a freshly created model, and route() drops a
        // non-stringable object instead of putting it in the query string.
        $this->get(route('razor-pay.cancel', ['payment_id' => (string) $paymentRequest->id]))
            ->assertRedirect();

        $this->assertSame(0, (int) $paymentRequest->refresh()->is_paid);
        $this->assertSame('failed', $order->refresh()->order_status);
        $this->assertSame('unpaid', $order->payment_status);
    }

    private function order(array $state): Order
    {
        $order = Order::Notpos()->first();

        if (! $order) {
            $this->markTestSkipped('dataset has no order');
        }

        $order->forceFill($state + ['payment_method' => 'digital_payment', 'transaction_reference' => null])->saveQuietly();

        return $order;
    }
}
