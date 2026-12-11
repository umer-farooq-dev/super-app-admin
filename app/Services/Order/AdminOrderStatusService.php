<?php

namespace App\Services\Order;

use App\Events\Order\OrderRefundRequestReviewed;
use App\Events\Order\OrderStatusChanged;
use App\Models\Order;
use App\Services\BaseService;
use App\Services\DeliveryMan\DeliverymanLoyaltyPointHistoryService;
use App\Services\Payment\WalletTransactionService;
use App\Services\Store\StoreOrderQuotaService;
use App\Services\System\BusinessSettingService;
use App\Traits\Item\ItemStockTrait;

/**
 * An admin moving an order to a new status: the checks that refuse it, and everything a delivery, a refund or a
 * cancellation writes (order transaction, loyalty points, wallet refund, stock, counters). It was the 197-line body of
 * Admin\OrderController::status. Every message goes through $notify the moment it is raised, so the screen shows the
 * same toasts in the same order; no path returns anything else than "back".
 */
class AdminOrderStatusService extends BaseService
{
    use ItemStockTrait;

    /**
     * @param  array{order_status?: mixed, reason?: mixed, refund_method?: mixed, admin_note?: mixed, processing_time?: mixed}  $in
     * @param  callable(string, string): void  $notify  receives 'warning' | 'info' | 'success' and the text
     */
    public function change(?Order $order, array $in, callable $notify): void
    {
        $status = $in['order_status'] ?? null;

        if(!$order || (!$order->store && $order->order_type !='parcel') ){
            $notify('warning', translate('messages.You can not change the status of this order'));
            return;
        }

        if (in_array($order->order_status, ['refunded'])) {
            $notify('warning', translate('messages.You can not change the status of a completed order'));
            return;
        }

        if ($order->repeatLockBlocks($status)) {
            $notify('warning', $order->repeatLockMessage());
            return;
        }
        if (in_array($order->order_status, ['refund_requested']) && app(BusinessSettingService::class)->value('refund_active_status', false) == false) {
            $notify('warning', translate('Refund Option is not active. Please active it from Refund Settings'));
            return;
        }

        if ($order['delivery_man_id'] == null && $status == 'out_for_delivery') {
            $notify('warning', translate('messages.Please assign deliveryman first'));
            return;
        }

        if ($status == 'delivered' && $order['transaction_reference'] == null && !in_array($order['payment_method'], ['cash_on_delivery', 'wallet'])) {
            $notify('warning', translate('messages.Add your paymen ref first'));
            return;
        }
        if ($status == 'delivered') {
            if ($order->transaction  == null) {
                $unpaid_payment = app(OrderPaymentService::class)->findUnpaidForOrder($order->id)?->payment_method;
                $unpaid_pay_method = 'digital_payment';
                if($unpaid_payment){
                    $unpaid_pay_method = $unpaid_payment;
                }
                if ($order->payment_method == "cash_on_delivery" || $unpaid_pay_method == 'cash_on_delivery') {
                    if ($order->order_type == 'take_away') {
                        $ol = app(OrderTransactionService::class)->createOrderTransaction($order, 'store', null);
                    } else if ($order->delivery_man_id) {
                        $ol =  app(OrderTransactionService::class)->createOrderTransaction($order, 'deliveryman', null);
                    } else if ($order->user_id) {
                        $ol =  app(OrderTransactionService::class)->createOrderTransaction($order, false, null);
                    }
                } else {
                    $ol = app(OrderTransactionService::class)->createOrderTransaction($order, 'admin', null);
                }
                if (!$ol) {
                    $notify('warning', translate('messages.Faield to create order transaction'));
                    return;
                } else {
                    if($order->delivery_man_id){
                        app(DeliverymanLoyaltyPointHistoryService::class)->recordDeliverymanLoyaltyPoint(deliveryManId:$order->delivery_man_id, amount: $order->order_amount, transactionType:'earn_on_order_completion' ,pointConversionType :'credit', reference: $order->id);
                    }

                }
            } else if ($order->delivery_man_id) {
                $order->transaction->update(['delivery_man_id' => $order->delivery_man_id]);
            }

            $order->payment_status = 'paid';
            if ($order->delivery_man) {
                $dm = $order->delivery_man;
                $dm->increment('order_count');
                $dm->current_orders = $dm->current_orders > 1 ? $dm->current_orders - 1 : 0;
                $dm->save();
            }
            $order->details->each(function ($item, $key) {
                if ($item->item) {
                    $item->item->increment('order_count');
                }
            });
            $order?->customer?->increment('order_count');
            if ($order->store) {
                $order->store->increment('order_count');
            }
            if ($order->parcel_category) {
                $order->parcel_category->increment('orders_count');
            }

            app(OrderPaymentService::class)->markUnpaidOrderPaymentPaid(orderId: $order->id, paymentMethod: $order->payment_method);

        }
        else if ($status == 'refunded' && app(BusinessSettingService::class)->value('refund_active_status', false) == 1) {
            if ($order->payment_status == "unpaid") {
                $notify('warning', translate('messages.You can not refund a cod order'));
                return;
            }
            if (isset($order->delivered)) {
                $rt = app(OrderTransactionService::class)->refundOrderTransaction($order);
                if (!$rt) {
                    $notify('warning', translate('messages.Faield to create order transaction'));
                    return;
                }
            }
            $refund_method = ($in['refund_method'] ?? 'manual');
            $wallet_status = app(BusinessSettingService::class)->value('wallet_status', false);
            $refund_to_wallet = app(BusinessSettingService::class)->value('wallet_add_refund', false);
            if ($order->payment_status == "paid" && $wallet_status == 1 && $refund_to_wallet == 1) {
                // No delivery-related charge is refunded — base/surge (delivery_charge) and the
                // express/slightly-delay premium (delivery_type_charge) alike. Same fix as
                // RefundService::create() and OrderTransactionsTrait::refundOrderTransaction().
                $refund_amount = round($order->order_amount - $order->delivery_charge - $order->delivery_type_charge - $order->dm_tips, config('round_up_to_digit'));
                app(WalletTransactionService::class)->recordWalletTransaction($order->user_id, $refund_amount, 'order_refund', $order->id);
                $notify('info', translate('Refunded amount added to customer wallet'));
                $refund_method = 'wallet';
            } else {
                $notify('warning', translate('Customer Wallet Refund is not active. Please manage the refund amount manually'));
                $refund_method = ($in['refund_method'] ?? 'manual');
            }
            app(RefundService::class)->updateForOrder($order->id, [
                'order_status' => 'refunded',
                'admin_note' => ($in['admin_note'] ?? null),
                'refund_status' => 'approved',
                'refund_method' => $refund_method,
            ]);
            $order?->store ?   app(StoreOrderQuotaService::class)->increment($order?->store) : '';

            if ($order->delivery_man) {
                $dm = $order->delivery_man;
                $dm->current_orders = $dm->current_orders > 1 ? $dm->current_orders - 1 : 0;
                $dm->save();
            }

            rescue(fn () => OrderRefundRequestReviewed::dispatch(order: $order, approved: true));
        }
        else if ($status == 'canceled') {
            if (in_array($order->order_status, ['delivered', 'canceled', 'refund_requested', 'refunded'])) {
                $notify('warning', translate('messages.You can not cancel a completed order'));
                return;
            }

            $order->cancellation_reason = ($in['reason'] ?? null);
            $order->canceled_by = 'admin';

            $order?->store ?   app(StoreOrderQuotaService::class)->increment($order?->store) : '';


            $hasStock = config('module.' . $order->module->module_type)['stock'];
            $hasFlashDiscount = $order->flash_admin_discount_amount > 0 && $order->flash_store_discount_amount > 0;

            if ($hasStock || $hasFlashDiscount) {
                foreach ($order->details as $detail) {

                    if ($hasStock) {
                        $variant = json_decode($detail->variation, true);
                        $variantType = !empty($variant) ? $variant[0]['type'] : null;
                        self::updateItemStock($detail->stockItem($order), -$detail->quantity, $variantType)?->save();
                    }

                    if ($hasFlashDiscount) {
                        self::updateFlashSaleStock($detail->item, $detail->quantity, true)?->save();
                    }
                }
            }



            if ($order->delivery_man) {
                $dm = $order->delivery_man;
                $dm->current_orders = $dm->current_orders > 1 ? $dm->current_orders - 1 : 0;
                $dm->save();
            }
            if($order->is_guest == 0){

                app(OrderTransactionService::class)->refundBeforeDelivered($order);
            }
        }
        else if ( $order->order_type != 'parcel' && in_array($status, ['picked_up']) ) {
            app(DeliveryVerificationOtpService::class)->send($order);
        }
        $order->order_status = $status;
        if($status == 'processing') {
            $order->processing_time = (($in['processing_time'] ?? null)) ? ($in['processing_time'] ?? null) : explode('-', $order['store']['delivery_time'])[0];
        }
        $order[$status] = now();
        $order->save();

        OrderStatusChanged::dispatch($order, OrderStatusChanged::ACTOR_ADMIN);

        $notify('success', translate('messages.Order status updated'));
        return;
    }
}
