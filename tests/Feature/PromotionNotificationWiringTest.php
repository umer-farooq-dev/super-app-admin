<?php

namespace Tests\Feature;

use App\Events\Promotion\PromotionEnrollmentWentLive;
use App\Events\Promotion\PromotionEnrollmentWithdrawn;
use App\Events\Promotion\PromotionInvitationDeclined;
use App\Events\Promotion\PromotionJoinRequested;
use App\Events\Promotion\PromotionJoinRequestReviewed;
use App\Events\Promotion\PromotionStoreRemoved;
use App\Jobs\Notification\SendPushNotification;
use App\Mail\PromotionEnrollmentMail;
use App\Models\NotificationMessage;
use App\Listeners\Notifications\SendPromotionJoinRequestNotification;
use App\Models\BogoOffer;
use App\Models\BusinessSetting;
use App\Models\HappyHour;
use App\Models\NotificationSetting;
use App\Models\Store;
use App\Models\StoreNotificationSetting;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use App\Support\Notification\StoreNotificationSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use ReflectionMethod;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class PromotionNotificationWiringTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private const TRANSITIONS = [
        'storeRequestedJoin' => ['{p}_join_request', 'admin_{p}_join_request'],
        'adminInvitedStore' => ['store_{p}_invitation'],
        'adminApproved' => ['{p}_join_accepted'],
        'adminRejected' => ['{p}_join_denied'],
        'enrollmentWentLive' => ['store_{p}_join_approval', 'admin_{p}_invitation_accepted', 'customer_{p}_offer_live'],
        'storeDeclinedInvitation' => ['admin_{p}_invitation_declined'],
        'storeWithdrew' => ['store_{p}_offer_withdrawn', 'admin_withdrawn'],
        'adminRemovedStore' => ['store_{p}_join_rejection'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        NotificationMessages::forgetPromotionCopy();
        config()->set('queue.default', 'database');
    }

    public function test_every_key_the_notifier_uses_is_seeded(): void
    {
        $moduleTypes = collect(config('module.module_type'))
            ->filter(fn ($type) => config('module.'.$type.'.promotions'))
            ->values();

        $this->assertNotEmpty($moduleTypes, 'no module type declares the promotions flag');

        $missing = [];

        foreach ([BogoOffer::PROMOTION, HappyHour::PROMOTION] as $promotion) {
            foreach ($this->keysFor($promotion) as $key) {
                foreach ($moduleTypes as $moduleType) {
                    $exists = NotificationMessage::where('key', $key)
                        ->whereIn('module_type', [$moduleType, 'all'])
                        ->exists();

                    if (! $exists) {
                        $missing[] = $key.' ('.$moduleType.')';
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'notifier keys with no seeded copy: '.implode(', ', $missing));
    }

    public function test_every_seeded_promotion_message_is_reachable(): void
    {
        $reachable = collect([BogoOffer::PROMOTION, HappyHour::PROMOTION])
            ->flatMap(fn ($promotion) => $this->keysFor($promotion))
            ->unique();

        $seeded = NotificationMessage::query()
            ->where(fn ($q) => $q->where('key', 'like', '%bogo%')->orWhere('key', 'like', '%happy_hour%'))
            ->distinct()
            ->pluck('key');

        $this->assertNotEmpty($seeded, 'no promotion notification copy is seeded at all');

        $orphaned = $seeded->diff($reachable)->values()->all();

        $this->assertSame([], $orphaned, 'seeded copy no transition sends: '.implode(', ', $orphaned));
    }

    public function test_the_seeded_copy_is_used_and_interpolated(): void
    {
        $data = NotificationMessages::promotionEnrollment(
            key: 'store_bogo_invitation',
            moduleType: 'grocery',
            replace: ['offerTitle' => 'Buy 2 Get 1', 'storeName' => 'Acme Mart'],
            title: 'New invitation',
        );

        $this->assertSame('New invitation', $data['title']);
        $this->assertStringContainsString('Acme Mart', $data['description']);
        $this->assertStringContainsString('Buy 2 Get 1', $data['description']);
        $this->assertStringNotContainsString('{', $data['description'], 'a placeholder survived');
    }

    public function test_an_unknown_key_falls_back_rather_than_sending_nothing(): void
    {
        $data = NotificationMessages::promotionEnrollment('a_key_nobody_seeded', 'grocery');

        $this->assertNotSame('', trim($data['description']));
    }

    public function test_edited_copy_is_what_gets_sent(): void
    {
        $row = NotificationMessage::where('key', 'store_bogo_invitation')
            ->where('module_type', 'grocery')
            ->first();

        if (! $row) {
            $this->markTestSkipped('promotion notification copy is not seeded in this dataset');
        }

        $row->update(['message' => 'Rewritten by an operator: {offerTitle}']);
        NotificationMessages::forgetPromotionCopy();

        $data = NotificationMessages::promotionEnrollment(
            'store_bogo_invitation',
            'grocery',
            ['offerTitle' => 'Half Price Tuesday']
        );

        $this->assertSame('Rewritten by an operator: Half Price Tuesday', $data['description']);
    }

    public function test_every_gated_key_is_in_the_canonical_store_list(): void
    {
        $method = new ReflectionMethod(SendPromotionJoinRequestNotification::class, 'settingKey');
        $method->setAccessible(true);
        $notifier = app(SendPromotionJoinRequestNotification::class);

        $storeKeys = collect(StoreNotificationSettings::getStoreNotificationSetupData(1))
            ->pluck('key')
            ->all();

        foreach ([BogoOffer::PROMOTION, HappyHour::PROMOTION] as $promotion) {
            $this->assertContains(
                $method->invoke($notifier, $promotion, 'store'),
                $storeKeys,
                $promotion.' has no per-store toggle, so no store can ever be notified about it'
            );
        }
    }

    public function test_every_gated_admin_key_is_seeded(): void
    {
        $method = new ReflectionMethod(SendPromotionJoinRequestNotification::class, 'settingKey');
        $method->setAccessible(true);
        $notifier = app(SendPromotionJoinRequestNotification::class);

        foreach ([BogoOffer::PROMOTION, HappyHour::PROMOTION] as $promotion) {
            $key = $method->invoke($notifier, $promotion, 'admin');

            $this->assertTrue(
                DB::table('notification_settings')->where('key', $key)->where('type', 'admin')->exists(),
                $key.' is gated on but never seeded, so the admin is told nothing'
            );
        }
    }

    public function test_a_join_request_pushes_the_store_and_emails_the_admin(): void
    {
        [$store, $offer] = $this->enrollment();
        Queue::fake();

        PromotionJoinRequested::dispatch(BogoOffer::PROMOTION, $offer, $store);

        $this->assertCount(1, $this->devicePushesTo('a-promo-vendor-token'));
        $this->assertNotSame([], $this->mailsOf(PromotionEnrollmentMail::class));
    }

    public function test_a_join_review_pushes_the_store_for_both_outcomes(): void
    {
        [$store, $offer] = $this->enrollment();

        foreach ([true, false] as $approved) {
            Queue::fake();

            PromotionJoinRequestReviewed::dispatch(BogoOffer::PROMOTION, $offer, $store, $approved);

            $this->assertCount(1, $this->devicePushesTo('a-promo-vendor-token'), $approved ? 'approved' : 'denied');
        }
    }

    public function test_a_live_enrollment_pushes_the_store_and_broadcasts_to_the_zone_customers(): void
    {
        [$store, $offer] = $this->enrollment();
        Queue::fake();

        PromotionEnrollmentWentLive::dispatch(BogoOffer::PROMOTION, $offer, $store);

        $this->assertCount(1, $this->devicePushesTo('a-promo-vendor-token'));
        $this->assertSame(["zone_{$store->zone_id}_module_{$store->module_id}_customer"], $this->pushedTopics());
    }

    public function test_a_withdrawal_and_a_removal_both_push_the_store(): void
    {
        [$store, $offer] = $this->enrollment();

        foreach ([PromotionEnrollmentWithdrawn::class, PromotionStoreRemoved::class] as $event) {
            Queue::fake();

            $event::dispatch(BogoOffer::PROMOTION, $offer, $store);

            $this->assertCount(1, $this->devicePushesTo('a-promo-vendor-token'), $event);
        }
    }

    public function test_a_declined_invitation_only_emails_the_admin(): void
    {
        [$store, $offer] = $this->enrollment();
        Queue::fake();

        PromotionInvitationDeclined::dispatch(BogoOffer::PROMOTION, $offer, $store);

        $this->assertSame([], Queue::pushed(SendPushNotification::class)->all());
        $this->assertCount(1, $this->mailsOf(PromotionEnrollmentMail::class));
    }

    public function test_a_closed_store_gate_stops_the_promotion_push(): void
    {
        [$store, $offer] = $this->enrollment();
        StoreNotificationSetting::where('store_id', $store->id)
            ->where('key', 'bogo_offer_enrollment')
            ->update(['push_notification_status' => 'inactive']);
        NotificationGate::flush();
        Queue::fake();

        PromotionJoinRequested::dispatch(BogoOffer::PROMOTION, $offer, $store);

        $this->assertSame([], $this->devicePushesTo('a-promo-vendor-token'));
    }

    private function enrollment(): array
    {
        $store = Store::with(['vendor', 'module', 'zone'])
            ->whereHas('vendor')
            ->whereNotNull('zone_id')
            ->whereNotNull('module_id')
            ->first();

        $offer = BogoOffer::first();

        if (! $store || ! $offer) {
            $this->markTestSkipped('dataset has no store with a vendor or no bogo offer');
        }

        $store->vendor->forceFill(['firebase_token' => 'a-promo-vendor-token'])->save();
        $store->setRelation('vendor', $store->vendor->fresh());

        NotificationSetting::where('key', 'bogo_offer_enrollment')->update(['push_notification_status' => 'active', 'mail_status' => 'active']);
        NotificationSetting::where('key', 'bogo_offer_request')->update(['push_notification_status' => 'active', 'mail_status' => 'active']);
        NotificationSetting::where('key', 'customer_bogo_offer')->update(['push_notification_status' => 'active', 'mail_status' => 'active']);
        StoreNotificationSettings::install($store->id);
        StoreNotificationSetting::where('store_id', $store->id)->update(['push_notification_status' => 'active', 'mail_status' => 'active']);
        NotificationGate::flush();

        BusinessSetting::updateOrCreate(['key' => 'bogo_request_mail_status_store'], ['value' => '1']);
        config()->set('mail.status', 1);

        return [$store, $offer];
    }

    private function keysFor(string $promotion): array
    {
        $method = new ReflectionMethod(SendPromotionJoinRequestNotification::class, 'messageKey');
        $method->setAccessible(true);
        $notifier = app(SendPromotionJoinRequestNotification::class);

        return collect(self::TRANSITIONS)
            ->flatten()
            ->map(fn ($event) => $method->invoke($notifier, $promotion, $event))
            ->unique()
            ->values()
            ->all();
    }
}
