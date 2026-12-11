<?php

namespace App\Services\Order;

use App\Models\Refund;
use App\Traits\System\UploadsImageCollectionTrait;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;
use App\Events\Order\OrderRefundRequested;

class RefundService extends BaseService
{
    use UploadsImageCollectionTrait;

    private const IMAGE_DIR = 'refund/';

    public function findRefundable(array $filters = []): mixed
    {
        return app(OrderService::class)->findRefundable($filters['user_id'] ?? null, $filters['order_id'] ?? null);
    }

    public function create(mixed $order, array $data = []): Refund
    {
        $refund = new Refund;
        $refund->order_id = $order->id;
        $refund->user_id = $order->user_id;
        $refund->order_status = $order->order_status;
        $refund->refund_status = 'pending';
        $refund->refund_method = $data['refund_method'] ?? 'wallet';
        $refund->customer_reason = $data['customer_reason'] ?? null;
        $refund->customer_note = $data['customer_note'] ?? null;
        // No delivery-related charge is refunded — base, surge (folded into delivery_charge) and
        // the express/slightly-delay premium (its own delivery_type_charge column) alike.
        // Deducting delivery_charge alone left delivery_type_charge untouched, so an express
        // order's refund came out too HIGH by exactly the premium the customer paid for and
        // received (TC_357) — the two live in separate columns and the old formula only read one.
        $refund->refund_amount = round(
            $order->order_amount - $order->delivery_charge - $order->delivery_type_charge - $order->dm_tips,
            config('round_up_to_digit')
        );
        $refund->image = json_encode($this->uploadImageCollection($data['images'] ?? [], self::IMAGE_DIR));

        $order->order_status = 'refund_requested';
        $order->refund_requested = now();

        DB::transaction(function () use ($refund, $order) {
            $refund->save();
            $order->save();
        });

        OrderRefundRequested::dispatch($order);

        return $refund;
    }

    /**
     * Write the admin's decision onto an order's refund row.
     *
     * A query-builder `update()`, so it fires no model events -- which is what both the approve and
     * the reject path did inline.
     */
    public function updateForOrder(mixed $orderId, array $data): void
    {
        Refund::where('order_id', $orderId)->update($data);
    }

    /** ERP feed: one page of refunds with order, customer and store. */
    public function erpRefundPage($perPage)
    {
        return Refund::with([
            'order:id,user_id,store_id,order_amount,order_status',
            'order.customer:id,f_name,l_name,email,phone',
            'order.store:id,name',
        ])
            ->select([
                'id', 'order_id', 'user_id',
                'refund_amount', 'refund_status', 'refund_method',
                'customer_reason', 'customer_note',
                'admin_note', 'image',
                'created_at', 'updated_at',
            ])
            ->orderBy('id', 'desc')
            ->paginate($perPage);
    }

    /** ERP feed: one refund with order, customer and store, or a 404. */
    public function erpFindRefund($id)
    {
        return Refund::with([
            'order:id,user_id,store_id,order_amount,order_status',
            'order.customer:id,f_name,l_name,email,phone',
            'order.store:id,name',
        ])
            ->findOrFail($id);
    }

    /** ERP feed: how many refunds exist. */
    public function erpRefundCount()
    {
        return Refund::count();
    }
}
