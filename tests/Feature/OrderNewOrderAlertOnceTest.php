<?php

namespace Tests\Feature;

use App\Events\Order\OrderPaidOnline;
use App\Events\Order\OrderPlaced;
use App\Events\Order\OrderStatusChanged;
use App\Listeners\Notifications\SendOrderStatusNotification;
use App\Models\Order;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

/**
 * The admin and store panels open their "new order" popup on every new-order push (Firebase mode).
 * Those pushes went out again on later status changes -- a paid order, confirmed by the store or
 * the admin -- so the popup kept coming back for an order already seen (2026-11-18). They now go
 * out only when the order arrives.
 */
class OrderNewOrderAlertOnceTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::fake();
        config()->set('queue.default', 'database');

        $template = Order::withoutGlobalScopes()->whereNotNull('store_id')->where('order_type', 'delivery')
            ->whereHas('store', fn ($q) => $q->where('status', 1)->whereHas('vendor'))->orderByDesc('id')->first()
            ?? $this->markTestSkipped('needs a delivery order of an active store');
        $this->order = $template->replicate();
        $this->order->forceFill(['order_status' => 'pending', 'scheduled' => 0, 'delivery_man_id' => null, 'confirmed' => null])->saveQuietly();
    }

    public function test_a_paid_order_alerts_admin_and_store_once(): void
    {
        $this->setOrder(['payment_method' => 'digital_payment', 'order_status' => 'confirmed', 'confirmed' => now()]);
        $this->assertSame([1, 1], $this->alertsFor(new OrderPaidOnline($this->order->fresh())), 'paid: the order arrives');

        // The store confirms it, then the admin does: neither is a new order.
        $this->assertSame([0, 0], $this->alertsFor(new OrderStatusChanged($this->order->fresh())), 'store confirms');
        $this->assertSame([0, 0], $this->alertsFor(new OrderStatusChanged($this->order->fresh(), OrderStatusChanged::ACTOR_ADMIN)), 'admin confirms');
    }

    public function test_a_cash_order_alerts_on_placing_only(): void
    {
        $this->setOrder(['payment_method' => 'cash_on_delivery']);
        $this->assertSame(1, $this->alertsFor(new OrderPlaced($this->order->fresh()))[0], 'placed');
        $this->assertSame([0, 0], $this->alertsFor(new OrderStatusChanged($this->order->fresh(), OrderStatusChanged::ACTOR_ADMIN)), 'set back to pending');
    }

    private function setOrder(array $attributes): void
    {
        $this->order->forceFill($attributes)->saveQuietly();
    }

    /** [admin new-order popups, store panel new-order popups] one event sends. */
    private function alertsFor(object $event): array
    {
        Queue::fake();
        app(SendOrderStatusNotification::class)->handle($event);
        $pushes = $this->firebasePushes();

        return [
            $pushes->filter(fn ($p) => data_get($p->payload, 'message.topic') === 'admin_message'
                && data_get($p->payload, 'message.data.type') === 'order_request')->count(),
            $pushes->filter(fn ($p) => data_get($p->payload, 'message.topic') === 'store_panel_'.$this->order->store_id.'_message'
                && data_get($p->payload, 'message.data.type') === 'new_order')->count(),
        ];
    }
}
