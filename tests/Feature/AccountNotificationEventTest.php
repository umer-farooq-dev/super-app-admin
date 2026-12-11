<?php

namespace Tests\Feature;

use App\Events\Account\MonthlyOrderReminderDue;
use App\Events\Account\ProSubscriptionActivated;
use App\Events\Account\ProSubscriptionCanceled;
use App\Events\Account\ProSubscriptionExpired;
use App\Events\Account\ProSubscriptionExpiringSoon;
use App\Models\MonthlyOrderReminder;
use App\Models\NotificationMessage;
use App\Models\ProCustomerSubscription;
use App\Events\Account\CustomerReferralCodeUsed;
use App\Events\Account\CustomerRegistered;
use App\Events\Account\CustomerRegisteredAtPos;
use App\Events\Account\CustomerStatusChanged;
use App\Events\Account\DeliveryManApplicationReviewed;
use App\Events\Account\DeliveryManCashCollected;
use App\Events\Account\DeliveryManCashPaidOnline;
use App\Events\Account\DeliveryManLoyaltyPointsChanged;
use App\Events\Account\DeliveryManReferralBonusCredited;
use App\Events\Account\DeliveryManReferralCodeUsed;
use App\Events\Account\DeliveryManRegistered;
use App\Events\Account\DeliveryManStatusChanged;
use App\Events\Account\DeliveryManSuspendedForCashLimit;
use App\Events\Account\DeliveryManWithdrawRequested;
use App\Events\Account\DeliveryManWithdrawRequestReviewed;
use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Listeners\Notifications\SendCustomerPosRegistrationNotification;
use App\Listeners\Notifications\SendCustomerReferralCodeUsedNotification;
use App\Listeners\Notifications\SendCustomerRegistrationNotification;
use App\Listeners\Notifications\SendCustomerStatusNotification;
use App\Listeners\Notifications\SendDeliveryManApplicationReviewNotification;
use App\Listeners\Notifications\SendDeliveryManCashLimitSuspensionNotification;
use App\Listeners\Notifications\SendDeliveryManReferralCodeUsedNotification;
use App\Listeners\Notifications\SendDeliveryManRegistrationNotification;
use App\Listeners\Notifications\SendDeliveryManStatusNotification;
use App\Listeners\Notifications\SendDeliveryManWithdrawRequestNotification;
use App\Listeners\Notifications\SendDeliveryManWithdrawReviewNotification;
use App\Mail\CollectCashMail;
use App\Mail\CustomerRegistration;
use App\Mail\CustomerRegistrationPOS;
use App\Mail\DmRegistration;
use App\Mail\DmSelfRegistration;
use App\Mail\DmSuspendMail;
use App\Mail\UserStatus;
use App\Mail\WithdrawRequestMail;
use App\Models\AccountTransaction;
use App\Models\BusinessSetting;
use App\Models\DeliveryMan;
use App\Models\DeliverymanLoyaltyPointHistory;
use App\Models\DeliverymanReferralHistory;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Models\WithdrawRequest;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationMessages;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class AccountNotificationEventTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private const SETTINGS = [
        ['customer', 'customer_registration'],
        ['customer', 'customer_pos_registration'],
        ['customer', 'customer_new_referral_join'],
        ['customer', 'customer_account_block'],
        ['customer', 'customer_account_unblock'],
        ['deliveryman', 'deliveryman_registration'],
        ['admin', 'deliveryman_self_registration'],
        ['deliveryman', 'deliveryman_referral_notification'],
        ['deliveryman', 'deliveryman_registration_approval'],
        ['deliveryman', 'deliveryman_registration_deny'],
        ['deliveryman', 'deliveryman_account_block'],
        ['deliveryman', 'deliveryman_account_unblock'],
        ['admin', 'dm_withdraw_request'],
        ['deliveryman', 'deliveryman_withdraw_approve'],
        ['deliveryman', 'deliveryman_withdraw_rejaction'],
        ['deliveryman', 'deliveryman_collect_cash'],
        ['deliveryman', 'deliveryman_loyalty_point_transaction'],
        ['deliveryman', 'deliveryman_referral_bonus'],
    ];

    private const MAIL_TEMPLATES = [
        'registration_mail_status_user',
        'pos_registration_mail_status_user',
        'suspend_mail_status_user',
        'unsuspend_mail_status_user',
        'registration_mail_status_dm',
        'dm_registration_mail_status_admin',
        'approve_mail_status_dm',
        'deny_mail_status_dm',
        'suspend_mail_status_dm',
        'unsuspend_mail_status_dm',
        'dm_withdraw_request_mail_status_admin',
        'withdraw_approve_mail_status_dm',
        'withdraw_deny_mail_status_dm',
        'cash_collect_mail_status_dm',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('queue.default', 'database');
    }

    public function test_each_account_event_has_its_own_listener(): void
    {
        $listeners = Event::getRawListeners();

        $this->assertSame([SendCustomerRegistrationNotification::class], $listeners[CustomerRegistered::class]);
        $this->assertSame([SendCustomerReferralCodeUsedNotification::class], $listeners[CustomerReferralCodeUsed::class]);
        $this->assertSame([SendCustomerStatusNotification::class], $listeners[CustomerStatusChanged::class]);
        $this->assertSame([SendDeliveryManRegistrationNotification::class], $listeners[DeliveryManRegistered::class]);
        $this->assertSame([SendDeliveryManReferralCodeUsedNotification::class], $listeners[DeliveryManReferralCodeUsed::class]);
        $this->assertSame([SendDeliveryManApplicationReviewNotification::class], $listeners[DeliveryManApplicationReviewed::class]);
        $this->assertSame([SendDeliveryManCashLimitSuspensionNotification::class], $listeners[DeliveryManSuspendedForCashLimit::class]);
        $this->assertSame([SendCustomerPosRegistrationNotification::class], $listeners[CustomerRegisteredAtPos::class]);
        $this->assertSame([SendDeliveryManStatusNotification::class], $listeners[DeliveryManStatusChanged::class]);
        $this->assertSame([SendDeliveryManWithdrawRequestNotification::class], $listeners[DeliveryManWithdrawRequested::class]);
        $this->assertSame([SendDeliveryManWithdrawReviewNotification::class], $listeners[DeliveryManWithdrawRequestReviewed::class]);
    }

    public function test_a_delivery_man_withdraw_request_emails_the_admin(): void
    {
        $this->enableNotifications();
        Queue::fake();

        DeliveryManWithdrawRequested::dispatch($this->withdrawRequest());

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof WithdrawRequestMail
            && $job->recipient === app(AdminService::class)->findSuperAdminEmail());
    }

    public function test_a_delivery_man_withdraw_review_sends_the_same_push_and_the_raw_address_email(): void
    {
        $this->enableNotifications();

        foreach ([true => 'approved', false => 'denied'] as $approved => $result) {
            $this->assertSamePushAsBefore(
                fn () => SendPushNotification::toDevice('a-dm-token', NotificationMessages::withdrawRequestProcessed($result)),
                fn () => DeliveryManWithdrawRequestReviewed::dispatch($this->withdrawRequest(), (bool) $approved),
            );

            Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof WithdrawRequestMail
                && $job->recipient === 'rider@example.test');
        }
    }

    public function test_a_pos_customer_gets_the_pos_registration_email(): void
    {
        $this->enableNotifications();
        Queue::fake();

        CustomerRegisteredAtPos::dispatch($this->customer(), 'password');

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof CustomerRegistrationPOS
            && $job->recipient === 'ada@example.test');
    }

    public function test_a_delivery_man_status_change_sends_the_device_push_and_the_email(): void
    {
        $this->enableNotifications();

        foreach ([false => NotificationMessages::accountSuspended(), true => NotificationMessages::accountActivated()] as $active => $message) {
            $this->assertSamePushAsBefore(
                fn () => SendPushNotification::toDevice('a-dm-token', $message),
                fn () => DeliveryManStatusChanged::dispatch($this->deliveryMan(), (bool) $active, notifyByMail: true),
            );

            Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof DmSuspendMail
                && $job->recipient === 'rider@example.test');
        }
    }

    public function test_a_registered_customer_gets_the_registration_email(): void
    {
        $this->enableNotifications();
        Queue::fake();

        CustomerRegistered::dispatch($this->customer(), 'Ada Lovelace');

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof CustomerRegistration
            && $job->recipient === 'ada@example.test');
    }

    public function test_the_customer_referral_push_matches_the_old_payload(): void
    {
        $this->enableNotifications();

        $this->assertSamePushAsBefore(
            fn () => SendPushNotification::toDevice('a-valid-token', NotificationMessages::referralCodeUsed('Grace', 'Hopper')),
            fn () => CustomerReferralCodeUsed::dispatch($this->customer(), 'Grace', 'Hopper'),
        );
    }

    public function test_a_blocked_customer_gets_the_same_push_and_the_suspended_email(): void
    {
        $this->enableNotifications();
        $oldBlockPayload = [
            'title' => translate('messages.suspended'),
            'description' => translate('messages.Your account has been blocked'),
            'order_id' => '',
            'image' => '',
            'type' => 'block',
        ];

        $this->assertSamePushAsBefore(
            fn () => SendPushNotification::toDevice('a-valid-token', $oldBlockPayload),
            fn () => CustomerStatusChanged::dispatch($this->customer(), false),
        );

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof UserStatus
            && $job->recipient === 'ada@example.test');
    }

    public function test_an_activated_customer_gets_the_same_push_as_before(): void
    {
        $this->enableNotifications();

        $this->assertSamePushAsBefore(
            fn () => SendPushNotification::toDevice('a-valid-token', NotificationMessages::accountActivated()),
            fn () => CustomerStatusChanged::dispatch($this->customer(), true),
        );
    }

    public function test_a_registered_delivery_man_and_the_admin_both_get_an_email(): void
    {
        $this->enableNotifications();
        Queue::fake();

        DeliveryManRegistered::dispatch($this->deliveryMan());

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof DmSelfRegistration
            && $job->recipient === 'rider@example.test');
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof DmRegistration
            && $job->recipient === app(AdminService::class)->findSuperAdminEmail());
    }

    public function test_the_delivery_man_referral_and_cash_limit_pushes_match_the_old_payloads(): void
    {
        $this->enableNotifications();

        $this->assertSamePushAsBefore(
            fn () => SendPushNotification::toDevice('a-dm-token', NotificationMessages::deliveryManReferralUsed()),
            fn () => DeliveryManReferralCodeUsed::dispatch($this->deliveryMan()),
        );

        $this->assertSamePushAsBefore(
            fn () => SendPushNotification::toDevice('a-dm-token', NotificationMessages::suspendedForCashLimit()),
            fn () => DeliveryManSuspendedForCashLimit::dispatch($this->deliveryMan()),
        );
    }

    public function test_an_application_review_emails_the_matching_decision(): void
    {
        $this->enableNotifications();

        foreach (['approved' => true, 'denied' => false] as $decision => $approved) {
            Queue::fake();

            DeliveryManApplicationReviewed::dispatch($this->deliveryMan(), $approved);

            $mails = $this->mailsOf(DmSelfRegistration::class);

            Queue::assertPushed(SendMailNotification::class, 1);
            $this->assertCount(1, $mails);
            $this->assertSame('rider@example.test', $mails[0]->recipient);
            $this->assertSame($decision, $this->mailableProperty($mails[0]->mailable, 'status'));
        }
    }

    public function test_closed_gates_send_nothing(): void
    {
        $this->enableNotifications(status: 'inactive');
        Queue::fake();

        CustomerRegistered::dispatch($this->customer(), 'Ada Lovelace');
        CustomerReferralCodeUsed::dispatch($this->customer(), 'Grace', 'Hopper');
        CustomerStatusChanged::dispatch($this->customer(), false);
        DeliveryManRegistered::dispatch($this->deliveryMan());
        DeliveryManReferralCodeUsed::dispatch($this->deliveryMan());
        DeliveryManApplicationReviewed::dispatch($this->deliveryMan(), true);
        DeliveryManSuspendedForCashLimit::dispatch($this->deliveryMan());
        CustomerRegisteredAtPos::dispatch($this->customer(), 'password');
        DeliveryManStatusChanged::dispatch($this->deliveryMan(), false, notifyByMail: true);

        Queue::assertNothingPushed();
    }

    public function test_the_admin_customer_status_toggle_dispatches_its_event(): void
    {
        $customer = User::query()->first();

        if (! $customer) {
            $this->markTestSkipped('dataset has no customer');
        }

        Event::fake([CustomerStatusChanged::class]);

        $this->actingAsSuperAdmin()
            ->postJson(route('admin.users.customer.status', $customer->id), ['status' => 0])
            ->assertOk();

        Event::assertDispatched(CustomerStatusChanged::class, fn (CustomerStatusChanged $event) => $event->customer->id === $customer->id
            && $event->active === false);
    }

    public function test_the_admin_application_review_dispatches_its_event(): void
    {
        $deliveryMan = DeliveryMan::query()->first();

        if (! $deliveryMan) {
            $this->markTestSkipped('dataset has no delivery man');
        }

        Event::fake([DeliveryManApplicationReviewed::class]);

        $this->actingAsSuperAdmin()
            ->get(route('admin.users.delivery-man.application', ['id' => $deliveryMan->id, 'status' => 'approved']))
            ->assertRedirect();

        Event::assertDispatched(DeliveryManApplicationReviewed::class, fn (DeliveryManApplicationReviewed $event) => $event->deliveryMan->id === $deliveryMan->id
            && $event->approved === true);
    }

    public function test_the_admin_delivery_man_status_toggle_dispatches_its_event(): void
    {
        $deliveryMan = DeliveryMan::query()->first();

        if (! $deliveryMan) {
            $this->markTestSkipped('dataset has no delivery man');
        }

        Event::fake([DeliveryManStatusChanged::class]);

        $this->actingAsSuperAdmin()
            ->get(route('admin.users.delivery-man.status', ['id' => $deliveryMan->id, 'status' => 0]))
            ->assertRedirect();

        Event::assertDispatched(DeliveryManStatusChanged::class, fn (DeliveryManStatusChanged $event) => $event->deliveryMan->id === $deliveryMan->id
            && $event->active === false
            && $event->notifyByMail === true);
    }

    public function test_blocking_a_delivery_man_signs_them_out(): void
    {
        $deliveryMan = DeliveryMan::query()->first();

        if (! $deliveryMan) {
            $this->markTestSkipped('dataset has no delivery man');
        }

        Event::fake([DeliveryManStatusChanged::class]);
        $deliveryMan->forceFill(['auth_token' => 'a-live-dm-token'])->save();

        $this->actingAsSuperAdmin()
            ->get(route('admin.users.delivery-man.status', ['id' => $deliveryMan->id, 'status' => 0]))
            ->assertRedirect();

        $this->assertNull($deliveryMan->fresh()->auth_token);
    }

    public function test_pro_subscription_moments_push_the_seeded_message(): void
    {
        $customer = $this->customer();
        $subscription = (new ProCustomerSubscription)->forceFill(['id' => 55, 'user_id' => $customer->id]);
        $subscription->setRelation('user', $customer);

        $moments = [
            [new ProSubscriptionActivated($customer, $subscription, true), 'subscription_activated', translate('messages.Subscription Renewed'), 'customer_subscription_activated'],
            [new ProSubscriptionCanceled($customer, $subscription), 'subscription_canceled', translate('messages.Subscription Canceled'), 'subscription_canceled'],
            [new ProSubscriptionExpiringSoon($subscription), 'subscription_expire_reminder', translate('messages.Subscription Expire Reminder'), 'customer_subscription_expire_reminder'],
            [new ProSubscriptionExpired($subscription), 'subscription_expired', translate('messages.Subscription Expire Message'), 'subscription_expired'],
        ];

        $moments = array_filter($moments, fn (array $moment) => NotificationMessage::where('key', $moment[1])->where('status', 1)->exists());

        if ($moments === []) {
            $this->markTestSkipped('dataset has no active pro subscription copy');
        }

        foreach ($moments as [$event, $messageKey, $title, $type]) {
            Queue::fake();

            event($event);

            $pushes = $this->firebasePushes();

            $this->assertCount(1, $pushes, $messageKey);
            $this->assertSame($title, data_get($pushes[0]->payload, 'message.data.title'), $messageKey);
            $this->assertSame($type, data_get($pushes[0]->payload, 'message.data.type'), $messageKey);
        }
    }

    public function test_a_monthly_order_reminder_pushes_and_is_marked_sent(): void
    {
        $user = User::query()->first();

        if (! $user || ! NotificationMessage::where('key', 'monthly_order_reminder')->where('status', 1)->exists()) {
            $this->markTestSkipped('dataset has no user or no reminder copy');
        }

        $reminder = MonthlyOrderReminder::create([
            'user_id' => $user->id,
            'order_id' => 1,
            'remind_at' => now(),
            'status' => 'pending',
        ]);
        $reminder->setRelation('user', $user->forceFill(['cm_firebase_token' => 'a-reminder-token']));
        Queue::fake();

        MonthlyOrderReminderDue::dispatch($reminder);

        $pushes = $this->firebasePushes();

        $this->assertCount(1, $pushes);
        $this->assertSame('monthly_order_reminder', data_get($pushes[0]->payload, 'message.data.type'));
        $this->assertSame('sent', $reminder->fresh()->status);
    }

    public function test_a_monthly_order_reminder_without_a_token_stays_pending(): void
    {
        $user = User::query()->first();

        if (! $user) {
            $this->markTestSkipped('dataset has no user');
        }

        $reminder = MonthlyOrderReminder::create([
            'user_id' => $user->id,
            'order_id' => 1,
            'remind_at' => now(),
            'status' => 'pending',
        ]);
        $reminder->setRelation('user', $user->forceFill(['cm_firebase_token' => null]));
        Queue::fake();

        MonthlyOrderReminderDue::dispatch($reminder);

        // `assertNothingPushed()` no longer holds: with a socket channel available,
        // `NotificationRouter::send()` queues a `RouteNotification` even for a recipient with no
        // device token — it bails only when channel, token and web topic are all empty. What this
        // test is about is that nothing reaches a device and the reminder is left for the next run,
        // so it asserts the Firebase leg is empty instead of asserting no job at all.
        $this->assertSame([], $this->firebasePushes()->all(), 'nothing should reach a device without a token');
        Queue::assertNotPushed(SendPushNotification::class);
        $this->assertSame('pending', $reminder->fresh()->status);
    }

    public function test_collected_cash_pushes_and_emails_the_delivery_man(): void
    {
        $this->enableNotifications();
        $deliveryMan = $this->deliveryMan();
        Queue::fake();

        DeliveryManCashCollected::dispatch($this->accountTransaction(), $deliveryMan);

        $pushes = $this->devicePushesTo('a-dm-token');

        $this->assertCount(1, $pushes);
        $this->assertSame(NotificationMessages::cashCollectedByAdmin()['title'], data_get($pushes[0]->payload, 'message.data.title'));
        $this->assertSame('rider@example.test', $this->mailsOf(CollectCashMail::class)[0]->recipient);
    }

    public function test_cash_paid_online_only_emails_the_delivery_man(): void
    {
        $this->enableNotifications();
        Queue::fake();

        DeliveryManCashPaidOnline::dispatch($this->accountTransaction(), $this->deliveryMan());

        $this->assertCount(1, $this->mailsOf(CollectCashMail::class));
        $this->assertSame([], $this->devicePushesTo('a-dm-token'));
    }

    public function test_loyalty_point_moves_push_the_delivery_man(): void
    {
        $this->enableNotifications();
        $history = (new DeliverymanLoyaltyPointHistory)->forceFill(['id' => 41]);
        Queue::fake();

        DeliveryManLoyaltyPointsChanged::dispatch($this->deliveryMan(), $history, 25, true);

        $pushes = $this->devicePushesTo('a-dm-token');

        $this->assertCount(1, $pushes);
        $this->assertStringContainsString('25', data_get($pushes[0]->payload, 'message.data.body'));
    }

    public function test_a_referral_bonus_pushes_the_delivery_man(): void
    {
        $this->enableNotifications();
        $history = (new DeliverymanReferralHistory)->forceFill(['id' => 12]);
        Queue::fake();

        DeliveryManReferralBonusCredited::dispatch($this->deliveryMan(), 50, $history);

        $pushes = $this->devicePushesTo('a-dm-token');

        $this->assertCount(1, $pushes);
        $this->assertSame('deliveryman_referral', data_get($pushes[0]->payload, 'message.data.type'));
        $this->assertSame('12', data_get($pushes[0]->payload, 'message.data.data_id'));
    }

    public function test_closed_delivery_man_earning_gates_send_nothing(): void
    {
        $this->enableNotifications('inactive');
        Queue::fake();

        DeliveryManCashCollected::dispatch($this->accountTransaction(), $this->deliveryMan());
        DeliveryManLoyaltyPointsChanged::dispatch($this->deliveryMan(), (new DeliverymanLoyaltyPointHistory)->forceFill(['id' => 41]), 25, true);
        DeliveryManReferralBonusCredited::dispatch($this->deliveryMan(), 50, (new DeliverymanReferralHistory)->forceFill(['id' => 12]));

        $this->assertSame([], $this->devicePushesTo('a-dm-token'));
        $this->assertSame([], $this->mailsOf(CollectCashMail::class));
    }

    private function accountTransaction(): AccountTransaction
    {
        return (new AccountTransaction)->forceFill(['id' => 31, 'from_type' => 'deliveryman', 'from_id' => 9, 'amount' => 100]);
    }

    private function enableNotifications(string $status = 'active'): void
    {
        foreach (self::SETTINGS as [$type, $key]) {
            NotificationSetting::where('type', $type)->where('key', $key)->delete();
            NotificationSetting::create([
                'type' => $type,
                'key' => $key,
                'module_type' => 'all',
                'title' => 'Account notification test',
                'mail_status' => $status,
                'push_notification_status' => $status,
                'sms_status' => 'inactive',
            ]);
        }

        config()->set('mail.status', 1);

        foreach (self::MAIL_TEMPLATES as $template) {
            BusinessSetting::updateOrCreate(['key' => $template], ['value' => '1']);
        }
    }

    private function customer(): User
    {
        $customer = new User;
        $customer->forceFill([
            'id' => 7,
            'cm_firebase_token' => 'a-valid-token',
            'email' => 'ada@example.test',
            'f_name' => 'Ada',
            'l_name' => 'Lovelace',
        ])->syncOriginal();

        return $customer;
    }

    private function withdrawRequest(): WithdrawRequest
    {
        $withdrawRequest = new WithdrawRequest;
        $withdrawRequest->forceFill(['delivery_man_id' => 9, 'amount' => 10]);
        $withdrawRequest->setRelation('deliveryman', $this->deliveryMan());

        return $withdrawRequest;
    }

    private function deliveryMan(): DeliveryMan
    {
        $deliveryMan = new DeliveryMan;
        $deliveryMan->forceFill([
            'id' => 9,
            'fcm_token' => 'a-dm-token',
            'email' => 'rider@example.test',
            'f_name' => 'Rider',
            'l_name' => 'One',
        ])->syncOriginal();

        return $deliveryMan;
    }
}
