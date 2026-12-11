<?php

namespace Tests\Feature;

use App\Events\Order\OrderStatusChanged;
use App\Events\Order\RepeatOrderRescheduled;
use App\Listeners\Notifications\SendOrderStatusNotification;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\Order\RepeatOrderService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationText;
use App\Support\Settings\BusinessRules;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

/**
 * Canceling one upcoming order of a repeat series while an earlier one is still open, and moving
 * an upcoming order to another time, from both panels.
 *
 * Runs on the shared demo database inside a transaction. The series -- an accepted container and
 * three pending orders a week apart -- is built by copying an existing customer order's row.
 */
class RepeatOrderRescheduleCancelTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    private object $row;

    private int $containerId;

    /** @var array<int, int> the three child ids, in schedule order */
    private array $children;

    /** @var array<int, Carbon> */
    private array $times;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $row = DB::table('orders')
            ->join('stores', 'stores.id', '=', 'orders.store_id')
            ->join('vendors', 'vendors.id', '=', 'stores.vendor_id')
            ->whereNotNull('orders.user_id')->where('orders.is_guest', 0)->whereNotNull('orders.module_id')
            ->where('stores.status', 1)->where('stores.approval_status', 'approved')->where('vendors.status', 1)
            ->orderByDesc('orders.id')
            ->select('orders.*')
            ->first();

        if (! $row || ! Admin::find(1)) {
            $this->markTestSkipped('needs admin 1 and a customer order at an active store with a vendor');
        }

        $this->row = $row;
        $reset = [
            'id' => null, 'repeat_type' => 'weekly', 'order_status' => 'pending', 'delivery_man_id' => null,
            'confirmed' => null, 'accepted' => null, 'processing' => null, 'handover' => null, 'picked_up' => null,
            'delivered' => null, 'canceled' => null, 'failed' => null, 'refund_requested' => null, 'refunded' => null,
            'cancellation_reason' => null, 'canceled_by' => null, 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid', 'scheduled' => 1, 'order_type' => 'delivery',
        ];
        $copy = fn (array $overrides) => DB::table('orders')->insertGetId(array_merge((array) $row, $reset, $overrides));

        $this->times = [now()->addDay()->startOfMinute(), now()->addDays(8)->startOfMinute(), now()->addDays(15)->startOfMinute()];
        $this->containerId = $copy(['parent_order_id' => null, 'order_status' => 'confirmed', 'schedule_at' => $this->times[0]]);
        $this->children = array_map(
            fn (Carbon $at) => $copy(['parent_order_id' => $this->containerId, 'schedule_at' => $at]),
            $this->times,
        );
    }

    private function admin(): self
    {
        $admin = Admin::find(1);

        return $this->actingAs($admin, 'admin')->withSession([
            'login_remember_token' => $admin->login_remember_token,
            'current_module' => $this->row->module_id,
        ]);
    }

    private function vendor(?Store $store = null): self
    {
        $store ??= Store::withoutGlobalScopes()->findOrFail($this->row->store_id);
        $vendor = Vendor::findOrFail($store->vendor_id);

        return $this->actingAs($vendor, 'vendor')->withSession([
            'login_remember_token' => $vendor->login_remember_token,
            'vendor_store_id' => $store->id,
        ]);
    }

    private function orderStatus(int $id): ?string
    {
        return DB::table('orders')->where('id', $id)->value('order_status');
    }

    private function scheduleAt(int $id): string
    {
        return (string) DB::table('orders')->where('id', $id)->value('schedule_at');
    }

    private function input(Carbon $at): array
    {
        return ['schedule_at' => $at->format('Y-m-d\TH:i')];
    }

    /** The Toastr message the last request flashed. Toastr keeps earlier ones in the same test, so the last is this request's. */
    private function lastToast(): ?string
    {
        return data_get(collect((array) session('toastr::messages'))->last(), 'message');
    }

    public function test_the_admin_cancels_an_upcoming_order_behind_an_open_earlier_one(): void
    {
        $this->admin()->get(route('admin.order.status', ['id' => $this->children[2], 'order_status' => 'canceled', 'reason' => 'Away that week']))
            ->assertRedirect();

        $this->assertSame('canceled', $this->orderStatus($this->children[2]));
        $this->assertSame('pending', $this->orderStatus($this->children[0]));
        $this->assertSame('pending', $this->orderStatus($this->children[1]));
    }

    public function test_the_vendor_cancels_an_upcoming_order_behind_an_open_earlier_one(): void
    {
        if (! BusinessRules::canceledByStore()) {
            $this->markTestSkipped('canceled_by_store is off in this dataset');
        }

        $this->vendor()->get(route('vendor.order.status', ['id' => $this->children[2], 'order_status' => 'canceled', 'reason' => 'Closed that day']))
            ->assertRedirect();

        $this->assertSame('canceled', $this->orderStatus($this->children[2]));
        $this->assertSame('pending', $this->orderStatus($this->children[1]));
    }

    public function test_the_cancel_is_still_refused_while_the_series_is_not_accepted(): void
    {
        DB::table('orders')->where('id', $this->containerId)->update(['order_status' => 'pending']);

        $expected = translate('messages.Accept the repeat order before updating its orders');

        $this->admin()->get(route('admin.order.status', ['id' => $this->children[2], 'order_status' => 'canceled', 'reason' => 'x']))
            ->assertSessionHasNoErrors();
        $this->assertSame($expected, $this->lastToast());

        $this->vendor()->get(route('vendor.order.status', ['id' => $this->children[2], 'order_status' => 'canceled', 'reason' => 'x']))
            ->assertSessionHasNoErrors();
        $this->assertSame($expected, $this->lastToast());

        $this->assertSame('pending', $this->orderStatus($this->children[2]));
    }

    public function test_every_other_status_change_on_a_locked_order_is_still_refused(): void
    {
        $expected = translate('messages.Complete or cancel the earlier order of this repeat series first');

        $this->admin()->get(route('admin.order.status', ['id' => $this->children[2], 'order_status' => 'processing']))
            ->assertSessionHasNoErrors();
        $this->assertSame($expected, $this->lastToast());

        $this->vendor()->get(route('vendor.order.status', ['id' => $this->children[2], 'order_status' => 'confirmed']))
            ->assertSessionHasNoErrors();
        $this->assertSame($expected, $this->lastToast());

        $this->assertSame('pending', $this->orderStatus($this->children[2]));
    }

    public function test_the_lock_rule_lets_only_a_pending_cancel_past_an_open_earlier_order(): void
    {
        $this->assertFalse(Order::repeatLockApplies('pending', 'canceled', false, true));
        $this->assertTrue(Order::repeatLockApplies('pending', 'canceled', true, false));
        $this->assertTrue(Order::repeatLockApplies('pending', 'processing', false, true));
        $this->assertTrue(Order::repeatLockApplies('confirmed', 'canceled', false, true));
        $this->assertFalse(Order::repeatLockApplies('pending', 'confirmed', false, false));
    }

    public function test_the_admin_reschedules_inside_the_window_and_the_customer_is_told(): void
    {
        Event::fake([RepeatOrderRescheduled::class]);
        $at = $this->times[2]->copy()->subDays(3);

        $this->admin()->post(route('admin.order.repeat-reschedule', $this->children[2]), $this->input($at))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(translate('messages.Order rescheduled'), $this->lastToast());
        $this->assertSame($at->toDateTimeString(), $this->scheduleAt($this->children[2]));
        $this->assertSame($this->times[0]->toDateTimeString(), $this->scheduleAt($this->containerId));
        Event::assertDispatched(RepeatOrderRescheduled::class, fn ($event) => $event->order->id === $this->children[2] && $event->changedBy === 'admin');
    }

    public function test_moving_the_first_order_moves_the_series_time_with_it(): void
    {
        Event::fake([RepeatOrderRescheduled::class]);
        $at = $this->times[0]->copy()->addDay();

        $this->vendor()->post(route('vendor.order.repeat-reschedule', $this->children[0]), $this->input($at))->assertRedirect();

        $this->assertSame($at->toDateTimeString(), $this->scheduleAt($this->children[0]));
        $this->assertSame($at->toDateTimeString(), $this->scheduleAt($this->containerId));
        Event::assertDispatched(RepeatOrderRescheduled::class, fn ($event) => $event->changedBy === 'store');
    }

    public function test_a_reschedule_outside_the_window_or_into_the_past_is_refused(): void
    {
        Event::fake([RepeatOrderRescheduled::class]);
        $original = $this->scheduleAt($this->children[1]);

        $past = translate('messages.Pick a time in the future');
        $outside = translate('messages.Pick a time between the previous and next delivery');
        $cases = [
            [now()->subHour(), $past],
            [$this->times[0], $outside],
            [$this->times[0]->copy()->subMinute(), $outside],
            [$this->times[2], $outside],
            [$this->times[2]->copy()->addMinute(), $outside],
        ];

        foreach ($cases as [$at, $expected]) {
            $this->admin()->post(route('admin.order.repeat-reschedule', $this->children[1]), $this->input($at))
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($expected, $this->lastToast(), 'moved to '.$at);
            $this->assertSame($original, $this->scheduleAt($this->children[1]), 'moved to '.$at);
        }

        Event::assertNotDispatched(RepeatOrderRescheduled::class);
    }

    public function test_a_canceled_neighbour_does_not_hem_the_window_in(): void
    {
        Event::fake([RepeatOrderRescheduled::class]);
        DB::table('orders')->where('id', $this->children[1])->update(['order_status' => 'canceled']);
        $at = $this->times[1]->copy()->addDay();

        $this->admin()->post(route('admin.order.repeat-reschedule', $this->children[2]), $this->input($at))->assertRedirect();

        $this->assertSame($at->toDateTimeString(), $this->scheduleAt($this->children[2]));
    }

    public function test_an_order_that_started_or_has_a_delivery_man_cannot_be_rescheduled(): void
    {
        Event::fake([RepeatOrderRescheduled::class]);
        $deliveryManId = DB::table('delivery_men')->value('id');
        DB::table('orders')->where('id', $this->children[0])->update(['order_status' => 'confirmed']);

        $this->admin()->post(route('admin.order.repeat-reschedule', $this->children[0]), $this->input($this->times[0]->copy()->addHour()))
            ->assertSessionHasNoErrors();
        $this->assertSame(translate('messages.Only an upcoming order can be rescheduled'), $this->lastToast());
        $this->assertSame($this->times[0]->toDateTimeString(), $this->scheduleAt($this->children[0]));

        if (! $deliveryManId) {
            $this->markTestSkipped('dataset has no delivery man');
        }

        DB::table('orders')->where('id', $this->children[1])->update(['delivery_man_id' => $deliveryManId]);

        $this->admin()->post(route('admin.order.repeat-reschedule', $this->children[1]), $this->input($this->times[1]->copy()->addHour()))
            ->assertSessionHasNoErrors();
        $this->assertSame(translate('messages.A delivery man is already assigned to this order'), $this->lastToast());
        $this->assertSame($this->times[1]->toDateTimeString(), $this->scheduleAt($this->children[1]));

        DB::table('orders')->where('id', $this->containerId)->update(['order_status' => 'pending']);
        $this->admin()->post(route('admin.order.repeat-reschedule', $this->children[2]), $this->input($this->times[2]->copy()->addHour()))
            ->assertSessionHasNoErrors();
        $this->assertSame(translate('messages.Accept the repeat order before updating its orders'), $this->lastToast());
        $this->assertSame($this->times[2]->toDateTimeString(), $this->scheduleAt($this->children[2]));

        Event::assertNotDispatched(RepeatOrderRescheduled::class);
    }

    public function test_a_vendor_of_another_store_cannot_reschedule(): void
    {
        Event::fake([RepeatOrderRescheduled::class]);
        // Approved, open and with an active vendor, so VendorMiddleware lets the request through and
        // the refusal can only come from findRepeatForStore.
        $foreign = Store::withoutGlobalScopes()->where('id', '!=', $this->row->store_id)
            ->where('status', 1)->where('approval_status', 'approved')
            ->whereIn('vendor_id', Vendor::query()->where('status', 1)->select('id'))->first();

        if (! $foreign) {
            $this->markTestSkipped('dataset has no second approved store');
        }

        $this->vendor($foreign)->post(route('vendor.order.repeat-reschedule', $this->children[2]), $this->input($this->times[2]->copy()->subDay()))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(translate('No data found'), $this->lastToast());
        $this->assertSame($this->times[2]->toDateTimeString(), $this->scheduleAt($this->children[2]));
        Event::assertNotDispatched(RepeatOrderRescheduled::class);
    }

    public function test_rescheduling_to_the_same_minute_changes_nothing_and_tells_no_one(): void
    {
        Event::fake([RepeatOrderRescheduled::class]);
        $updatedAt = DB::table('orders')->where('id', $this->children[1])->value('updated_at');

        $this->admin()->post(route('admin.order.repeat-reschedule', $this->children[1]), $this->input($this->times[1]))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame($updatedAt, DB::table('orders')->where('id', $this->children[1])->value('updated_at'));
        $this->assertSame($this->times[1]->toDateTimeString(), $this->scheduleAt($this->children[1]));
        Event::assertNotDispatched(RepeatOrderRescheduled::class);
    }

    public function test_an_order_with_no_free_minute_between_its_neighbours_offers_no_reschedule(): void
    {
        $base = now()->addDay()->startOfMinute();
        foreach ($this->children as $index => $id) {
            DB::table('orders')->where('id', $id)->update(['schedule_at' => $base->copy()->addMinutes($index)]);
        }

        $bounds = app(RepeatOrderService::class)->viewData(Order::withoutGlobalScopes()->findOrFail($this->children[1]))['rescheduleBounds'];

        $this->assertArrayNotHasKey($this->children[1], $bounds);
        $this->assertArrayHasKey($this->children[0], $bounds);
        $this->assertArrayHasKey($this->children[2], $bounds);

        $this->admin()->get(route('admin.order.repeat', ['id' => $this->containerId, 'tab' => 'log']))
            ->assertOk()
            ->assertDontSee(route('admin.order.repeat-reschedule', $this->children[1]), false)
            ->assertSee(route('admin.order.repeat-reschedule', $this->children[2]), false);
    }

    public function test_a_reschedule_sends_the_customer_one_push_and_one_feed_row_with_the_new_time(): void
    {
        $token = 'zz-repeat-reschedule-'.uniqid();
        DB::table('users')->where('id', $this->row->user_id)->update(['cm_firebase_token' => $token]);

        if (! NotificationGate::allows('customer', 'customer_order_notification', 'push_notification_status')) {
            $this->markTestSkipped('customer order notifications are switched off in this dataset');
        }

        $at = $this->times[2]->copy()->subDays(2)->setTime(9, 45);
        $text = $at->format('d M Y h:i a');
        $feed = fn () => DB::table('user_notifications')->where('user_id', $this->row->user_id)->where('data', 'like', '%'.$text.'%')->count();
        $before = $feed();

        $this->admin()->post(route('admin.order.repeat-reschedule', $this->children[2]), $this->input($at))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(translate('messages.Order rescheduled'), $this->lastToast());
        $this->assertSame($before + 1, $feed());

        $pushes = $this->firebasePushes()->filter(fn (object $push) => data_get($push->payload, 'message.token') === $token)->values();
        $this->assertCount(1, $pushes);
        $this->assertStringContainsString($text, json_encode($pushes[0]->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public function test_the_cancel_notice_of_a_repeat_order_carries_the_reason(): void
    {
        DB::table('orders')->where('id', $this->children[2])->update([
            'order_status' => 'canceled', 'canceled' => now(), 'cancellation_reason' => 'zz-reason-'.$this->children[2],
        ]);
        $order = Order::withoutGlobalScopes()->with(['customer', 'store', 'module', 'delivery_man', 'guest', 'details'])->findOrFail($this->children[2]);

        if (! NotificationGate::allows('customer', 'customer_order_notification', 'push_notification_status')
            || ! NotificationText::forOrderStatus($order, 'canceled')) {
            $this->markTestSkipped('the customer cancel notification is switched off in this dataset');
        }

        $before = DB::table('user_notifications')->where('user_id', $order->user_id)->where('data', 'like', '%zz-reason-'.$order->id.'%')->count();

        app(SendOrderStatusNotification::class)->handle(new OrderStatusChanged($order, OrderStatusChanged::ACTOR_ADMIN));

        $this->assertSame($before + 1, DB::table('user_notifications')->where('user_id', $order->user_id)->where('data', 'like', '%zz-reason-'.$order->id.'%')->count());
    }

    public function test_the_activity_log_offers_reschedule_for_upcoming_orders(): void
    {
        $this->admin()->get(route('admin.order.repeat', ['id' => $this->containerId, 'tab' => 'log']))
            ->assertOk()
            ->assertSee('reschedule-delivery-btn', false)
            ->assertSee('id="reschedule-delivery-modal"', false)
            ->assertSee(route('admin.order.repeat-reschedule', $this->children[2]), false);
    }
}
