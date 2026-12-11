<?php

namespace Tests\Feature;

use App\Jobs\Notification\RouteNotification;
use App\Models\NotificationSetting;
use App\Models\StoreNotificationSetting;
use App\Models\UserNotification;
use App\Support\Notification\NotificationGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Events\TripDepositClaimApproved;
use Modules\Rental\Events\TripDepositPaid;
use Modules\Rental\Events\TripPaymentStatusChanged;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Listeners\SendTripDepositClaimableNotification;
use Modules\Rental\Listeners\SendTripDepositPaidNotification;
use Modules\Rental\Listeners\SendTripDepositRefundNotification;
use Modules\Rental\Services\Trip\TripDepositService;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Security deposit notifications: the provider hears a deposit was paid; the customer is told to
 * claim it when the trip is over and where the refund goes once approved (wallet / offline, with
 * any deduction); the provider hears about a deduction credited to them. No admin push. All gated
 * by the existing customer / provider trip notification settings.
 */
class RentalDepositNotificationTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;
    
    private int $userId;

    private int $vendorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        config()->set('queue.default', 'database');

        $this->vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        DB::table('vendors')->where('id', $this->vendorId)->update(['firebase_token' => 'dep-provider-token', 'status' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'wallet_status'], ['value' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => TripDepositService::PROCESSING_DAYS_KEY], ['value' => 5]);
        DB::table('business_settings')->updateOrInsert(['key' => TripDepositService::PROCESSING_UNIT_KEY], ['value' => json_encode('day')]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $this->userId = DB::table('users')->insertGetId([
            'f_name' => 'Dep', 'l_name' => 'Note', 'phone' => '+88018'.random_int(10000000, 99999999),
            'email' => 'dep-note-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'cm_firebase_token' => 'dep-customer-token', 'wallet_balance' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            \App\Models\Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'dep-note-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }

        $this->enableNotifications();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function trip(string $status, string $payment, string $depositStatus, array $deposit = []): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->userId, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => $status, 'payment_status' => $payment, 'payment_method' => 'cash_payment',
            'trip_type' => 'day_wise', 'driven_by' => 'self', 'quantity' => 1,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_deposits')->insert($deposit + ['trip_id' => $id, 'user_id' => $this->userId, 'provider_id' => $this->storeId,
            'amount' => 100, 'status' => $depositStatus, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return Trips::findOrFail($id);
    }

    private function claimed(array $claim = []): Trips
    {
        return $this->trip('completed', 'paid', 'claimed', $claim + ['claim_method' => 'wallet', 'claimed_at' => now()]);
    }

    /** Routed notifications (socket or FCM is decided in the job) to this device token. */
    private function routedTo(string $token): array
    {
        return Queue::pushed(RouteNotification::class)->filter(fn (RouteNotification $job) => $job->token === $token)->values()->all();
    }

    private function routedTopics(): array
    {
        return Queue::pushed(RouteNotification::class)->map(fn (RouteNotification $job) => $job->webTopic)->filter()->values()->all();
    }

    private function enableNotifications(bool $on = true): void
    {
        foreach ([['customer', 'customer_trip_notification'], ['provider', 'provider_trip_notification']] as [$type, $key]) {
            NotificationSetting::where('type', $type)->where('key', $key)->where('module_type', 'rental')->delete();
            NotificationSetting::create(['type' => $type, 'key' => $key, 'module_type' => 'rental', 'title' => 'Deposit test',
                'mail_status' => 'disable', 'push_notification_status' => $on ? 'active' : 'inactive', 'sms_status' => 'disable']);
        }
        StoreNotificationSetting::updateOrCreate(
            ['store_id' => $this->storeId, 'key' => 'provider_trip_notification'],
            ['mail_status' => 'inactive', 'push_notification_status' => 'active', 'sms_status' => 'inactive'],
        );
        NotificationGate::flush();
    }

    public function test_the_deposit_events_have_their_listeners(): void
    {
        $listeners = Event::getRawListeners();

        $this->assertSame([SendTripDepositPaidNotification::class], $listeners[TripDepositPaid::class]);
        $this->assertSame([SendTripDepositRefundNotification::class], $listeners[TripDepositClaimApproved::class]);
        $this->assertContains(SendTripDepositClaimableNotification::class, $listeners[TripStatusChanged::class]);
        $this->assertContains(SendTripDepositClaimableNotification::class, $listeners[TripPaymentStatusChanged::class]);
    }

    public function test_a_paid_deposit_pushes_the_provider_only(): void
    {
        $trip = $this->trip('pending', 'unpaid', 'unpaid');
        Queue::fake();

        $this->assertTrue(app(TripDepositService::class)->markPaid($trip, 'stripe', 'ref-1'));

        $this->assertCount(1, $this->routedTo('dep-provider-token'));
        $this->assertCount(0, $this->routedTo('dep-customer-token'));
        $this->assertNotContains('admin_message', $this->routedTopics());
        $this->assertContains("store_panel_{$this->storeId}_message", $this->routedTopics());
    }

    public function test_a_claim_sends_no_admin_push(): void
    {
        $trip = $this->trip('completed', 'paid', 'paid');
        Queue::fake();

        $this->assertNull(app(TripDepositService::class)->claim($trip, 'wallet', null, [], $this->userId));

        $this->assertSame([], $this->routedTopics());
        $this->assertCount(0, $this->routedTo('dep-customer-token'));
    }

    public function test_a_wallet_refund_tells_the_customer_and_records_it(): void
    {
        $trip = $this->claimed();
        $rows = UserNotification::where('user_id', $this->userId)->count();
        Queue::fake();

        $this->assertNull(app(TripDepositService::class)->approveClaim($trip, 0, null, null));

        $pushes = $this->routedTo('dep-customer-token');
        $this->assertCount(1, $pushes);
        $this->assertSame('trip_status', $pushes[0]->data['type']);
        $this->assertSame((string) $trip->id, (string) $pushes[0]->data['order_id']);
        $this->assertStringContainsString('refunded to your wallet', json_encode($pushes[0]->data));
        $this->assertSame($rows + 1, UserNotification::where('user_id', $this->userId)->count());
        $this->assertCount(0, $this->routedTo('dep-provider-token'), 'no deduction, nothing for the provider');
        $this->assertSame([], $this->routedTopics());
    }

    public function test_an_offline_refund_with_a_deduction_names_the_method_and_tells_the_provider(): void
    {
        $trip = $this->claimed(['claim_method' => 'offline', 'claim_info' => json_encode(['method_id' => 1, 'method_name' => 'Bank transfer'])]);
        Queue::fake();

        $this->assertNull(app(TripDepositService::class)->approveClaim($trip, 30, 'Scratched door', null));

        $customer = json_encode($this->routedTo('dep-customer-token')[0]->data);
        $this->assertStringContainsString('Bank transfer', $customer);
        $this->assertStringContainsString('Scratched door', $customer);
        $provider = $this->routedTo('dep-provider-token');
        $this->assertCount(1, $provider);
        $this->assertStringContainsString('added to your earnings', json_encode($provider[0]->data));
    }

    public function test_a_completed_and_paid_trip_reminds_the_customer_to_claim(): void
    {
        $trip = $this->trip('completed', 'paid', 'paid');
        Queue::fake();

        (new SendTripDepositClaimableNotification)->handle(new TripStatusChanged($trip));

        $pushes = $this->routedTo('dep-customer-token');
        $this->assertCount(1, $pushes);
        $this->assertStringContainsString('Claim your security deposit', json_encode($pushes[0]->data));
        $this->assertStringContainsString('5 days', json_encode($pushes[0]->data));
    }

    public function test_no_claim_reminder_while_the_fare_is_unpaid_or_without_a_paid_deposit(): void
    {
        Queue::fake();

        (new SendTripDepositClaimableNotification)->handle(new TripStatusChanged($this->trip('completed', 'unpaid', 'paid')));
        (new SendTripDepositClaimableNotification)->handle(new TripStatusChanged($this->trip('canceled', 'unpaid', 'unpaid')));
        (new SendTripDepositClaimableNotification)->handle(new TripPaymentStatusChanged($this->trip('canceled', 'paid', 'paid')));

        $this->assertCount(0, $this->routedTo('dep-customer-token'));
    }

    public function test_the_trip_notification_settings_switch_them_off(): void
    {
        $this->enableNotifications(false);
        $trip = $this->claimed();
        Queue::fake();

        app(TripDepositService::class)->approveClaim($trip, 10, 'Late return', null);

        $this->assertCount(0, $this->routedTo('dep-customer-token'));
        $this->assertCount(0, $this->routedTo('dep-provider-token'));
    }

    public function test_a_customer_cancel_fires_the_status_event(): void
    {
        $trip = $this->trip('pending', 'unpaid', 'unpaid');
        Event::fake([TripStatusChanged::class]);

        app(TripService::class)->cancel($trip->load('trip_details.vehicle'), 'Changed plans');

        Event::assertDispatched(TripStatusChanged::class, fn (TripStatusChanged $event) => $event->trip->id === $trip->id
            && $event->trip->trip_status === 'canceled');
    }
}
