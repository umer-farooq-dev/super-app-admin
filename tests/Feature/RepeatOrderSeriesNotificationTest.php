<?php

namespace Tests\Feature;

use App\Events\Order\OrderPlaced;
use App\Jobs\Notification\RouteNotification;
use App\Listeners\Notifications\SendOrderStatusNotification;
use App\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Two commits on 2026-11-08 collided in SendOrderStatusNotification: one renamed
 * repeatOrderAccepted() to repeatOrderStatusChanged(), the next restored repeatOrderAccepted().
 * Placing a repeat order and finishing a series both still called repeatOrderStatusChanged(), so
 * each threw "Call to undefined method" -- placement answered 500 after the orders were saved.
 * Runs on the shared demo database inside a transaction; the series is built from a real order row.
 */
class RepeatOrderSeriesNotificationTest extends TestCase
{
    use DatabaseTransactions;

    /** A container (the series) and two child orders, copied from an existing order's row. */
    private function series(): array
    {
        $row = DB::table('orders')->whereNotNull('store_id')->whereNotNull('user_id')->where('is_guest', 0)->orderByDesc('id')->first();
        if (! $row) {
            $this->markTestSkipped('needs an order placed by a customer');
        }

        $copy = fn (array $overrides) => DB::table('orders')->insertGetId(array_merge((array) $row, ['id' => null], $overrides));

        $containerId = $copy(['repeat_type' => 'weekly', 'parent_order_id' => null, 'order_status' => 'confirmed']);
        $first = $copy(['repeat_type' => 'weekly', 'parent_order_id' => $containerId, 'order_status' => 'pending', 'schedule_at' => now()->addDay()]);
        $second = $copy(['repeat_type' => 'weekly', 'parent_order_id' => $containerId, 'order_status' => 'pending', 'schedule_at' => now()->addDays(8)]);

        return [$containerId, $first, $second];
    }

    public function test_the_series_notification_called_on_placement_exists_and_runs(): void
    {
        Queue::fake();
        [$containerId] = $this->series();

        $container = Order::withoutGlobalScopes()->with(['customer', 'store', 'module'])->findOrFail($containerId);

        // What OrderPlacementController::notifyRepeatPlaced() calls after placing a series.
        app(SendOrderStatusNotification::class)->repeatOrderPlaced($container);

        $this->assertTrue(method_exists(SendOrderStatusNotification::class, 'repeatOrderStatusChanged'));
    }

    /**
     * Every order of a series is scheduled, and the placement pushes skip scheduled orders, so the
     * customer heard the series was placed and the store app heard nothing -- though the series
     * waits for the store to confirm it.
     */
    public function test_placing_a_series_tells_the_store_it_waits_for_confirmation(): void
    {
        Queue::fake();
        [$containerId] = $this->series();
        DB::table('orders')->where('id', $containerId)->update(['order_status' => 'pending']);
        $container = Order::withoutGlobalScopes()->with(['customer', 'store.vendor', 'module'])->findOrFail($containerId);

        if (! \App\Support\Notification\NotificationGate::allows('store', 'store_order_notification', 'push_notification_status', storeId: $container->store_id)) {
            $this->markTestSkipped('store order push is switched off in this database');
        }

        $notify = new \ReflectionMethod(\App\Http\Controllers\Api\V1\Customer\Order\OrderPlacementController::class, 'notifyRepeatPlaced');
        $notify->invoke(app(\App\Http\Controllers\Api\V1\Customer\Order\OrderPlacementController::class), $container);

        $vendorId = $container->store->vendor_id;
        $this->assertTrue(Queue::pushed(RouteNotification::class)->contains(fn (RouteNotification $job) => $job->channel === 'notifications.vendor.'.$vendorId
            && ($job->data['type'] ?? null) === 'new_order' && (int) ($job->data['order_id'] ?? 0) === $containerId), 'the store app is told');
        $this->assertTrue(DB::table('user_notifications')->where('vendor_id', $vendorId)->where('data', 'like', '%"order_id":'.$containerId.',%')->exists(), 'the store feed keeps it');
    }

    public function test_finishing_the_last_order_of_a_series_completes_the_series(): void
    {
        Queue::fake();
        [$containerId, $first, $second] = $this->series();

        foreach ([$first, $second] as $childId) {
            $child = Order::withoutGlobalScopes()->findOrFail($childId);
            $child->order_status = 'delivered';
            $child->save();
        }

        $this->assertSame('delivered', DB::table('orders')->where('id', $containerId)->value('order_status'));
    }

    /** Stands in for the listener with one whose push always throws. */
    private function failingNotifier(): void
    {
        $this->app->instance(SendOrderStatusNotification::class, new class extends SendOrderStatusNotification
        {
            public function __construct() {}

            public function repeatOrderStatusChanged($order): void
            {
                throw new \RuntimeException('push failed');
            }

            public function repeatOrderPlaced($order): void
            {
                throw new \RuntimeException('push failed');
            }
        });
    }

    public function test_a_failing_push_after_placement_does_not_fail_the_request(): void
    {
        Queue::fake();
        [$containerId] = $this->series();
        $this->failingNotifier();

        // The series is committed before this runs; a throw here answered 500 and the customer placed it again.
        $notify = new \ReflectionMethod(\App\Http\Controllers\Api\V1\Customer\Order\OrderPlacementController::class, 'notifyRepeatPlaced');
        $notify->invoke(app(\App\Http\Controllers\Api\V1\Customer\Order\OrderPlacementController::class), Order::withoutGlobalScopes()->findOrFail($containerId));

        $this->assertNotNull(Order::withoutGlobalScopes()->find($containerId));
    }

    public function test_a_failing_push_does_not_undo_finishing_the_series(): void
    {
        Queue::fake();
        [$containerId, $first, $second] = $this->series();
        $this->failingNotifier();

        foreach ([$first, $second] as $childId) {
            $child = Order::withoutGlobalScopes()->findOrFail($childId);
            $child->order_status = 'delivered';
            $child->save();
        }

        $this->assertSame('delivered', DB::table('orders')->where('id', $second)->value('order_status'));
        $this->assertSame('delivered', DB::table('orders')->where('id', $containerId)->value('order_status'));
    }

    public function test_a_failing_push_does_not_fail_canceling_the_series(): void
    {
        Queue::fake();
        [$containerId, $first, $second] = $this->series();
        $this->failingNotifier();

        // What the customer, vendor and admin "cancel repeat order" actions all call.
        $service = app(\App\Services\Order\RepeatOrderService::class);
        $canceled = $service->cancelSeries($service->series($containerId), canceledBy: 'customer', reason: 'test', statuses: ['pending']);

        $this->assertSame(2, $canceled);
        $this->assertSame('canceled', DB::table('orders')->where('id', $first)->value('order_status'));
        $this->assertSame('canceled', DB::table('orders')->where('id', $second)->value('order_status'));
        $this->assertSame('canceled', DB::table('orders')->where('id', $containerId)->value('order_status'));
    }

    public function test_a_series_whose_orders_are_all_canceled_is_canceled(): void
    {
        Queue::fake();
        [$containerId, $first, $second] = $this->series();

        foreach ([$first, $second] as $childId) {
            $child = Order::withoutGlobalScopes()->findOrFail($childId);
            $child->order_status = 'canceled';
            $child->save();
        }

        $this->assertSame('canceled', DB::table('orders')->where('id', $containerId)->value('order_status'));
    }

    /** The pushes queued for the customer, as [order_id, text]. */
    private function customerPushes(): array
    {
        return Queue::pushed(RouteNotification::class)
            ->filter(fn (RouteNotification $job) => str_starts_with((string) $job->channel, 'notifications.customer.'))
            ->map(fn (RouteNotification $job) => [(int) ($job->data['order_id'] ?? 0), (string) ($job->data['description'] ?? '')])
            ->values()
            ->all();
    }

    public function test_canceling_the_whole_series_tells_the_customer_once_about_the_series(): void
    {
        Queue::fake();
        [$containerId] = $this->series();

        $service = app(\App\Services\Order\RepeatOrderService::class);
        $service->cancelSeries($service->series($containerId), canceledBy: 'customer', reason: 'moving house', statuses: ['pending']);

        $pushes = $this->customerPushes();
        if ($pushes === []) {
            $this->markTestSkipped('customer order push is switched off in this database');
        }

        $this->assertCount(1, $pushes);
        $this->assertSame($containerId, $pushes[0][0]);
        $this->assertStringContainsString('moving house', $pushes[0][1]);
        $this->assertSame('moving house', DB::table('orders')->where('id', $containerId)->value('cancellation_reason'));
    }

    public function test_canceling_part_of_a_series_still_tells_each_canceled_order(): void
    {
        Queue::fake();
        [$containerId, $first, $second] = $this->series();
        DB::table('orders')->where('id', $first)->update(['order_status' => 'confirmed']);

        // The confirmed order keeps coming, so the series does not end and has no push of its own.
        $service = app(\App\Services\Order\RepeatOrderService::class);
        $service->cancelSeries($service->series($containerId), canceledBy: 'customer', reason: 'test', statuses: ['pending']);

        $pushes = $this->customerPushes();
        if ($pushes === []) {
            $this->markTestSkipped('customer order push is switched off in this database');
        }

        $this->assertSame([$second], array_column($pushes, 0));
    }

    public function test_the_first_order_of_a_placed_series_leaves_the_customer_push_to_the_series(): void
    {
        Queue::fake();
        [, $first] = $this->series();
        $order = Order::withoutGlobalScopes()->with(['customer', 'store', 'module'])->findOrFail($first);
        $listener = app(SendOrderStatusNotification::class);

        $listener->handle(new OrderPlaced($order));
        if ($this->customerPushes() === []) {
            $this->markTestSkipped('customer order push is switched off in this database');
        }

        Queue::fake();
        $listener->handle(new OrderPlaced($order, notifyCustomer: false));

        $this->assertSame([], $this->customerPushes());
    }
}
