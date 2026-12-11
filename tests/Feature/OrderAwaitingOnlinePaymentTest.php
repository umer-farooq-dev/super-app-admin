<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\Order\OrderService;
use Tests\TestCase;

/**
 * The "switch to cash on delivery" rule on the admin order and parcel details pages, moved out of
 * two controllers into OrderService::isAwaitingOnlinePayment. Unsaved orders, so no database rows.
 */
class OrderAwaitingOnlinePaymentTest extends TestCase
{
    private function awaiting(string $method, string $status, ?int $offlineRows = null): bool
    {
        $order = new Order();
        $order->payment_method = $method;
        $order->order_status = $status;
        if ($offlineRows !== null) {
            $order->setRelation('offline_payments', collect(array_fill(0, $offlineRows, 1)));
        }

        return app(OrderService::class)->isAwaitingOnlinePayment($order);
    }

    public function test_cash_and_wallet_orders_never_wait_for_online_payment(): void
    {
        foreach (['pending', 'failed'] as $status) {
            $this->assertFalse($this->awaiting('cash_on_delivery', $status));
            $this->assertFalse($this->awaiting('wallet', $status));
        }
    }

    public function test_online_payment_is_awaited_only_while_pending_or_failed(): void
    {
        $this->assertTrue($this->awaiting('ssl_commerz', 'pending'));
        $this->assertTrue($this->awaiting('ssl_commerz', 'failed'));
        $this->assertFalse($this->awaiting('ssl_commerz', 'confirmed'));
        $this->assertFalse($this->awaiting('ssl_commerz', 'canceled'));
    }

    public function test_offline_payment_is_awaited_only_when_no_proof_was_submitted(): void
    {
        $this->assertTrue($this->awaiting('offline_payment', 'pending', 0));
        $this->assertFalse($this->awaiting('offline_payment', 'pending', 2));
        $this->assertFalse($this->awaiting('offline_payment', 'confirmed', 0));
    }
}
