<?php

namespace Tests\Feature;

use App\Events\Wallet\CashbackCredited;
use App\Events\Wallet\LoyaltyPointsEarned;
use App\Events\Wallet\LoyaltyPointsTransferredToWallet;
use App\Events\Wallet\ReferralBonusCredited;
use App\Events\Wallet\WalletFundAddedByAdmin;
use App\Events\Wallet\WalletFundAddedByPayment;
use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Listeners\Notifications\SendCashbackNotification;
use App\Listeners\Notifications\SendLoyaltyPointsNotification;
use App\Listeners\Notifications\SendReferralBonusNotification;
use App\Listeners\Notifications\SendWalletFundAddedNotification;
use App\Mail\AddFundToWallet;
use App\Models\BusinessSetting;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Models\WalletPayment;
use App\Models\WalletTransaction;
use App\Services\Payment\LoyaltyPointTransactionService;
use App\Support\Notification\NotificationMessages;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class WalletNotificationEventTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private const SETTING_KEYS = [
        'customer_referral_bonus_earning',
        'customer_loyalty_point_earning',
        'customer_add_fund_to_wallet',
        'customer_cashback',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('queue.default', 'database');
    }

    public function test_each_event_has_its_own_listener_and_one_listener_is_shared(): void
    {
        $listeners = Event::getRawListeners();
        $fundAdded = SendWalletFundAddedNotification::class;

        $this->assertSame([SendLoyaltyPointsNotification::class], $listeners[LoyaltyPointsEarned::class]);
        $this->assertSame([SendCashbackNotification::class], $listeners[CashbackCredited::class]);
        $this->assertSame([SendReferralBonusNotification::class, $fundAdded], $listeners[ReferralBonusCredited::class]);
        $this->assertSame([$fundAdded], $listeners[WalletFundAddedByAdmin::class]);
        $this->assertSame([$fundAdded], $listeners[WalletFundAddedByPayment::class]);
        $this->assertSame([$fundAdded], $listeners[LoyaltyPointsTransferredToWallet::class]);
    }

    public function test_every_wallet_credit_sends_the_same_fund_added_notification(): void
    {
        $this->enableNotifications();
        $firstPayload = null;

        foreach ($this->walletCreditEvents() as $name => $event) {
            Queue::fake();
            event($event);

            $fundAddedPush = $this->firebasePushes()
                ->first(fn (object $push) => data_get($push->payload, 'message.data.type') === 'add_fund');

            $this->assertNotNull($fundAddedPush, $name.' sent no fund-added push');
            $firstPayload ??= $fundAddedPush->payload;
            $this->assertSame($firstPayload, $fundAddedPush->payload, $name.' sent a different fund-added push');
            Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->recipient === 'ada@example.test');
        }
    }

    public function test_a_referral_sends_the_bonus_push_then_the_fund_added_push_and_email(): void
    {
        $this->enableNotifications();
        Queue::fake();

        ReferralBonusCredited::dispatch($this->customer(), 50, 'Grace Hopper', $this->walletTransaction(), ['order_id' => 1]);

        $this->assertSame(['referral_code', 'add_fund'], $this->pushedTypes());
        Queue::assertPushed(SendMailNotification::class, 1);
    }

    public function test_the_referral_push_matches_the_old_payload_for_orders_trips_and_bookings(): void
    {
        $this->enableNotifications();

        foreach ([['order_id' => 1], ['trip_id' => 1], ['order_id' => 77]] as $pushData) {
            Queue::fake();

            SendPushNotification::toDevice('a-valid-token', NotificationMessages::referralWalletCredit(50, 'Grace Hopper', $pushData));
            ReferralBonusCredited::dispatch($this->customer(), 50, 'Grace Hopper', $this->walletTransaction(), $pushData);

            $pushes = $this->firebasePushes();

            $this->assertSame($pushes[0]->payload, $pushes[1]->payload, json_encode($pushData));
        }
    }

    public function test_the_loyalty_cashback_and_fund_added_pushes_match_the_old_payloads(): void
    {
        $this->enableNotifications();

        foreach ([['order_id' => 99], ['trip_id' => 99]] as $pushData) {
            Queue::fake();

            SendPushNotification::toDevice('a-valid-token', NotificationMessages::loyaltyPointsEarned(12, $pushData));
            LoyaltyPointsEarned::dispatch($this->customer(), 12, $pushData);
            SendPushNotification::toDevice('a-valid-token', NotificationMessages::cashbackCredited(25, $pushData));
            CashbackCredited::dispatch($this->customer(), 25, $pushData);

            // Paired by `type`, not by index: `firebasePushes()` returns the directly-queued
            // pushes first and the routed ones after, so the old [0]==[1], [2]==[3] pairing no
            // longer lines a direct push up with its event-driven twin.
            $byType = $this->firebasePushes()
                ->map(fn (object $push) => $push->payload)
                ->groupBy(fn (array $payload) => data_get($payload, 'message.data.type'));

            $this->assertSame(['cashback', 'loyalty_point'], $byType->keys()->sort()->values()->all());

            foreach (['loyalty_point', 'cashback'] as $type) {
                $pair = $byType->get($type);
                $this->assertCount(2, $pair, $type.' should have a direct push and its event twin');
                $this->assertSame($pair[0], $pair[1], $type.' '.json_encode($pushData));
            }
        }

        Queue::fake();

        SendPushNotification::toDevice('a-valid-token', NotificationMessages::fundAddedToWallet());
        WalletFundAddedByAdmin::dispatch($this->customer(), $this->walletTransaction());

        $payloads = $this->firebasePushes()->map(fn (object $push) => $push->payload)->values();

        $this->assertCount(2, $payloads);
        $this->assertSame($payloads[0], $payloads[1]);
    }

    public function test_a_payment_top_up_pushes_and_emails(): void
    {
        $this->enableNotifications();
        Queue::fake();

        WalletFundAddedByPayment::dispatch($this->customer(), $this->walletTransaction());

        $this->assertSame(['add_fund'], $this->pushedTypes());
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof AddFundToWallet
            && $job->recipient === 'ada@example.test');
    }

    public function test_a_failed_wallet_write_still_pushes_but_sends_no_email(): void
    {
        $this->enableNotifications();
        Queue::fake();

        ReferralBonusCredited::dispatch($this->customer(), 50, 'Grace Hopper', false, ['order_id' => 1]);

        $this->assertSame(['referral_code', 'add_fund'], $this->pushedTypes());
        Queue::assertNotPushed(SendMailNotification::class);
    }

    public function test_a_loyalty_transfer_now_emails_on_the_customer_gate(): void
    {
        $this->enableNotifications();
        Queue::fake();

        LoyaltyPointsTransferredToWallet::dispatch($this->customer(), $this->walletTransaction());

        $this->assertSame(['add_fund'], $this->pushedTypes());
        Queue::assertPushed(SendMailNotification::class, 1);
    }

    public function test_a_closed_gate_sends_nothing(): void
    {
        $this->enableNotifications(push: 'inactive', mail: 'inactive');
        Queue::fake();

        LoyaltyPointsEarned::dispatch($this->customer(), 12, ['order_id' => 99]);
        CashbackCredited::dispatch($this->customer(), 25, ['order_id' => 99]);

        foreach ($this->walletCreditEvents() as $event) {
            event($event);
        }

        Queue::assertNothingPushed();
    }

    public function test_a_missing_token_skips_the_push_but_not_the_email(): void
    {
        $this->enableNotifications();
        Queue::fake();

        WalletFundAddedByAdmin::dispatch($this->customer(token: null), $this->walletTransaction());

        Queue::assertNotPushed(SendPushNotification::class);
        Queue::assertPushed(SendMailNotification::class, 1);
    }

    public function test_the_admin_add_fund_screen_dispatches_its_event(): void
    {
        $customer = User::query()->first();

        if (! $customer) {
            $this->markTestSkipped('dataset has no customer');
        }

        $this->saveSettings(['wallet_status' => '1']);
        Event::fake([WalletFundAddedByAdmin::class]);

        $this->actingAsSuperAdmin()
            ->post(route('admin.users.customer.wallet.add-fund'), [
                'customer_id' => $customer->id,
                'amount' => 5,
                'reference' => 'wallet event test',
            ])
            ->assertOk();

        Event::assertDispatched(WalletFundAddedByAdmin::class, fn (WalletFundAddedByAdmin $event) => $event->user->id === $customer->id
            && $event->transaction->transaction_type === 'add_fund_by_admin');
    }

    public function test_a_payment_success_dispatches_its_event(): void
    {
        $customer = User::query()->first();

        if (! $customer) {
            $this->markTestSkipped('dataset has no customer');
        }

        $this->saveSettings(['wallet_status' => '1']);

        $payment = new WalletPayment;
        $payment->forceFill(['user_id' => $customer->id, 'amount' => 10, 'payment_status' => 'pending', 'payment_method' => 'test'])->save();

        Event::fake([WalletFundAddedByPayment::class]);

        wallet_success((object) [
            'attribute_id' => $payment->id,
            'payment_method' => 'test',
            'payer_id' => $customer->id,
            'payment_amount' => 10,
        ]);

        Event::assertDispatched(WalletFundAddedByPayment::class, fn (WalletFundAddedByPayment $event) => $event->user->id === $customer->id
            && $event->transaction instanceof WalletTransaction
            && $event->transaction->transaction_type === 'add_fund');
    }

    public function test_the_loyalty_transfer_service_dispatches_its_event(): void
    {
        $customer = User::query()->first();

        if (! $customer) {
            $this->markTestSkipped('dataset has no customer');
        }

        $this->saveSettings(['wallet_status' => '1', 'loyalty_point_status' => '1', 'loyalty_point_exchange_rate' => '10']);
        $customer->forceFill(['loyalty_point' => 500])->save();
        Event::fake([LoyaltyPointsTransferredToWallet::class]);

        $this->assertTrue(app(LoyaltyPointTransactionService::class)->transferToWallet(user: $customer, point: 100, reference: 'wallet event test'));

        Event::assertDispatched(LoyaltyPointsTransferredToWallet::class, fn (LoyaltyPointsTransferredToWallet $event) => $event->user->id === $customer->id
            && $event->transaction->transaction_type === 'loyalty_point');
    }

    private function walletCreditEvents(): array
    {
        $customer = $this->customer();
        $transaction = $this->walletTransaction();

        return [
            'referral' => new ReferralBonusCredited($customer, 50, 'Grace Hopper', $transaction, ['order_id' => 1]),
            'admin top-up' => new WalletFundAddedByAdmin($customer, $transaction),
            'payment top-up' => new WalletFundAddedByPayment($customer, $transaction),
            'loyalty transfer' => new LoyaltyPointsTransferredToWallet($customer, $transaction),
        ];
    }

    private function enableNotifications(string $push = 'active', string $mail = 'active'): void
    {
        NotificationSetting::whereIn('key', self::SETTING_KEYS)->delete();

        foreach (self::SETTING_KEYS as $key) {
            NotificationSetting::create([
                'type' => 'customer',
                'key' => $key,
                'module_type' => 'all',
                'title' => 'Wallet notification test',
                'mail_status' => $mail,
                'push_notification_status' => $push,
                'sms_status' => 'inactive',
            ]);
        }

        config()->set('mail.status', 1);
        $this->saveSettings(['add_fund_mail_status_user' => '1']);
    }

    private function saveSettings(array $settings): void
    {
        foreach ($settings as $key => $value) {
            BusinessSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    private function customer(?string $token = 'a-valid-token'): User
    {
        $customer = new User;
        $customer->forceFill([
            'id' => 7,
            'cm_firebase_token' => $token,
            'email' => 'ada@example.test',
            'f_name' => 'Ada',
            'l_name' => 'Lovelace',
        ])->syncOriginal();

        return $customer;
    }

    private function walletTransaction(): WalletTransaction
    {
        $transaction = new WalletTransaction;
        $transaction->forceFill(['id' => 11, 'user_id' => 7, 'credit' => 50, 'balance' => 50]);

        return $transaction;
    }

    /**
     * Reads through `firebasePushes()` rather than `Queue::pushed(SendPushNotification::class)`.
     *
     * Wallet notifications now go out via a queued `RouteNotification`, which decides socket vs
     * Firebase when it runs — and under `Queue::fake()` it never runs, so the final push job is
     * never queued and a direct read sees nothing. The trait produces the Firebase leg from the
     * routed job's own code and concatenates it with any push queued directly.
     */
    private function pushedTypes(): array
    {
        return $this->firebasePushes()
            ->map(fn (object $push) => data_get($push->payload, 'message.data.type'))
            ->values()
            ->all();
    }
}
