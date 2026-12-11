<?php

namespace App\Listeners\Notifications;

use App\Events\Order\OrderPaidOnline;
use App\Events\Order\OrderPlaced;
use App\Events\Order\OrderStatusChanged;
use App\Events\Order\OrderSwitchedToCashOnDelivery;
use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Mail\OrderVerificationMail;
use App\Mail\PlaceOrder;
use App\Models\DeliveryMan;
use App\Models\VendorEmployee;
use App\Services\System\UserNotificationService;
use App\Support\Notification\NotificationConfig;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationLinks;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\NotificationRouter;
use App\Support\Notification\VendorAudience;
use App\Support\Notification\Reverb\ReverbChannels;
use App\Support\Notification\NotificationText;
use App\Support\Settings\BusinessRules;
use Illuminate\Support\Facades\Log;

class SendOrderStatusNotification
{
    public function __construct(private readonly UserNotificationService $userNotifications) {}

    public function handle(OrderStatusChanged|OrderPlaced|OrderPaidOnline|OrderSwitchedToCashOnDelivery $event): void
    {
        $order = $event->order;
        $adminChangedStatus = $event instanceof OrderStatusChanged
            && $event->changedBy === OrderStatusChanged::ACTOR_ADMIN;
        // The order has just come in (placed, paid, switched to cash). "New order" alerts that
        // announce an arrival send only then: on a later status change the order is not new,
        // and the panels opened their new-order popup again for it (e.g. a paid order confirmed).
        $arrived = ! $event instanceof OrderStatusChanged;

        $storePushEnabled = $this->attempt('store_gate', $order, fn () => NotificationGate::allows(
            'store',
            'store_order_notification',
            'push_notification_status',
            storeId: $order?->store?->id,
        ));

        $status = ($order?->order_status == 'delivered' && $order?->delivery_man) ? 'delivery_boy_delivered' : (string) $order?->order_status;

        $steps = [
            'admin_new_order' => fn () => $arrived ? $this->adminNewOrder($order) : null,
            'customer_order_status' => fn () => ($event->notifyCustomer ?? true)
                ? $this->customerOrderStatus($order, $status)
                : null,
            // An admin status change has one vendor notification of its own. Skip the older,
            // status-specific vendor branches for that event so pending/confirmed/picked-up do
            // not show twice. Customer and delivery-man branches keep their existing behaviour.
            'vendor_admin_order_status' => fn () => $adminChangedStatus
                ? $this->vendorAdminOrderStatus($order, $storePushEnabled)
                : null,
            'vendor_order_picked_up' => fn () => $adminChangedStatus
                ? null
                : $this->vendorOrderPickedUp($order, $status, $storePushEnabled),
            'vendor_self_delivery_new_order' => fn () => $adminChangedStatus
                ? null
                : $this->vendorSelfDeliveryNewOrder($order, $storePushEnabled),
            'delivery_man_new_order' => fn () => $this->deliveryManNewOrder($order, $storePushEnabled),
            'delivery_man_parcel' => fn () => $this->deliveryManParcel($order),
            'vendor_store_confirms_order' => fn () => $adminChangedStatus
                ? null
                : $this->vendorStoreConfirmsOrder($order, $storePushEnabled),
            'vendor_take_away_or_prepaid_order' => fn () => $arrived
                ? $this->vendorTakeAwayOrPrepaidOrder($order, $storePushEnabled)
                : null,
            'delivery_man_self_delivery_confirmed' => fn () => $this->deliveryManSelfDeliveryConfirmed($order, $storePushEnabled),
            'vendor_confirmed_order' => fn () => $adminChangedStatus
                ? null
                : $this->vendorConfirmedOrder($order, $storePushEnabled),
            'delivery_man_confirmed_delivery' => fn () => $this->deliveryManConfirmedDelivery($order, $storePushEnabled),
            'delivery_man_assigned_order' => fn () => $this->deliveryManAssignedOrder($order),
            'mail_customer' => fn () => $this->mailCustomer($order),
        ];

        foreach ($steps as $step => $run) {
            $this->attempt($step, $order, $run);
        }
    }

    public function repeatOrderDue($order): void
    {
        $storePushEnabled = NotificationGate::allows('store', 'store_order_notification', 'push_notification_status', storeId: $order->store?->id);

        if ($this->storeHandlesOwnDelivery($order, $storePushEnabled)) {
            $this->pushToStore($order, NotificationMessages::newOrder($order), $storePushEnabled, NotificationLinks::vendorOrders());

            return;
        }

        $this->pushToZoneRiders($order, $this->newOrderAlert($order, $order->order_type));
    }

    /**
     * Tells the customer a repeat order's series changed status: called when a series is placed
     * (OrderPlacementController::notifyRepeatPlaced) and when its last order finishes
     * (Order::syncRepeatContainerStatus). Two commits on 2026-11-08 collided here -- one renamed
     * repeatOrderAccepted() to this, the next restored repeatOrderAccepted() -- leaving these callers
     * on a method that no longer existed, so every repeat placement answered 500 after saving.
     * With no actor, repeatOrderAccepted() sends exactly the customer push this always sent.
     */
    public function repeatOrderStatusChanged($order): void
    {
        $this->repeatOrderAccepted($order);
    }

    /**
     * A new repeat series: the customer hears it is placed, and the store hears it waits for its
     * confirmation. Every order of a series is scheduled, and the placement pushes in handle()
     * skip scheduled orders, so before this the store app was never told.
     */
    public function repeatOrderPlaced($order): void
    {
        $this->repeatOrderAccepted($order);

        $this->attempt('vendor_repeat_order_placed', $order, fn () => $this->pushToStore(
            $order,
            NotificationMessages::newOrder($order),
            NotificationGate::allows('store', 'store_order_notification', 'push_notification_status', storeId: $order->store?->id),
            NotificationLinks::vendorOrders(),
        ));
    }

    public function repeatOrderAccepted($order, ?string $changedBy = null): void
    {
        $this->attempt('customer_order_status', $order, fn () => $this->customerOrderStatus($order, (string) $order->order_status));

        if ($changedBy === OrderStatusChanged::ACTOR_ADMIN) {
            $storePushEnabled = $this->attempt('store_gate', $order, fn () => NotificationGate::allows(
                'store',
                'store_order_notification',
                'push_notification_status',
                storeId: $order?->store?->id,
            ));
            $this->attempt('vendor_admin_order_status', $order, fn () => $this->vendorAdminOrderStatus($order, $storePushEnabled));
        }
    }

    private function mailCustomer($order): void
    {
        if ($order->order_status == 'confirmed' && $order->payment_method != 'cash_on_delivery' && $order->is_guest == 0
            && NotificationGate::canSendMail('place_order_mail_status_user', 'customer', 'customer_order_notification')) {
            SendMailNotification::to($order->customer?->getRawOriginal('email'), new PlaceOrder($order->id));
        }

        if ($order->order_status == 'pending' && BusinessRules::deliveryVerificationEnabled() && $order->is_guest == 0
            && NotificationGate::canSendMail('order_verification_mail_status_user', 'customer', 'customer_delivery_verification')) {
            SendMailNotification::to($order->customer?->getRawOriginal('email'), new OrderVerificationMail($order->otp, $order->customer?->f_name));
        }
    }

    private function attempt(string $step, $order, callable $run): mixed
    {
        try {
            return $run() ?? true;
        } catch (\Throwable $exception) {
            Log::channel(NotificationConfig::logChannel())->error('order_notification.step_failed', [
                'step' => $step,
                'order_id' => $order?->id,
                'order_status' => $order?->order_status,
                'error' => $exception->getMessage(),
                'file' => $exception->getFile().':'.$exception->getLine(),
            ]);

            return null;
        }
    }

    private function adminNewOrder($order): void
    {
        $isNewOrder = (in_array($order->payment_method, ['cash_on_delivery', 'offline_payment']) && $order->order_status == 'pending')
            || (! in_array($order->payment_method, ['cash_on_delivery', 'offline_payment']) && $order->order_status == 'confirmed');

        if (! $isNewOrder) {
            return;
        }

        SendPushNotification::toTopic(
            NotificationMessages::newOrder($order, ['zone_id' => $order->zone_id]),
            'admin_message',
            'order_request',
            NotificationLinks::adminOrders(),
        );
    }

    private function customerOrderStatus($order, string $status): void
    {
        if ($order->is_guest) {
            $customer_details = json_decode((string) $order['delivery_address'], true);
            $value = NotificationText::forOrderStatus($order, $status, (string) data_get($customer_details, 'contact_person_name'));
            $user_fcm = $order->guest?->fcm_token;
        } else {
            $value = NotificationText::forOrderStatus($order, $status, locale: $order->customer?->current_language_key ?? 'en');
            $user_fcm = $order?->customer?->cm_firebase_token;
        }

        // One order of a repeat series can be canceled on its own from the panel while the rest
        // keeps coming, so the customer is told why this one will not arrive -- in the cancel
        // notice itself, not a second one. The series itself (repeat_type, no parent) carries the
        // reason of the cancel that ended it.
        if ($value && $order->repeat_type && $status === 'canceled' && filled($order->cancellation_reason)) {
            $value .= ' '.translate('Reason').': '.$order->cancellation_reason;
        }

        if (NotificationGate::allows('customer', 'customer_order_notification', 'push_notification_status') && $value
            && NotificationRouter::canReachCustomer($user_fcm, $order->is_guest ? null : $order->user_id)) {
            $data = NotificationMessages::orderStatus($order, $value);

            NotificationRouter::toCustomer($user_fcm, $order->is_guest ? null : $order->user_id, $data);

            if (! $order->is_guest) {
                $this->userNotifications->record($order->user_id, $data);
            }
        }
    }

    private function vendorOrderPickedUp($order, string $status, mixed $storePushEnabled): void
    {
        if ($status != 'picked_up') {
            return;
        }

        $this->pushToStore($order, NotificationMessages::orderStatus($order, $order->id.' '.translate('Order is picked up')), $storePushEnabled);
    }

    /** One store-scoped update for every status changed by an administrator. */
    private function vendorAdminOrderStatus($order, mixed $storePushEnabled): void
    {
        $status = (string) $order->order_status;
        $label = translate(match ($status) {
            'pending' => 'Pending',
            'confirmed' => 'messages.confirmed',
            'processing' => 'Processing',
            'handover' => 'messages.handover',
            'picked_up' => 'Out for delivery',
            'delivered' => 'Delivered',
            'canceled' => 'Canceled',
            'refund_requested' => 'messages.Refund requested',
            'refunded' => 'Refunded',
            'refund_request_canceled' => 'messages.Refund request canceled',
            default => 'messages.Order status updated',
        });

        $data = NotificationMessages::orderStatus(
            $order,
            translate('messages.Order status updated').' #'.$order->id.': '.$label,
            [
                'order_status' => $status,
                'module_id' => $order->module_id,
                'changed_by' => OrderStatusChanged::ACTOR_ADMIN,
            ],
        );

        $this->pushToStore($order, $data, $storePushEnabled, NotificationLinks::vendorOrders());
    }

    private function vendorSelfDeliveryNewOrder($order, mixed $storePushEnabled): void
    {
        if (! $this->awaitingDeliverymanConfirmation($order) || ! $this->storeHandlesOwnDelivery($order, $storePushEnabled)) {
            return;
        }

        $this->pushToStore($order, NotificationMessages::newOrder($order), $storePushEnabled, NotificationLinks::vendorOrders());
    }

    private function deliveryManNewOrder($order, mixed $storePushEnabled): void
    {
        if (! $this->awaitingDeliverymanConfirmation($order) || $this->storeHandlesOwnDelivery($order, $storePushEnabled)) {
            return;
        }

        $this->pushToZoneRiders($order, $this->newOrderAlert($order, $order->order_type));
    }

    private function deliveryManParcel($order): void
    {
        if ($order->order_type != 'parcel' || ! in_array($order->order_status, ['pending', 'confirmed'])) {
            return;
        }

        $this->pushToZoneRiders($order, $this->newOrderAlert($order, 'parcel_order'));
    }

    private function vendorStoreConfirmsOrder($order, mixed $storePushEnabled): void
    {
        if (! ($order->order_type == 'delivery' && ! $order->scheduled && $order->order_status == 'pending'
            && $order->payment_method == 'cash_on_delivery' && BusinessRules::storeConfirmsOrder())) {
            return;
        }

        $this->pushToStore($order, NotificationMessages::newOrder($order), $storePushEnabled, NotificationLinks::vendorOrders());
    }

    private function vendorTakeAwayOrPrepaidOrder($order, mixed $storePushEnabled): void
    {
        if ($order->scheduled) {
            return;
        }

        $applies = ($order->order_type == 'take_away' && $order->order_status == 'pending')
            || ($order->payment_method != 'cash_on_delivery' && $order->order_status == 'confirmed');

        if (! $applies) {
            return;
        }

        $data = NotificationMessages::make(
            translate('Order Notification'),
            translate('New order alert, confirm to proceed'),
            ['order_id' => $order->id, 'type' => 'new_order'],
        );

        $this->pushToStore($order, $data, $storePushEnabled, NotificationLinks::vendorOrders());
    }

    private function deliveryManSelfDeliveryConfirmed($order, mixed $storePushEnabled): void
    {
        if (! $this->confirmedAwaitingDeliveryman($order) || ! $this->storeHandlesOwnDelivery($order, $storePushEnabled)) {
            return;
        }

        SendPushNotification::toTopic($this->newOrderAlert($order, $order->order_type), DeliveryMan::vendorTopic($order->store?->vendor_id, $order->store?->zone_id), 'new_order');
    }

    private function vendorConfirmedOrder($order, mixed $storePushEnabled): void
    {
        if (! $this->confirmedAwaitingDeliveryman($order) || $this->storeHandlesOwnDelivery($order, $storePushEnabled)) {
            return;
        }

        $this->pushToStore($order, NotificationMessages::newOrder($order), $storePushEnabled, NotificationLinks::vendorOrders());
    }

    private function deliveryManConfirmedDelivery($order, mixed $storePushEnabled): void
    {
        if (! ($order->order_type == 'delivery' && ! $order->scheduled && $order->order_status == 'confirmed'
            && ($order->payment_method != 'cash_on_delivery' || BusinessRules::storeConfirmsOrder()))) {
            return;
        }

        $data = $this->newOrderAlert($order, $order->order_type);

        if ($this->storeHandlesOwnDelivery($order, $storePushEnabled)) {
            SendPushNotification::toTopic($data, DeliveryMan::vendorTopic($order->store?->vendor_id, $order->store?->zone_id), 'order_request');

            return;
        }

        $this->pushToZoneRiders($order, $data);
    }

    private function deliveryManAssignedOrder($order): void
    {
        if (! in_array($order->order_status, ['processing', 'handover']) || ! $order->delivery_man || $order->delivery_man->status != 1
            || ! NotificationGate::allows('deliveryman', 'deliveryman_order_notification', 'push_notification_status')) {
            return;
        }

        $data = NotificationMessages::orderStatus(
            $order,
            $order->order_status == 'processing' ? translate('Order is processing') : translate('messages.Ready for delivery'),
        );

        NotificationRouter::toDeliveryMan($order->delivery_man->fcm_token, $order->delivery_man->id, $data);
        $this->userNotifications->recordForDeliveryMan($order->delivery_man->id, $data);
    }

    private function pushToStore($order, array $data, mixed $storePushEnabled, ?string $webPushLink = null): void
    {
        if (! $order->store || ! $order->store->vendor || ! $storePushEnabled) {
            return;
        }

        // The panel's web-push topic goes through the router rather than beside it.
        // The vendor has no device token in the usual case, so this topic *is* their
        // Firebase address, and sending it unconditionally meant an online vendor got
        // the socket banner and the push both. It stays tied to $webPushLink, which
        // is what distinguished the calls that notify the panel (new order) from the
        // one that does not (picked up).
        //
        // Tagging the store also reaches its employees, presence-routed, through
        // toVendor (VendorAudience) -- multi-store plan, Phase 6.
        $data = VendorAudience::tag($data, $order->store);
        NotificationRouter::toVendor(
            $order->store->vendor->firebase_token,
            $order->store->vendor_id,
            $data,
            webTopic: $webPushLink !== null ? "store_panel_{$order->store_id}_message" : null,
            webTopicLink: $webPushLink,
        );
        $this->userNotifications->recordForVendor($order->store->vendor_id, $data);
    }

    private function pushToZoneRiders($order, array $data): void
    {
        if (! $order->zone || ! NotificationGate::allows('deliveryman', 'deliveryman_order_notification', 'push_notification_status')) {
            return;
        }

        if ($order->dm_vehicle_id) {
            SendPushNotification::toTopic($data, 'delivery_man_'.$order->zone_id.'_'.$order->dm_vehicle_id, 'order_request');
        }

        SendPushNotification::toTopic($data, $order->zone->deliveryman_wise_topic, 'order_request');
    }

    private function newOrderAlert($order, mixed $orderType): array
    {
        return NotificationMessages::make(
            translate('Order Notification'),
            translate('New order alert, confirm to proceed'),
            ['order_id' => $order->id, 'module_id' => $order->module_id, 'order_type' => $orderType],
        );
    }

    private function awaitingDeliverymanConfirmation($order): bool
    {
        return $order->order_type == 'delivery' && ! $order->scheduled && $order->order_status == 'pending'
            && $order->payment_method == 'cash_on_delivery' && BusinessRules::deliverymanConfirmsOrder();
    }

    private function confirmedAwaitingDeliveryman($order): bool
    {
        return $order->order_status == 'confirmed' && $order->order_type != 'take_away'
            && BusinessRules::deliverymanConfirmsOrder() && $order->payment_method == 'cash_on_delivery';
    }

    private function storeHandlesOwnDelivery($order, mixed $storePushEnabled): bool
    {
        return (bool) ($order->store?->sub_self_delivery && $storePushEnabled);
    }
}
