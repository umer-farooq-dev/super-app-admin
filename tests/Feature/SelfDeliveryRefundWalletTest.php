<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Store;
use App\Models\StoreWallet;
use App\Traits\Order\OrderTransactionsTrait;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * QA Vendor-56. What a refund gives back on a store that delivers for itself.
 *
 * The accrual is asymmetric by design and the reversal has to match it exactly:
 *
 *   self-delivery  -> the VENDOR wallet takes `delivery_charge + dm_tips`, the admin takes nothing
 *   otherwise      -> the ADMIN takes the delivery charge, the vendor takes nothing
 *
 * and `store_amount` always goes to the vendor.
 *
 * On refund the delivery money only comes back when the delivery never happened. That is what the
 * transaction's own status records: `refunded_with_delivery_charge` means the customer was given
 * the delivery money back, `refunded_without_delivery_charge` means they were not, because the
 * courier had already been. So:
 *
 *   refunded BEFORE delivery -> give the delivery money back, from whichever wallet booked it
 *   refunded AFTER  delivery -> the store keeps it; it was earned
 *
 * Two things were wrong in the before-delivery branch, and both are pinned here: the vendor kept
 * delivery money the customer had been refunded, and the admin was docked a delivery charge it had
 * never received.
 */
class SelfDeliveryRefundWalletTest extends TestCase
{
    use DatabaseTransactions;
    use OrderTransactionsTrait;

    /** An order whose transaction carries a delivery charge, on a store that delivers for itself. */
    private function selfDeliveryOrder(): ?Order
    {
        $transaction = OrderTransaction::where('delivery_charge', '>', 0)
            ->whereNotNull('order_id')
            ->orderByDesc('id')
            ->get()
            ->first(function (OrderTransaction $row) {
                $order = Order::withoutGlobalScopes()->with('store.vendor')->find($row->order_id);

                return $order?->store?->vendor !== null;
            });

        if (! $transaction) {
            return null;
        }

        $order = Order::withoutGlobalScopes()->with('store.vendor')->find($transaction->order_id);
        // Force the branch under test rather than hunting for a store already set this way.
        $order->store->forceFill(['self_delivery_system' => 1, 'store_business_model' => 'commission'])->saveQuietly();
        $order->setRelation('store', $order->store->fresh(['vendor']));

        return $order;
    }

    public function test_a_refund_before_delivery_takes_back_the_delivery_charge_and_tips(): void
    {
        $order = $this->selfDeliveryOrder();

        if (! $order) {
            $this->markTestSkipped('dataset needs an order transaction with a delivery charge');
        }

        $transaction = $order->transaction;
        // Anything that is not delivered / refund_requested means the courier never went.
        $order->forceFill(['order_status' => 'processing'])->saveQuietly();

        $wallet = StoreWallet::firstOrNew(['vendor_id' => $order->store->vendor_id]);
        $before = (float) ($wallet->total_earning ?? 0);

        $this->refundOrderTransaction($order->fresh(['store.vendor', 'transaction']));

        $after = (float) StoreWallet::where('vendor_id', $order->store->vendor_id)->value('total_earning');
        $expected = round($before - $transaction->store_amount - $transaction->delivery_charge - $transaction->dm_tips, 2);

        $this->assertSame($expected, round($after, 2),
            'a refund before delivery must give back the goods money AND the delivery charge and tips');
    }

    public function test_a_refund_after_delivery_leaves_the_delivery_charge_with_the_store(): void
    {
        $order = $this->selfDeliveryOrder();

        if (! $order) {
            $this->markTestSkipped('dataset needs an order transaction with a delivery charge');
        }

        $transaction = $order->transaction;
        // The courier went, so the customer is not refunded the delivery and the store keeps it.
        $order->forceFill(['order_status' => 'delivered'])->saveQuietly();

        $wallet = StoreWallet::firstOrNew(['vendor_id' => $order->store->vendor_id]);
        $before = (float) ($wallet->total_earning ?? 0);

        $this->refundOrderTransaction($order->fresh(['store.vendor', 'transaction']));

        $after = (float) StoreWallet::where('vendor_id', $order->store->vendor_id)->value('total_earning');

        $this->assertSame(round($before - $transaction->store_amount, 2), round($after, 2),
            'the delivery was made, so only the goods money comes back');
    }

    /** The admin must not be docked a delivery charge that went to a self-delivery store. */
    public function test_a_self_delivery_refund_does_not_touch_the_admin_delivery_charge(): void
    {
        $order = $this->selfDeliveryOrder();

        if (! $order) {
            $this->markTestSkipped('dataset needs an order transaction with a delivery charge');
        }

        $order->forceFill(['order_status' => 'processing'])->saveQuietly();

        $adminBefore = (float) \Illuminate\Support\Facades\DB::table('admin_wallets')->orderBy('id')->value('delivery_charge');

        $this->refundOrderTransaction($order->fresh(['store.vendor', 'transaction']));

        $adminAfter = (float) \Illuminate\Support\Facades\DB::table('admin_wallets')->orderBy('id')->value('delivery_charge');

        $this->assertSame(round($adminBefore, 2), round($adminAfter, 2),
            'the admin never received this delivery charge, so a refund must not deduct it');
    }
}
