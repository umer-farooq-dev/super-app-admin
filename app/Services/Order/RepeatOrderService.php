<?php

namespace App\Services\Order;

use App\CentralLogics\Helpers;
use App\Events\Order\RepeatOrderRescheduled;
use App\Listeners\Notifications\SendOrderStatusNotification;
use App\Models\Order;
use App\Services\System\ValidationErrorService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class RepeatOrderService
{
    private const MAX_REPEAT_DATES = 365;

    private const COMPLETED = ['delivered', 'refund_requested', 'refunded', 'refund_request_canceled'];

    private const CANCELED = ['canceled', 'failed'];

    public const ADMIN_CANCELABLE = ['pending', 'confirmed', 'accepted', 'processing', 'handover', 'picked_up'];

    public const STORE_CANCELABLE = ['pending'];

    public const CUSTOMER_CANCELABLE = ['pending'];

    /** What a datetime-local input posts, and what the reschedule modal's min/max are given in. */
    public const SCHEDULE_INPUT_FORMAT = 'Y-m-d\\TH:i';

    /** The statuses Order::hasOpenEarlierRepeat() treats as finished, mirrored for in-memory checks. */
    private const LOCK_FINISHED = ['delivered', 'canceled', 'failed', 'refunded'];

    /**
     * The 422 error list for a repeat order's schedule fields, or [] when they are valid.
     *
     * Rules and messages moved verbatim from OrderPlacementController::placeRepeatOrder, which the customer
     * app calls with a JSON-decoded `dates` array.
     *
     * @return array<int, array{code: string, message: string}>
     */
    public function scheduleErrors(array $input): array
    {
        $validator = Validator::make($input, [
            'repeat_type' => 'required|in:weekly,monthly,custom',
            'dates' => 'required|array|min:1|max:'.self::MAX_REPEAT_DATES,
            'dates.*' => 'required|date|after:now',
            'payment_method' => 'required|in:cash_on_delivery',
            'cart' => 'required',
        ], [
            'repeat_type.required' => translate('Select weekly, monthly or custom repeat'),
            'repeat_type.in' => translate('Select weekly, monthly or custom repeat'),
            'dates.required' => translate('Select at least one date for the repeat order'),
            'dates.array' => translate('Select at least one date for the repeat order'),
            'dates.min' => translate('Select at least one date for the repeat order'),
            'dates.max' => translate('You can schedule up to :max dates', ['max' => self::MAX_REPEAT_DATES]),
            'dates.*.required' => translate('Enter a valid date and time for the repeat order'),
            'dates.*.date' => translate('Enter a valid date and time for the repeat order'),
            'dates.*.after' => translate('Repeat order date and time must be in the future'),
            'payment_method.required' => translate('Select a payment method'),
            'payment_method.in' => translate('Repeat order is available only with cash on delivery'),
            'cart.required' => translate('Your cart is empty'),
        ]);

        return $validator->fails() ? app(ValidationErrorService::class)->format($validator) : [];
    }

    public function series(int $rootId, array $with = []): Collection
    {
        return Order::withoutGlobalScopes()
            ->where('parent_order_id', $rootId)
            ->with($with)
            ->orderBy('schedule_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The order behind a repeat-order screen, or null when there is nothing to show.
     *
     * Every panel screen followed its lookup with `if (! $order?->repeat_type)`, so the
     * repeat check lives here: a plain order reached by a repeat-order route is "no data"
     * the same way a missing id is. Unlike series(), the global scopes stay on -- the
     * controllers never dropped them.
     */
    public function findRepeat(int|string $id): ?Order
    {
        return $this->asRepeat(Order::withoutGlobalScope('repeat_container')->find($id));
    }

    /**
     * The store-scoped twin, for the vendor panel. $storeId is applied verbatim and is never
     * optional: a null store id must match no order, which is what `store_id = null` does.
     * A default of "no filter" here would hand one store another store's repeat orders.
     */
    public function findRepeatForStore(int|string $id, int|string|null $storeId): ?Order
    {
        return $this->asRepeat(Order::withoutGlobalScope('repeat_container')->where(['id' => $id, 'store_id' => $storeId])->first());
    }

    private function asRepeat(?Order $order): ?Order
    {
        return $order?->repeat_type ? $order : null;
    }

    public function group(Order $order): string
    {
        return match (true) {
            in_array($order->order_status, self::COMPLETED, true) => 'completed',
            in_array($order->order_status, self::CANCELED, true) => 'canceled',
            $order->order_status === 'pending' => 'upcoming',
            default => 'ongoing',
        };
    }

    public function summary(Collection $series): array
    {
        $groups = $series->groupBy(fn (Order $order) => $this->group($order));
        $open = $series->reject(fn (Order $order) => in_array($this->group($order), ['completed', 'canceled'], true));

        return [
            'status' => match (true) {
                $open->isEmpty() => $groups->has('completed') ? 'completed' : 'canceled',
                $groups->has('ongoing') || $groups->has('completed') || $groups->has('canceled') => 'ongoing',
                default => 'pending',
            },
            'is_overdue' => $series->contains(fn (Order $order) => $order->isRepeatOverdue()),
            'total_orders' => $series->count(),
            'completed' => $groups->get('completed', collect())->count(),
            'canceled' => $groups->get('canceled', collect())->count(),
            'first_date' => $series->first()?->schedule_at,
            'last_date' => $series->last()?->schedule_at,
            'total_amount' => round((float) $series->reject(fn (Order $order) => in_array($order->order_status, self::CANCELED, true))->sum('order_amount'), config('round_up_to_digit')),
            'next_upcoming' => $open->first(fn (Order $order) => $this->group($order) !== 'upcoming' || Carbon::parse($order->schedule_at)->gt(now())),
        ];
    }

    public function seriesDetails(int $rootId): Collection
    {
        $live = Order::withoutGlobalScopes()
            ->where('parent_order_id', $rootId)
            ->whereNotIn('order_status', self::CANCELED)
            ->with('details')
            ->get();

        return $live->flatMap(fn (Order $order) => $order->details)
            ->groupBy(fn ($detail) => implode('|', [$detail->item_id, $detail->item_campaign_id, $detail->variation, $detail->add_ons]))
            ->map(function (Collection $lines) {
                $line = $lines->first();
                $line->quantity = $lines->sum('quantity');

                return $line;
            })
            ->values();
    }

    public function payload(Collection $series, array $cancelable = []): array
    {
        $root = $series->first();
        $summary = $this->summary($series);
        $parentStatus = Order::withoutGlobalScopes()->whereKey($root?->repeatRootId())->value('order_status');

        return [
            'repeat_order_id' => $root?->repeatRootId(),
            'repeat_type' => $root?->repeat_type,
            'parent_status' => $parentStatus,
            'status' => $summary['status'],
            'is_overdue' => $summary['is_overdue'],
            'total_orders' => $summary['total_orders'],
            'completed' => $summary['completed'],
            'canceled' => $summary['canceled'],
            'first_date' => $summary['first_date'],
            'last_date' => $summary['last_date'],
            'payment_method' => $root?->payment_method,
            'total_amount' => $summary['total_amount'],
            'can_cancel' => $cancelable !== [] && $this->cancelBlockReason($series, $cancelable) === null,
            'next_upcoming' => $summary['next_upcoming'] ? $this->row($summary['next_upcoming'], $parentStatus !== 'pending' ? $cancelable : []) : null,
            'orders' => $series->map(fn (Order $order) => $this->row($order, $parentStatus !== 'pending' ? $cancelable : []))->values()->all(),
        ];
    }

    public function viewData(Order $order, array $cancelable = self::ADMIN_CANCELABLE): array
    {
        $series = $this->series($order->repeatRootId(), ['delivery_man', 'details', 'orderProDiscount']);
        $root = $series->first()->load([
            'details.item.storage',
            'customer' => fn ($customer) => $customer->with('storage')->withCount('orders'),
            'store' => fn ($store) => $store->with('storage')->withCount('orders'),
        ]);
        $summary = $this->summary($series);
        $payable = $series->reject(fn (Order $delivery) => in_array($delivery->order_status, self::CANCELED, true));
        $money = fn (callable|string $value) => round((float) $payable->sum($value), config('round_up_to_digit'));
        $proDelivery = fn (Order $delivery) => app(OrderService::class)->proDeliveryBreakdown($delivery);
        $dates = $series->mapWithKeys(fn (Order $delivery) => [$delivery->id => Carbon::parse($delivery->schedule_at)]);
        $openBefore = [];
        $locked = [];

        $time = $dates->map(fn (Carbon $date) => $date->format('h:i a'))->unique()->count() === 1 ? $dates->first()->format('h:i a') : null;

        $parentStatus = Order::withoutGlobalScopes()->whereKey($order->repeatRootId())->value('order_status');
        $cancelLocked = [];
        $rescheduleBounds = [];

        foreach ($series as $delivery) {
            $locked[$delivery->id] = ($parentStatus === 'pending' || $openBefore !== []) && $delivery->delivered === null;

            if (! in_array($this->group($delivery), ['completed', 'canceled'], true) && $delivery->delivered === null) {
                $openBefore[] = $delivery->id;
            }

            // The same answer Order::repeatLockBlocks('canceled') gives on submit, worked out from
            // the series already in memory instead of two queries per row.
            $openEarlier = $series->contains(fn (Order $other) => $other->schedule_at < $delivery->schedule_at
                && ! in_array($other->order_status, self::LOCK_FINISHED, true) && $other->delivered === null);
            $cancelLocked[$delivery->id] = Order::repeatLockApplies((string) $delivery->order_status, 'canceled', $parentStatus === 'pending', $openEarlier);

            if ($delivery->order_status === 'pending') {
                [$previous, $next] = $this->rescheduleWindow($series, $delivery);
                $earliest = now()->addMinute()->startOfMinute();
                $after = $previous?->copy()->addMinute()->startOfMinute();
                $min = $after && $after->gt($earliest) ? $after : $earliest;
                $max = $next?->copy()->subMinute()->startOfMinute();

                // No minute other than the order's own fits between the neighbours, so there is
                // nothing to offer; leaving the bounds out hides the Reschedule item rather than
                // opening a picker nothing passes.
                $own = Carbon::parse($delivery->schedule_at)->startOfMinute();

                if (! $max || $min->lt($max) || ($min->equalTo($max) && ! $min->equalTo($own))) {
                    $rescheduleBounds[$delivery->id] = [
                        'min' => $min->format(self::SCHEDULE_INPUT_FORMAT),
                        'max' => $max?->format(self::SCHEDULE_INPUT_FORMAT),
                    ];
                }
            }
        }

        return [
            'root' => $root,
            'parentStatus' => $parentStatus,
            'series' => $series,
            'summary' => $summary,
            'groups' => collect(['ongoing', 'completed', 'upcoming', 'canceled'])
                ->mapWithKeys(fn ($group) => [$group => $series->filter(fn (Order $delivery) => $this->group($delivery) === $group)->values()]),
            'locked' => $locked,
            'cancelLocked' => $cancelLocked,
            'rescheduleBounds' => $rescheduleBounds,
            'cancelBlockReason' => $this->cancelBlockReason($series, $cancelable),
            'cancelable' => $cancelable,
            'billing' => [
                'items_price' => $money(fn (Order $delivery) => $delivery->details->sum(fn ($detail) => $detail->price * $detail->quantity)),
                'addon_cost' => $money(fn (Order $delivery) => $delivery->details->sum('total_add_on_price')),
                'discount' => $money(fn (Order $delivery) => $delivery->store_discount_amount + $delivery->flash_admin_discount_amount + $delivery->flash_store_discount_amount),
                'coupon_discount' => $money('coupon_discount_amount'),
                'extra_discount' => $money('extra_discount_amount'),
                'referral_discount' => $money('ref_bonus_amount'),
                'pro_discount' => $money(fn (Order $delivery) => $delivery->orderProDiscount?->amount_saved),
                'pro_delivery_discount' => $money(fn (Order $delivery) => $proDelivery($delivery)['reduction']),
                'tax' => $root->tax_status === 'included' ? 0 : $money('total_tax_amount'),
                'extra_packaging' => $money('extra_packaging_amount'),
                'delivery_fee' => $money(fn (Order $delivery) => $proDelivery($delivery)['original_fee']),
                'dm_tips' => $money('dm_tips'),
                'additional_charge' => $money('additional_charge'),
            ],
            'lines' => $root->details->map(fn ($detail) => [
                'image' => $detail->item?->image_full_url,
                'name' => data_get(Helpers::decodeJsonToArray($detail->item_details), 'name') ?? data_get(Helpers::decodeJsonToArray($detail->item_details), 'title'),
                'variant' => collect(Helpers::decodeJsonToArray($detail->variation))->pluck('type')->filter()->implode(', '),
                'quantity' => (int) $detail->quantity,
                'price' => (float) $detail->price * (int) $detail->quantity,
            ])->all(),
            'address' => Helpers::decodeJsonToArray($root->delivery_address),
            'dates' => $dates,
            'orderDate' => Carbon::parse($root->created_at)->format('d M Y h:i a'),
            'dateRange' => $dates->first()?->format('d M Y').' - '.$dates->last()?->format('d M Y'),
            'time' => $time,
            'weekDays' => $dates->map(fn (Carbon $date) => $date->format('l'))->unique()->implode(', '),
            'scheduleRows' => match ($root->repeat_type) {
                'monthly' => [
                    translate('Monthly order date') => $dates->map(fn (Carbon $date) => $date->format('j'))->unique()->implode(', '),
                    translate('Selected Month') => $dates->map(fn (Carbon $date) => $date->format('M Y'))->unique()->implode(', '),
                    translate('Time') => $time ?? translate('Varies by date'),
                ],
                'weekly' => [
                    translate('Order date range') => $dates->first()?->format('d M Y').' - '.$dates->last()?->format('d M Y'),
                    translate('Time') => $time ?? translate('Varies by date'),
                    translate('Week days') => $dates->map(fn (Carbon $date) => $date->format('l'))->unique()->implode(', '),
                ],
                default => [
                    translate('Order date & Time') => $dates->map(fn (Carbon $date) => $date->format('d M Y h:i a'))->implode(', '),
                ],
            },
            'paymentStatus' => $series->count() > $summary['canceled'] && $series->reject(fn (Order $delivery) => $this->group($delivery) === 'canceled')->every(fn (Order $delivery) => $delivery->payment_status === 'paid') ? 'paid' : 'unpaid',
            'repeatTypeLabel' => match ($root->repeat_type) {
                'weekly' => translate('Weekly'),
                'monthly' => translate('Monthly'),
                default => translate('Custom'),
            },
            'paymentLabels' => ['paid' => translate('messages.paid'), 'unpaid' => translate('messages.unpaid'), 'partially_paid' => translate('messages.partially_paid')],
            'statusLabels' => [
                'pending' => translate('Pending'), 'confirmed' => translate('messages.confirmed'), 'accepted' => translate('Accepted'),
                'processing' => translate('Processing'), 'handover' => translate('messages.handover'), 'picked_up' => translate('Out for delivery'),
                'delivered' => translate('Delivered'), 'canceled' => translate('Canceled'), 'failed' => translate('Payment failed'),
                'refund_requested' => translate('messages.Refund requested'), 'refunded' => translate('Refunded'),
                'refund_request_canceled' => translate('messages.Refund request canceled'),
                'ongoing' => translate('Ongoing'), 'completed' => translate('Completed'),
            ],
            'statusBadge' => [
                'pending' => 'badge-soft-info', 'confirmed' => 'badge-soft-info', 'accepted' => 'badge-soft-info',
                'processing' => 'badge-soft-warning', 'handover' => 'badge-soft-warning', 'picked_up' => 'badge-soft-warning',
                'ongoing' => 'badge-soft-warning', 'delivered' => 'badge-soft-success', 'completed' => 'badge-soft-success',
                'refund_requested' => 'badge-soft-warning', 'refunded' => 'badge-soft-info', 'refund_request_canceled' => 'badge-soft-dark',
                'canceled' => 'badge-soft-danger', 'failed' => 'badge-soft-danger',
            ],
        ];
    }

    public function cancelBlockReason(Collection $series, array $cancelable = self::ADMIN_CANCELABLE): ?string
    {
        return match (true) {
            $series->every(fn (Order $order) => in_array($this->group($order), ['completed', 'canceled'], true)) => translate('messages.This repeat order is already finished'),
            $series->doesntContain(fn (Order $order) => in_array($order->order_status, $cancelable, true)) => translate('messages.You can not cancel after confirm'),
            default => null,
        };
    }

    public function updateParentStatus(int $parentId, string $status, string $canceledBy, ?string $reason, array $cancelable): ?string
    {
        $series = $this->series($parentId);

        if ($status === 'canceled') {
            if ($series->contains(fn (Order $order) => $this->group($order) === 'ongoing')) {
                return translate('messages.A repeat order with an ongoing order can not be canceled');
            }

            if ($block = $this->cancelBlockReason($series, $cancelable)) {
                return $block;
            }

            $this->cancelSeries($series, canceledBy: $canceledBy, reason: $reason, statuses: $cancelable);

            return null;
        }

        $parent = Order::withoutGlobalScopes()->findOrFail($parentId);

        if ($status !== 'confirmed' || $parent->order_status !== 'pending') {
            return translate('messages.This status change is not allowed');
        }

        $parent->forceFill(['order_status' => 'confirmed', 'confirmed' => now()])->save();
        app(SendOrderStatusNotification::class)->repeatOrderAccepted($parent, $canceledBy);

        return null;
    }

    /**
     * The open gap an order of the series may be moved within: after the previous live order and
     * before the next one, so a reschedule never reorders the series. Canceled and failed orders are
     * not deliveries any more and do not hem the gap in. Either side is null when there is no
     * neighbour there.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function rescheduleWindow(Collection $series, Order $child): array
    {
        $live = $series->reject(fn (Order $order) => $order->id !== $child->id && in_array($order->order_status, self::CANCELED, true))->values();
        $position = $live->search(fn (Order $order) => $order->id === $child->id);

        if ($position === false) {
            return [null, null];
        }

        $previous = $position > 0 ? $live->get($position - 1) : null;
        $next = $live->get($position + 1);

        return [
            $previous ? Carbon::parse($previous->schedule_at) : null,
            $next ? Carbon::parse($next->schedule_at) : null,
        ];
    }

    public static function parseScheduleInput(string $value): Carbon
    {
        return Carbon::createFromFormat(self::SCHEDULE_INPUT_FORMAT, $value)->startOfMinute();
    }

    /**
     * Moves one upcoming order of a series to $at. Answers the reason it was refused, or null.
     *
     * Only an order still waiting to start may move, and not once a delivery man has taken it --
     * he accepted that time. The parent row is locked first so two reschedules of the same series
     * cannot each pass against the other's old time. No store-hours check: the panel user picking
     * the time is the one who knows the store.
     */
    public function reschedule(Order $child, Carbon $at, string $by): ?string
    {
        $moved = null;

        $error = DB::transaction(function () use ($child, $at, &$moved) {
            $parent = Order::withoutGlobalScopes()->lockForUpdate()->find($child->parent_order_id);
            $order = Order::withoutGlobalScopes()->lockForUpdate()->find($child->id);

            if (! $parent || ! $order) {
                return translate('No data found');
            }

            if ($parent->order_status === 'pending') {
                return translate('messages.Accept the repeat order before updating its orders');
            }

            if ($order->order_status !== 'pending') {
                return translate('messages.Only an upcoming order can be rescheduled');
            }

            if ($order->delivery_man_id) {
                return translate('messages.A delivery man is already assigned to this order');
            }

            // Saving the same minute again would send the customer a "rescheduled" push about a
            // time that did not change.
            if (Carbon::parse($order->schedule_at)->startOfMinute()->equalTo($at->copy()->startOfMinute())) {
                return null;
            }

            if ($at->lte(now())) {
                return translate('messages.Pick a time in the future');
            }

            [$previous, $next] = $this->rescheduleWindow($this->series($parent->id), $order);

            if (($previous && $at->lte($previous)) || ($next && $at->gte($next))) {
                return translate('messages.Pick a time between the previous and next delivery');
            }

            $order->schedule_at = $at->toDateTimeString();
            $order->save();

            // The container carries the first order's time (OrderPlacementController::fillRepeatContainer),
            // which is what the order lists show for the series.
            if (! $previous) {
                Order::withoutGlobalScopes()->whereKey($parent->id)->update(['schedule_at' => $at->toDateTimeString()]);
            }

            // The due alert is sent once per order and remembered for an hour; moving the order
            // makes it due at another time, so it must be able to fire again.
            Cache::forget("repeat_order_due_alert:{$order->id}");

            $moved = $order;

            return null;
        });

        if ($moved) {
            RepeatOrderRescheduled::dispatch($moved, $by);
        }

        return $error;
    }

    public function cancelSeries(Collection $series, string $canceledBy, ?string $reason, array $statuses = self::ADMIN_CANCELABLE): int
    {
        $orderService = app(OrderService::class);
        $targets = $series->filter(fn (Order $order) => in_array($order->order_status, $statuses, true));
        // When this ends the whole series, the series' own push (Order::syncRepeatContainerStatus)
        // tells the customer once. Otherwise each canceled order still says it will not arrive.
        $notifyEach = $series->contains(fn (Order $order) => ! $targets->contains($order) && ! in_array($order->order_status, self::CANCELED, true));

        DB::transaction(function () use ($targets, $orderService, $canceledBy, $reason, $notifyEach) {
            foreach ($targets as $order) {
                $order->loadMissing(['details', 'module', 'store', 'delivery_man', 'customer', 'guest']);

                if ($order->delivery_man) {
                    $order->delivery_man->current_orders = max(0, $order->delivery_man->current_orders - 1);
                    $order->delivery_man->save();
                }

                $orderService->cancel($order, ['reason' => $reason, 'canceled_by' => $canceledBy, 'notify_customer' => $notifyEach]);
            }
        });

        return $targets->count();
    }

    private function row(Order $order, array $cancelable = []): array
    {
        return [
            'id' => (int) $order->id,
            'display_id' => $order->display_id,
            'group' => $this->group($order),
            'order_status' => $order->order_status,
            'is_overdue' => $order->isRepeatOverdue(),
            'schedule_at' => $order->schedule_at,
            'order_amount' => (float) $order->order_amount,
            'payment_status' => $order->payment_status,
            'can_cancel' => $order->order_status === 'pending' && in_array('pending', $cancelable, true),
            'delivery_man' => $order->relationLoaded('delivery_man') && $order->delivery_man
                ? ['id' => (int) $order->delivery_man->id, 'name' => trim($order->delivery_man->f_name.' '.$order->delivery_man->l_name)]
                : null,
        ];
    }
}
