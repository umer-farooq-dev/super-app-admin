<?php

namespace App\Console\Commands;

use App\Listeners\Notifications\SendOrderStatusNotification;
use App\Models\Order;
use App\Support\Settings\BusinessRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class RepeatOrderDueAlert extends Command
{
    protected $signature = 'repeat-order:due-alert';

    protected $description = 'Alert delivery men once when a pending repeat order enters its 30 minute pickup window';

    public function handle(SendOrderStatusNotification $notifier): void
    {
        if (! BusinessRules::deliverymanConfirmsOrder()) {
            $this->info('Delivery man confirmation is off. Nothing to do.');

            return;
        }

        $sent = Order::withoutGlobalScopes()
            ->with(['store.vendor', 'store.store_sub', 'zone'])
            ->whereNotNull('repeat_type')
            ->whereNotNull('parent_order_id')
            ->notRepeatLocked()
            ->where('order_status', 'pending')
            ->where('order_type', 'delivery')
            ->where('payment_method', 'cash_on_delivery')
            ->whereNull('delivery_man_id')
            ->whereBetween('schedule_at', [now()->toDateTimeString(), now()->addMinutes(30)->toDateTimeString()])
            ->get()
            ->filter(fn (Order $order) => Cache::add("repeat_order_due_alert:{$order->id}", 1, now()->addHour()))
            ->each(fn (Order $order) => $notifier->repeatOrderDue($order));

        $this->info("Alerted {$sent->count()} repeat orders.");
    }
}
