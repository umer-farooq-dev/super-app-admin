<?php

namespace App\Traits\Order;

use App\Traits\Payment\CustomerTransactionsTrait;
use App\Services\Admin\AdminWalletService;
use App\Services\Admin\AdminService;
use App\Services\System\BusinessSettingService;

trait OrderRefundTrait
{
    use CustomerTransactionsTrait;

    public function refundBeforeDelivered($order)
    {
        $adminWallet = app(AdminWalletService::class)->findOrNew(app(AdminService::class)->findSuperAdmin()->id);
        if ($order->payment_method == 'cash_on_delivery') {
            return false;
        }
        if (($order->payment_status == 'paid')) {

            $adminWallet->digital_received = $adminWallet->digital_received - $order->order_amount;
            $adminWallet->save();
            if (app(BusinessSettingService::class)->value('wallet_add_refund', false) == 1 && $order->is_guest == 0) {
                $this->recordWalletTransaction($order->user_id, $order->order_amount, 'order_refund', $order->id);
            }
        } elseif (($order->payment_status == 'partially_paid')) {

            $adminWallet->digital_received = $adminWallet->digital_received - $order->partially_paid_amount;
            $adminWallet->save();
            if (app(BusinessSettingService::class)->value('wallet_add_refund', false) == 1 && $order->is_guest == 0) {
                $this->recordWalletTransaction($order->user_id, $order->partially_paid_amount, 'order_refund', $order->id);
            }
        }

        return true;
    }
}
