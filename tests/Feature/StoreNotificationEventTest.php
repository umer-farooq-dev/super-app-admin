<?php

namespace Tests\Feature;

use App\Models\EmployeeRole;
use App\Models\VendorEmployee;
use App\Models\UserNotification;
use App\Events\Promotion\BundleCreatedByAdmin;
use App\Events\Promotion\PromotionInvitationSent;
use App\Events\Store\StoreVerifiedBadgeChanged;
use App\Events\Zone\ZoneDeactivated;
use App\Listeners\Notifications\SendBundleCreatedByAdminNotification;
use App\Listeners\Notifications\SendPromotionInvitationNotification;
use App\Listeners\Notifications\SendVerifiedSellerNotification;
use App\Listeners\Notifications\SendZoneDeactivatedNotification;
use App\Models\BogoOffer;
use App\Events\Store\AdvertisementCreatedByAdmin;
use App\Events\Store\AdvertisementRequested;
use App\Events\Store\AdvertisementStatusChanged;
use App\Events\Store\CampaignJoinRequested;
use App\Events\Store\CampaignJoinRequestReviewed;
use App\Events\Store\ProductRequestReviewed;
use App\Events\Store\StoreApplicationReviewed;
use App\Events\Store\StoreRegistered;
use App\Events\Store\StoreStatusChanged;
use App\Events\Store\StoreSubscriptionCanceled;
use App\Events\Store\StoreSubscriptionPurchased;
use App\Events\Store\StoreWithdrawRequested;
use App\Events\Store\StoreWithdrawRequestReviewed;
use App\Events\Store\SubscriptionPackageUpdated;
use App\Jobs\Notification\SendMailNotification;
use App\Jobs\Notification\SendPushNotification;
use App\Listeners\Notifications\SendAdvertisementCreatedNotification;
use App\Listeners\Notifications\SendAdvertisementRequestNotification;
use App\Listeners\Notifications\SendAdvertisementStatusNotification;
use App\Listeners\Notifications\SendCampaignJoinRequestNotification;
use App\Listeners\Notifications\SendCampaignJoinReviewNotification;
use App\Listeners\Notifications\SendProductReviewNotification;
use App\Listeners\Notifications\SendStoreApplicationReviewNotification;
use App\Listeners\Notifications\SendStoreRegistrationNotification;
use App\Listeners\Notifications\SendStoreStatusNotification;
use App\Listeners\Notifications\SendStoreSubscriptionCanceledNotification;
use App\Listeners\Notifications\SendStoreSubscriptionNotification;
use App\Listeners\Notifications\SendStoreWithdrawRequestNotification;
use App\Listeners\Notifications\SendStoreWithdrawReviewNotification;
use App\Listeners\Notifications\SendSubscriptionPlanUpdateNotification;
use App\Mail\AdminAdversitementMail;
use App\Mail\AdversitementStatusMail;
use App\Mail\CampaignRequestMail;
use App\Mail\StoreRegistration;
use App\Mail\SubscriptionCancel;
use App\Mail\SubscriptionRenewOrShift;
use App\Mail\SubscriptionPlanUpdate;
use App\Mail\SubscriptionSuccessful;
use App\Mail\VendorCampaignRequestMail;
use App\Mail\VendorProductMail;
use App\Mail\VendorSelfRegistration;
use App\Mail\VendorStatus;
use App\Mail\WithdrawRequestMail;
use App\Models\Advertisement;
use App\Models\BusinessSetting;
use App\Models\Campaign;
use App\Models\NotificationSetting;
use App\Models\Store;
use App\Models\StoreNotificationSetting;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPackage;
use App\Models\SubscriptionTransaction;
use App\Models\Vendor;
use App\Models\WithdrawRequest;
use App\Models\Zone;
use App\Services\Admin\AdminService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\NotificationMessages;
use Modules\Rental\Emails\ProviderSelfRegistration as RentalProviderSelfRegistration;
use Modules\Rental\Emails\ProviderStatus as RentalProviderStatus;
use Modules\Service\Emails\ProviderSelfRegistration as ServiceProviderSelfRegistration;
use Modules\Service\Emails\ProviderStatus as ServiceProviderStatus;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class StoreNotificationEventTest extends TestCase
{
    use DatabaseTransactions, InspectsNotifications;

    private const SETTINGS = [
        ['store', 'store_account_block'],
        ['store', 'store_account_unblock'],
        ['store', 'store_registration'],
        ['admin', 'store_self_registration'],
        ['store', 'store_registration_approval'],
        ['store', 'store_registration_deny'],
        ['store', 'store_withdraw_approve'],
        ['store', 'store_withdraw_rejaction'],
        ['admin', 'campaign_join_request'],
        ['store', 'store_campaign_join_request'],
        ['store', 'store_campaign_join_approval'],
        ['store', 'store_campaign_join_rejaction'],
        ['store', 'store_product_approve'],
        ['store', 'store_product_reject'],
        ['store', 'store_advertisement_create_by_admin'],
        ['store', 'store_advertisement_approval'],
        ['store', 'store_advertisement_deny'],
        ['store', 'store_advertisement_pause'],
        ['store', 'store_advertisement_resume'],
        ['admin', 'advertisement_add'],
        ['admin', 'advertisement_update'],
        ['store', 'store_subscription_renew'],
        ['store', 'store_subscription_shift'],
        ['store', 'store_subscription_success'],
        ['store', 'store_subscription_cancel'],
        ['store', 'store_subscription_plan_update'],
        ['admin', 'withdraw_request'],
    ];

    private const MAIL_TEMPLATES = [
        'suspend_mail_status_store',
        'unsuspend_mail_status_store',
        'registration_mail_status_store',
        'store_registration_mail_status_admin',
        'approve_mail_status_store',
        'deny_mail_status_store',
        'withdraw_approve_mail_status_store',
        'withdraw_deny_mail_status_store',
        'campaign_request_mail_status_admin',
        'campaign_request_mail_status_store',
        'campaign_approve_mail_status_store',
        'campaign_deny_mail_status_store',
        'product_approve_mail_status_store',
        'product_deny_mail_status_store',
        'advertisement_create_mail_status_store',
        'advertisement_approved_mail_status_store',
        'advertisement_deny_mail_status_store',
        'advertisement_pause_mail_status_store',
        'advertisement_resume_mail_status_store',
        'new_advertisement_mail_status_admin',
        'update_advertisement_mail_status_admin',
        'subscription_renew_mail_status_store',
        'subscription_shift_mail_status_store',
        'subscription_successful_mail_status_store',
        'subscription_cancel_mail_status_store',
        'subscription_plan_upadte_mail_status_store',
        'withdraw_request_mail_status_admin',
    ];

    private const PROVIDER_SETTINGS = [
        'rental' => ['provider_account_block', 'provider_account_unblock', 'provider_registration_approval', 'provider_registration_deny'],
        'service' => ['service_provider_account_block', 'service_provider_account_unblock', 'service_provider_registration_approval', 'service_provider_registration_deny'],
    ];

    private const PROVIDER_MAIL_TEMPLATES = [
        'rental' => ['rental_suspend_mail_status_provider', 'rental_unsuspend_mail_status_provider', 'rental_approve_mail_status_provider', 'rental_deny_mail_status_provider'],
        'service' => ['service_suspend_mail_status_provider', 'service_unsuspend_mail_status_provider', 'service_approve_mail_status_provider', 'service_deny_mail_status_provider'],
    ];

    private ?Store $store = null;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('queue.default', 'database');
        $this->store = Store::withoutGlobalScopes()
            ->whereHas('vendor')
            ->whereHas('module', fn ($query) => $query->whereNotIn('module_type', ['rental', 'service']))
            ->first();

        if (! $this->store) {
            $this->markTestSkipped('dataset has no store with a vendor');
        }

        $this->store->vendor->forceFill(['firebase_token' => 'a-vendor-token', 'email' => 'vendor@example.test'])->save();
        $this->store->forceFill(['email' => 'store@example.test'])->save();
        $this->store->refresh();
    }

    public function test_each_store_event_has_its_own_listener(): void
    {
        $listeners = Event::getRawListeners();

        $this->assertSame([SendStoreStatusNotification::class], $listeners[StoreStatusChanged::class]);
        $this->assertSame([SendStoreRegistrationNotification::class], $listeners[StoreRegistered::class]);
        $this->assertSame([SendStoreApplicationReviewNotification::class], $listeners[StoreApplicationReviewed::class]);
        $this->assertSame([SendStoreWithdrawReviewNotification::class], $listeners[StoreWithdrawRequestReviewed::class]);
        $this->assertSame([SendCampaignJoinRequestNotification::class], $listeners[CampaignJoinRequested::class]);
        $this->assertSame([SendCampaignJoinReviewNotification::class], $listeners[CampaignJoinRequestReviewed::class]);
        $this->assertSame([SendProductReviewNotification::class], $listeners[ProductRequestReviewed::class]);
        $this->assertSame([SendAdvertisementCreatedNotification::class], $listeners[AdvertisementCreatedByAdmin::class]);
        $this->assertSame([SendAdvertisementStatusNotification::class], $listeners[AdvertisementStatusChanged::class]);
        $this->assertSame([SendAdvertisementRequestNotification::class], $listeners[AdvertisementRequested::class]);
        $this->assertSame([SendStoreSubscriptionNotification::class], $listeners[StoreSubscriptionPurchased::class]);
        $this->assertSame([SendStoreSubscriptionCanceledNotification::class], $listeners[StoreSubscriptionCanceled::class]);
        $this->assertSame([SendSubscriptionPlanUpdateNotification::class], $listeners[SubscriptionPackageUpdated::class]);
        $this->assertSame([SendStoreWithdrawRequestNotification::class], $listeners[StoreWithdrawRequested::class]);
        $this->assertSame([SendVerifiedSellerNotification::class], $listeners[StoreVerifiedBadgeChanged::class]);
        $this->assertSame([SendZoneDeactivatedNotification::class], $listeners[ZoneDeactivated::class]);
        $this->assertSame([SendBundleCreatedByAdminNotification::class], $listeners[BundleCreatedByAdmin::class]);
        $this->assertSame([SendPromotionInvitationNotification::class], $listeners[PromotionInvitationSent::class]);
    }

    public function test_a_store_withdraw_request_emails_the_admin(): void
    {
        $this->enableNotifications();
        $withdrawRequest = new WithdrawRequest;
        $withdrawRequest->forceFill(['vendor_id' => $this->store->vendor_id, 'amount' => 10]);
        $withdrawRequest->setRelation('vendor', $this->store->vendor);
        Queue::fake();

        StoreWithdrawRequested::dispatch($withdrawRequest);

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof WithdrawRequestMail
            && $job->recipient === app(AdminService::class)->findSuperAdminEmail());
    }

    public function test_a_campaign_join_request_emails_the_admin_and_the_vendor(): void
    {
        $this->enableNotifications();
        Queue::fake();

        CampaignJoinRequested::dispatch($this->campaign(), $this->store);

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof CampaignRequestMail
            && $job->recipient === app(AdminService::class)->findSuperAdminEmail());
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof VendorCampaignRequestMail
            && $job->recipient === 'store@example.test');
    }

    public function test_a_campaign_review_sends_the_same_push_and_the_decision_email(): void
    {
        $this->enableNotifications();
        $campaign = $this->campaign();
        $oldPushes = [
            true => NotificationMessages::campaignNotice($campaign, translate('Campaign Request Approved'), translate('Campaign Request Has Been Approved By Admin')),
            false => NotificationMessages::campaignNotice($campaign, translate('Campaign Request Rejected'), translate('Campaign Request Has Been Rejected By Admin')),
        ];

        foreach ($oldPushes as $approved => $message) {
            $this->assertSamePushAsBefore(
                fn () => SendPushNotification::toDevice('a-vendor-token', $message),
                fn () => CampaignJoinRequestReviewed::dispatch($campaign, $this->store, (bool) $approved),
            );

            $mails = $this->mailsOf(VendorCampaignRequestMail::class);

            $this->assertCount(1, $mails);
            $this->assertSame('store@example.test', $mails[0]->recipient);
            $this->assertSame($approved ? 'approved' : 'denied', $this->mailableProperty($mails[0]->mailable, 'status'));
        }
    }

    public function test_a_product_review_sends_the_same_push_and_the_decision_email(): void
    {
        $this->enableNotifications();

        foreach ([true => NotificationMessages::productApproved(), false => NotificationMessages::productRejected()] as $approved => $message) {
            $this->assertSamePushAsBefore(
                fn () => SendPushNotification::toDevice('a-vendor-token', $message),
                fn () => ProductRequestReviewed::dispatch($this->store, (bool) $approved),
            );

            Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof VendorProductMail
                && $job->recipient === 'store@example.test');
        }
    }

    public function test_an_advertisement_created_by_admin_sends_the_same_push_and_emails_the_store(): void
    {
        $this->enableNotifications();
        $advertisement = $this->advertisement();

        $this->assertSamePushAsBefore(
            fn () => SendPushNotification::toDevice('a-vendor-token', NotificationMessages::advertisementCreatedByAdmin($advertisement)),
            fn () => AdvertisementCreatedByAdmin::dispatch($advertisement),
        );

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof AdversitementStatusMail
            && $job->recipient === 'store@example.test');
    }

    public function test_every_advertisement_status_sends_the_same_push_as_before(): void
    {
        $this->enableNotifications();
        $advertisement = $this->advertisement();
        $oldPushes = [
            'approved' => NotificationMessages::advertisementNotice($advertisement, translate('Advertisement Approved'), translate('Admin has approved your advertisement')),
            'denied' => NotificationMessages::advertisementNotice($advertisement, translate('Advertisement Denied'), translate('Admin has denied your advertisement')),
            'paused' => NotificationMessages::advertisementNotice($advertisement, translate('Advertisement Paused'), translate('Admin has paused your advertisement')),
            'resumed' => NotificationMessages::advertisementNotice($advertisement, translate('Advertisement Resumed'), translate('Admin has resumed your advertisement')),
        ];

        foreach ($oldPushes as $status => $message) {
            $this->assertSamePushAsBefore(
                fn () => SendPushNotification::toDevice('a-vendor-token', $message),
                fn () => AdvertisementStatusChanged::dispatch($advertisement, $status),
            );

            Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof AdversitementStatusMail
                && $job->recipient === 'store@example.test');
        }
    }

    public function test_an_advertisement_request_emails_the_admin(): void
    {
        $this->enableNotifications();

        foreach ([false, true] as $isUpdate) {
            Queue::fake();

            AdvertisementRequested::dispatch($this->advertisement(), $isUpdate);

            Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof AdminAdversitementMail
                && $job->recipient === app(AdminService::class)->findSuperAdminEmail());
        }
    }

    public function test_a_subscription_renewal_sends_both_pushes_and_both_emails(): void
    {
        $this->enableNotifications();
        $transaction = new SubscriptionTransaction;
        $transaction->forceFill(['id' => 55]);
        Queue::fake();

        SendPushNotification::toDevice('a-vendor-token', NotificationMessages::storeSubscription(translate('Subscription Renewed'), translate('Your subscription successfully renewed')));
        SendPushNotification::toDevice('a-vendor-token', NotificationMessages::subscriptionSuccessful());
        StoreSubscriptionPurchased::dispatch($this->store, 'renew', $transaction);

        // Both event-driven pushes route via RouteNotification, so they arrive after the two
        // direct ones rather than interleaved — paired by `type`, which does not depend on order.
        // Both subscription pushes carry the same `type`, so group on the title instead — that is
        // what tells "Subscription Renewed" from "subscription successful".
        $byTitle = $this->vendorFacingPushes()
            ->map(fn (object $push) => $this->withoutStoreContext($push->payload))
            ->groupBy(fn (array $payload) => data_get($payload, 'message.data.title'));

        $this->assertCount(4, $byTitle->flatten(1));
        $this->assertCount(2, $byTitle, 'expected two distinct pushes, each sent twice');

        foreach ($byTitle as $title => $pair) {
            $this->assertCount(2, $pair, $title.' should have a direct push and its event twin');
            $this->assertSame($pair[0], $pair[1], (string) $title);
        }
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof SubscriptionRenewOrShift);
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof SubscriptionSuccessful);
    }

    /** A store's first plan is no shift: only "Subscription successful", no "Subscription shifted". */
    public function test_a_first_subscription_sends_only_the_success_push_and_email(): void
    {
        $this->enableNotifications();
        $transaction = new SubscriptionTransaction;
        $transaction->forceFill(['id' => 56, 'plan_type' => 'first_purchased']);
        Queue::fake();

        StoreSubscriptionPurchased::dispatch($this->store, 'new_join', $transaction);

        $titles = $this->vendorFacingPushes()->map(fn (object $push) => data_get($push->payload, 'message.data.title'))->unique()->values()->all();
        $this->assertSame([NotificationMessages::subscriptionSuccessful()['title']], $titles);
        Queue::assertNotPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof SubscriptionRenewOrShift);
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof SubscriptionSuccessful);
    }

    /** A move to another plan still says it shifted, then that it succeeded. */
    public function test_a_plan_shift_sends_the_shift_and_the_success_push(): void
    {
        $this->enableNotifications();
        $transaction = new SubscriptionTransaction;
        $transaction->forceFill(['id' => 57, 'plan_type' => 'new_plan']);
        Queue::fake();

        StoreSubscriptionPurchased::dispatch($this->store, 'payment', $transaction);

        $titles = $this->vendorFacingPushes()->map(fn (object $push) => data_get($push->payload, 'message.data.title'))->unique()->values()->all();
        $this->assertSame([translate('Subscription shifted'), NotificationMessages::subscriptionSuccessful()['title']], $titles);
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof SubscriptionRenewOrShift);
    }

    public function test_a_subscription_cancellation_sends_the_same_push_and_emails_the_store(): void
    {
        $this->enableNotifications();

        $this->assertSamePushAsBefore(
            fn () => SendPushNotification::toDevice('a-vendor-token', NotificationMessages::subscriptionCanceled()),
            fn () => StoreSubscriptionCanceled::dispatch($this->store),
        );

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof SubscriptionCancel
            && $job->recipient === 'store@example.test');
    }

    public function test_a_package_update_emails_its_active_subscribers(): void
    {
        $subscription = StoreSubscription::with('store')
            ->where('status', 1)
            ->whereHas('store', fn ($query) => $query->whereHas('vendor')
                ->whereHas('module', fn ($module) => $module->whereNotIn('module_type', ['rental', 'service'])))
            ->first();

        if (! $subscription) {
            $this->markTestSkipped('dataset has no active store subscription');
        }

        $subscription->store->forceFill(['email' => 'subscriber@example.test'])->save();
        $this->enableNotifications();
        StoreNotificationSetting::where('store_id', $subscription->store_id)
            ->where('key', 'store_subscription_plan_update')
            ->update(['mail_status' => 'active']);
        NotificationGate::flush();
        Queue::fake();

        SubscriptionPackageUpdated::dispatch(SubscriptionPackage::findOrFail($subscription->package_id));

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof SubscriptionPlanUpdate
            && $job->recipient === 'subscriber@example.test');
    }

    public function test_a_store_status_change_sends_the_same_push_and_the_status_email(): void
    {
        $this->enableNotifications();

        foreach ([false => NotificationMessages::accountSuspended(), true => NotificationMessages::storeAccountActivated()] as $active => $message) {
            $this->assertSamePushAsBefore(
                fn () => SendPushNotification::toDevice('a-vendor-token', $message),
                fn () => StoreStatusChanged::dispatch($this->store, (bool) $active),
            );

            Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof VendorStatus
                && $job->recipient === 'vendor@example.test');
        }
    }

    public function test_a_store_override_turns_the_status_push_off(): void
    {
        $this->enableNotifications();
        StoreNotificationSetting::updateOrCreate(
            ['store_id' => $this->store->id, 'key' => 'store_account_block'],
            ['mail_status' => 'inactive', 'push_notification_status' => 'inactive', 'sms_status' => 'inactive'],
        );
        NotificationGate::forgetStore($this->store->id);
        Queue::fake();

        StoreStatusChanged::dispatch($this->store, false);

        Queue::assertNothingPushed();
    }

    public function test_a_registered_store_emails_the_vendor_and_the_admin(): void
    {
        $this->enableNotifications();
        Queue::fake();

        StoreRegistered::dispatch($this->store->vendor, $this->store->module);

        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof VendorSelfRegistration
            && $job->recipient === 'vendor@example.test');
        Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof StoreRegistration
            && $job->recipient === app(AdminService::class)->findSuperAdminEmail());
    }

    public function test_an_application_review_emails_the_vendor(): void
    {
        $this->enableNotifications();

        foreach (['approved' => true, 'denied' => false] as $decision => $approved) {
            Queue::fake();

            StoreApplicationReviewed::dispatch($this->store, $approved);

            $mails = $this->mailsOf(VendorSelfRegistration::class);

            Queue::assertPushed(SendMailNotification::class, 1);
            $this->assertCount(1, $mails);
            $this->assertSame('vendor@example.test', $mails[0]->recipient);
            $this->assertSame($decision, $this->mailableProperty($mails[0]->mailable, 'status'));
            // A STORE decision, not the vendor's registration: the two used to share one template
            // and so one body, which could only be written for one of them (QA Vendor-20).
            $this->assertSame('store', $this->mailableProperty($mails[0]->mailable, 'audience'));
        }
    }

    /**
     * A vendor who adds a store is already logged in to the panel when the admin decides it, and
     * the panel's only live channel is the store's Firebase topic. The decision used to be mail only,
     * so nothing arrived in the panel. Every module: shops, rental and service providers alike. The
     * push is not behind a setting: these settings have no push switch (`disable`).
     */
    public function test_an_application_review_pushes_the_stores_panel_topic_in_every_module(): void
    {
        $types = \App\Models\Module::query()->pluck('module_type')->unique()
            ->reject(fn ($type) => in_array($type, ['rental', 'service'], true) && ! addon_published_status(ucfirst($type)))
            ->values();
        $this->assertNotEmpty($types);

        foreach ($types as $type) {
            $store = Store::withoutGlobalScopes()->whereHas('vendor')->whereHas('module', fn ($q) => $q->where('module_type', $type))->first();

            if (! $store) {
                continue;
            }

            $store->vendor->forceFill(['firebase_token' => 'a-vendor-token']);

            foreach (['store_approved' => true, 'store_denied' => false] as $kind => $approved) {
                Queue::fake();

                StoreApplicationReviewed::dispatch($store, $approved);

                $panel = $this->firebasePushes()->first(fn (object $push) => data_get($push->payload, 'message.topic') === "store_panel_{$store->id}_message");

                $this->assertNotNull($panel, "{$type}: {$kind} reaches the panel");
                $this->assertSame($kind, data_get($panel->payload, 'message.data.type'), $type);
                $this->assertSame((string) $store->id, data_get($panel->payload, 'message.data.store_id'), $type);

                // The vendor app too, tagged with the store, and saved in its notification list.
                $app = $this->devicePushesTo('a-vendor-token');
                $this->assertCount(1, $app, "{$type}: {$kind} reaches the vendor app");
                $this->assertSame((string) $store->id, (string) data_get($app[0]->payload, 'message.data.store_id'), $type);
                $this->assertTrue(UserNotification::where('vendor_id', $store->vendor_id)->where('store_id', $store->id)
                    ->where('data', 'like', '%"type":"'.$kind.'"%')->exists(), "{$type}: {$kind} feed row");
            }
        }
    }

    /**
     * QA Vendor-20. The store decision renders its own template, naming the store.
     *
     * `store_approve` / `store_deny` were added for this; before them a vendor with five stores
     * was told "your registration is approved" when the fifth was let through, addressed to
     * "Dear User" -- the store name was passed as a placeholder the body never used.
     */
    public function test_the_store_decision_renders_the_store_template(): void
    {
        foreach (['approved' => 'store_approve', 'denied' => 'store_deny'] as $status => $emailType) {
            $template = \App\Models\EmailTemplate::where('type', 'store')->where('email_type', $emailType)->first();

            if (! $template) {
                $this->markTestSkipped("the {$emailType} template is not seeded");
            }

            $rendered = (new VendorSelfRegistration($status, 'Hungry Puppets', 'store'))->build();

            $this->assertSame($template->title, $rendered->subject,
                'the subject comes from the store template, not the generic registration one');

            $body = $rendered->viewData['body'] ?? '';
            $this->assertStringContainsString('Hungry Puppets', $body,
                'the store name must reach the body -- {storeName} was previously unused');
            $this->assertStringNotContainsString('{storeName}', $body, 'the placeholder must be substituted');
            $this->assertStringNotContainsString('6amtech.com', $body, 'no demo host may survive in a sent body');
        }
    }

    /** The vendor's own registration keeps the template it has always used. */
    public function test_the_vendor_registration_decision_still_uses_the_registration_template(): void
    {
        $template = \App\Models\EmailTemplate::where('type', 'store')->where('email_type', 'approve')->first();

        if (! $template) {
            $this->markTestSkipped('the approve template is not seeded');
        }

        $rendered = (new VendorSelfRegistration('approved', 'Richard Anthony'))->build();

        $this->assertSame($template->title, $rendered->subject);
        $this->assertStringNotContainsString('6amtech.com', $rendered->viewData['body'] ?? '',
            'the hardcoded demo link had to come out of this one too');
    }

    public function test_a_withdraw_review_sends_the_same_push_and_the_withdraw_email(): void
    {
        $this->enableNotifications();
        $withdrawRequest = new WithdrawRequest;
        $withdrawRequest->forceFill(['vendor_id' => $this->store->vendor_id, 'amount' => 10]);
        $withdrawRequest->setRelation('vendor', $this->store->vendor);

        foreach ([true => 'approved', false => 'denied'] as $approved => $result) {
            $this->assertSamePushAsBefore(
                fn () => SendPushNotification::toDevice('a-vendor-token', NotificationMessages::withdrawRequestProcessed($result)),
                fn () => StoreWithdrawRequestReviewed::dispatch($withdrawRequest, (bool) $approved),
            );

            Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof WithdrawRequestMail
                && $job->recipient === 'vendor@example.test');
        }
    }

    public function test_closed_gates_send_nothing(): void
    {
        $this->enableNotifications(status: 'inactive');
        Queue::fake();

        StoreStatusChanged::dispatch($this->store, false);
        StoreRegistered::dispatch($this->store->vendor, $this->store->module);
        CampaignJoinRequested::dispatch($this->campaign(), $this->store);
        CampaignJoinRequestReviewed::dispatch($this->campaign(), $this->store, true);
        ProductRequestReviewed::dispatch($this->store, false);
        AdvertisementCreatedByAdmin::dispatch($this->advertisement());
        AdvertisementStatusChanged::dispatch($this->advertisement(), 'paused');
        AdvertisementRequested::dispatch($this->advertisement(), false);
        StoreSubscriptionCanceled::dispatch($this->store);

        Queue::assertNothingPushed();

        // A closed mail gate stops the review mail; the panel push has no switch of its own.
        StoreApplicationReviewed::dispatch($this->store, true);

        Queue::assertNotPushed(SendMailNotification::class);
        $this->assertSame(["store_panel_{$this->store->id}_message"], $this->pushedTopics());
    }

    public function test_the_admin_store_status_toggle_dispatches_its_event(): void
    {
        Event::fake([StoreStatusChanged::class]);

        $this->actingAsSuperAdmin()
            ->get(route('admin.store.status', ['store' => $this->store->id, 'status' => 0]))
            ->assertRedirect();

        Event::assertDispatched(StoreStatusChanged::class, fn (StoreStatusChanged $event) => $event->store->id === $this->store->id
            && $event->active === false);
    }

    public function test_the_admin_campaign_confirmation_dispatches_its_event(): void
    {
        $campaign = Campaign::query()->first();

        if (! $campaign) {
            $this->markTestSkipped('dataset has no campaign');
        }

        $campaign->stores()->syncWithoutDetaching([$this->store->id => ['campaign_status' => 'pending']]);
        Event::fake([CampaignJoinRequestReviewed::class]);

        $this->actingAsSuperAdmin()
            ->get(route('admin.campaign.store_confirmation', [$campaign->id, $this->store->id, 'confirmed']))
            ->assertRedirect();

        Event::assertDispatched(CampaignJoinRequestReviewed::class, fn (CampaignJoinRequestReviewed $event) => $event->store->id === $this->store->id
            && $event->approved === true);
    }

    public function test_the_admin_advertisement_pause_dispatches_its_event(): void
    {
        $advertisement = Advertisement::query()->first();

        if (! $advertisement) {
            $this->markTestSkipped('dataset has no advertisement');
        }

        Event::fake([AdvertisementStatusChanged::class]);

        $this->actingAsSuperAdmin()
            ->get(route('admin.advertisement.status', ['id' => $advertisement->id, 'status' => 'paused', 'pause_note' => 'maintenance window']))
            ->assertRedirect();

        Event::assertDispatched(AdvertisementStatusChanged::class, fn (AdvertisementStatusChanged $event) => $event->advertisement->id === $advertisement->id
            && $event->status === 'paused');
    }

    public function test_a_provider_status_change_sends_the_same_push_and_the_module_status_email(): void
    {
        foreach (['rental' => RentalProviderStatus::class, 'service' => ServiceProviderStatus::class] as $moduleType => $mailable) {
            $provider = $this->providerStore($moduleType);

            foreach ([false => NotificationMessages::accountSuspended(), true => NotificationMessages::storeAccountActivated()] as $active => $message) {
                $this->assertSamePushAsBefore(
                    fn () => SendPushNotification::toDevice('a-provider-token', $message),
                    fn () => StoreStatusChanged::dispatch($provider, (bool) $active),
                );

                Queue::assertPushed(SendMailNotification::class, 1);
                Queue::assertPushed(SendMailNotification::class, fn (SendMailNotification $job) => $job->mailable instanceof $mailable
                    && $job->recipient === $moduleType.'-provider@example.test');
            }
        }
    }

    public function test_a_rental_provider_override_turns_the_unsuspend_email_off(): void
    {
        $provider = $this->providerStore('rental');
        StoreNotificationSetting::where('store_id', $provider->id)
            ->where('key', 'provider_account_unblock')
            ->update(['mail_status' => 'inactive']);
        NotificationGate::forgetStore($provider->id);
        Queue::fake();

        StoreStatusChanged::dispatch($provider, true);

        // The push still goes out (routed since the NotificationRouter refactor); only the mail is off.
        $this->assertCount(1, $this->vendorFacingPushes());
        Queue::assertNotPushed(SendMailNotification::class);
    }

    public function test_a_provider_application_review_sends_the_module_email(): void
    {
        foreach (['rental' => RentalProviderSelfRegistration::class, 'service' => ServiceProviderSelfRegistration::class] as $moduleType => $mailable) {
            $provider = $this->providerStore($moduleType);

            foreach (['approved' => true, 'denied' => false] as $decision => $approved) {
                Queue::fake();

                StoreApplicationReviewed::dispatch($provider, $approved);

                $mails = $this->mailsOf($mailable);

                Queue::assertPushed(SendMailNotification::class, 1);
                $this->assertCount(1, $mails);
                $this->assertSame($moduleType.'-provider@example.test', $mails[0]->recipient);
                $this->assertSame($decision, $this->mailableProperty($mails[0]->mailable, 'status'));
            }
        }
    }

    public function test_the_provider_status_toggles_dispatch_the_store_event(): void
    {
        $provider = $this->providerStore('rental');
        Event::fake([StoreStatusChanged::class]);

        $this->actingAsSuperAdmin(moduleId: $provider->module_id)
            ->get(route('admin.rental.provider.status', $provider->id))
            ->assertRedirect();

        Event::assertDispatched(StoreStatusChanged::class, fn (StoreStatusChanged $event) => $event->store->id === $provider->id
            && $event->active === ! $provider->status);

        $provider = $this->providerStore('service');

        $this->actingAsSuperAdmin(moduleId: $provider->module_id)
            ->get(route('admin.service.provider.status', [$provider->id, 0]))
            ->assertRedirect();

        Event::assertDispatched(StoreStatusChanged::class, fn (StoreStatusChanged $event) => $event->store->id === $provider->id
            && $event->active === false);
    }

    public function test_blocking_a_store_or_provider_signs_out_its_vendor_and_employees(): void
    {
        $otherStore = Store::withoutGlobalScopes()->whereKeyNot($this->store->id)->whereHas('vendor')->first();

        if (! $otherStore) {
            $this->markTestSkipped('dataset has only one store with a vendor');
        }

        Event::fake([StoreStatusChanged::class]);
        $this->store->vendor->forceFill(['auth_token' => 'a-live-vendor-token'])->save();
        $employee = $this->employee($this->store, 'a-live-employee-token');
        $otherEmployee = $this->employee($otherStore, 'another-store-employee-token');

        $this->actingAsSuperAdmin()
            ->get(route('admin.store.status', ['store' => $this->store->id, 'status' => 0]))
            ->assertRedirect();

        $this->assertNull($this->store->vendor->fresh()->auth_token);
        $this->assertNull($employee->fresh()->auth_token);
        $this->assertSame('another-store-employee-token', $otherEmployee->fresh()->auth_token);

        $provider = $this->providerStore('rental');
        $provider->forceFill(['status' => 1])->save();
        $provider->vendor->forceFill(['auth_token' => 'a-live-rental-token'])->save();
        // `revokeApiTokens()` keeps the token while the vendor still has another store switched on
        // (decision #25) — that guard is pinned by its own test below, so switch the others off to
        // leave the sign-out itself as the thing under test here.
        $this->switchOffOtherStoresOf($provider);

        $this->actingAsSuperAdmin(moduleId: $provider->module_id)
            ->get(route('admin.rental.provider.status', $provider->id))
            ->assertRedirect();

        $this->assertNull($provider->vendor->fresh()->auth_token);

        $provider = $this->providerStore('service');
        $provider->vendor->forceFill(['auth_token' => 'a-live-service-token'])->save();
        $this->switchOffOtherStoresOf($provider);

        $this->actingAsSuperAdmin(moduleId: $provider->module_id)
            ->get(route('admin.service.provider.status', [$provider->id, 0]))
            ->assertRedirect();

        $this->assertNull($provider->vendor->fresh()->auth_token);
    }

    /**
     * The other half of the sign-out rule: a vendor who still runs a store stays signed in.
     *
     * An employee belongs to the vendor rather than to one store (decision #25), so blocking one
     * store of several must not log the vendor out of the ones still trading.
     */
    public function test_blocking_one_store_leaves_a_vendor_with_another_live_store_signed_in(): void
    {
        $vendorId = Store::withoutGlobalScopes()
            ->whereNotNull('vendor_id')
            ->groupBy('vendor_id')
            ->havingRaw('COUNT(*) >= 2')
            ->value('vendor_id');

        if (! $vendorId) {
            $this->markTestSkipped('no vendor in the dataset owns two stores');
        }

        $stores = Store::withoutGlobalScopes()->where('vendor_id', $vendorId)->with('vendor')->limit(2)->get();
        $store = $stores[0];
        $sibling = $stores[1];

        $sibling->forceFill(['status' => 1])->save();
        $store->vendor->forceFill(['auth_token' => 'a-live-multi-store-token'])->save();
        $employee = $this->employee($store, 'a-live-multi-store-employee-token');

        $this->actingAsSuperAdmin()
            ->get(route('admin.store.status', ['store' => $store->id, 'status' => 0]))
            ->assertRedirect();

        $this->assertSame('a-live-multi-store-token', $store->vendor->fresh()->auth_token);
        $this->assertSame('a-live-multi-store-employee-token', $employee->fresh()->auth_token);
    }

    /**
     * The employee fan-out still happens.
     *
     * The push-count assertions in this file drop the fan-out through `vendorFacingPushes()`, so
     * without this a `toVendor()` that stopped fanning out altogether would go unnoticed here.
     *
     * **What this does not pin:** the *width* of the audience. Commit d55e4858f5 widened
     * `VendorAudience::employeeTargets()` from "employees assigned to this store" to every employee
     * of the vendor (decision #25), and that change is not detectable through this harness — a
     * fan-out leg is reconstructed without its token, several legs collapse into one queued job,
     * and every employee in the dataset is assigned to their own store anyway, so both rules select
     * the same rows. Narrowing the rule back was mutation-tested and this file did not notice.
     * Covering the width needs a unit test on `employeeTargets()` with its own fixtures.
     */
    public function test_a_store_notification_still_fans_out_to_the_vendor_employees(): void
    {
        $this->enableNotifications();
        $this->employee($this->store, 'a-fan-out-employee-token');
        Queue::fake();

        StoreVerifiedBadgeChanged::dispatch($this->store, true);

        $this->assertNotEmpty(
            $this->employeeFanOutPushes()->all(),
            'the vendor employees received nothing — toVendor() stopped fanning out'
        );
    }

    /** Everything else this vendor owns, switched off, so a sign-out is not held back by the guard. */
    private function switchOffOtherStoresOf(Store $store): void
    {
        Store::withoutGlobalScopes()
            ->where('vendor_id', $store->vendor_id)
            ->whereKeyNot($store->id)
            ->each(fn (Store $other) => $other->forceFill(['status' => 0])->save());
    }

    public function test_a_provider_notification_toggle_changes_only_its_own_module_row(): void
    {
        $provider = $this->providerStore('rental');
        // A store's own topic: the vendor's (account, wallet) are flipped at the Business level only.
        $key = 'provider_trip_notification';
        StoreNotificationSetting::where('store_id', $provider->id)->where('key', $key)->delete();
        $sharedRow = StoreNotificationSetting::create(['store_id' => $provider->id, 'key' => $key, 'module_type' => 'all', 'title' => 'Shared', 'mail_status' => 'active', 'push_notification_status' => 'active', 'sms_status' => 'inactive']);
        $rentalRow = StoreNotificationSetting::create(['store_id' => $provider->id, 'key' => $key, 'module_type' => 'rental', 'title' => 'Rental', 'mail_status' => 'active', 'push_notification_status' => 'active', 'sms_status' => 'inactive']);

        $this->actingAs($provider->vendor, 'vendor')
            ->withSession(['login_remember_token' => $provider->vendor->login_remember_token])
            ->get(route('vendor.business-settings.notification_status_change', [$key, 'push_notification']))
            ->assertRedirect();

        $this->assertSame('inactive', $rentalRow->fresh()->push_notification_status);
        $this->assertSame('active', $sharedRow->fresh()->push_notification_status);
    }

    /** The vendor's app and the store's panel each get it, naming the store, and the feed keeps it. */
    public function test_a_verified_badge_change_pushes_the_vendor_app_and_the_store_panel(): void
    {
        $name = (string) $this->store->name;

        foreach ([true => NotificationMessages::verifiedSeller($name), false => NotificationMessages::verifiedSellerRemoved($name)] as $verified => $message) {
            Queue::fake();

            StoreVerifiedBadgeChanged::dispatch($this->store, (bool) $verified);

            $device = $this->devicePushesTo('a-vendor-token');
            $this->assertCount(1, $device);
            $this->assertSame($message['title'], data_get($device[0]->payload, 'message.data.title'));
            $this->assertStringContainsString($name, (string) data_get($device[0]->payload, 'message.data.body'));
            $this->assertSame((string) $this->store->id, (string) data_get($device[0]->payload, 'message.data.store_id'));

            $this->assertSame(["store_panel_{$this->store->id}_message"], $this->pushedTopics());
        }
    }

    /**
     * Verify, unverify, verify: the second "verified" says exactly what the first did, and the
     * notification id is a hash of what it says -- so it came out with the first one's id and the
     * app, which shows each id once, dropped it.
     */
    public function test_verifying_a_store_again_is_a_new_notification(): void
    {
        $ids = [];

        foreach ([true, false, true] as $verified) {
            Queue::fake();
            StoreVerifiedBadgeChanged::dispatch($this->store, $verified);
            $routed = Queue::pushed(\App\Jobs\Notification\RouteNotification::class)
                ->filter(fn ($job) => $job->token === 'a-vendor-token')->values();
            $this->assertCount(1, $routed, 'each change reaches the app');
            $ids[] = $routed[0]->notificationId;
        }

        $this->assertNotSame($ids[0], $ids[2], 'the second "verified" has its own id');
        $this->assertCount(3, array_unique($ids));
        $this->assertSame(3, UserNotification::where('vendor_id', $this->store->vendor_id)->where('store_id', $this->store->id)
            ->where('data', 'like', '%verified_badge%')->count(), 'three rows in the notification list');
    }

    /** A vendor the app cannot reach (no token, not online) still finds it in the list and the panel. */
    public function test_an_unreachable_vendor_still_gets_the_feed_row_and_the_panel_push(): void
    {
        $this->store->vendor->forceFill(['firebase_token' => null])->save();
        $this->store->refresh();
        Queue::fake();

        StoreVerifiedBadgeChanged::dispatch($this->store, true);

        $this->assertSame(["store_panel_{$this->store->id}_message"], $this->pushedTopics());
        $this->assertSame(1, UserNotification::where('vendor_id', $this->store->vendor_id)->where('store_id', $this->store->id)
            ->where('data', 'like', '%verified_badge%')->count());
    }

    public function test_a_promotion_invitation_pushes_the_store_with_the_seeded_copy(): void
    {
        NotificationSetting::where('key', 'bogo_offer_enrollment')->update(['push_notification_status' => 'active']);
        NotificationGate::flush();
        StoreNotificationSetting::updateOrCreate(
            ['store_id' => $this->store->id, 'key' => 'bogo_offer_enrollment'],
            ['mail_status' => 'active', 'push_notification_status' => 'active', 'sms_status' => 'inactive'],
        );
        $offer = (new BogoOffer)->forceFill(['id' => 71, 'title' => 'Buy 2 Get 1']);
        Queue::fake();

        PromotionInvitationSent::dispatch(BogoOffer::PROMOTION, $offer, $this->store);

        $pushes = $this->vendorFacingPushes();

        $this->assertCount(1, $pushes);
        $this->assertSame('bogo_offer', data_get($pushes[0]->payload, 'message.data.type'));
        $this->assertSame('71', (string) data_get($pushes[0]->payload, 'message.data.data_id'));
    }

    public function test_a_zone_deactivation_pushes_only_tokened_vendors_with_an_active_store_in_that_zone(): void
    {
        $zone = Zone::where('status', 1)->first();
        $otherZone = $zone ? Zone::whereKeyNot($zone->id)->first() : null;

        if (! $otherZone) {
            $this->markTestSkipped('dataset needs two zones, one of them active');
        }

        Vendor::whereHas('stores', fn ($query) => $query->where('zone_id', $zone->id))->update(['firebase_token' => null]);
        $this->activeStoreFor($this->zoneVendor('a-zone-vendor-token'), $zone);
        $this->activeStoreFor($this->zoneVendor(null), $zone);
        $this->activeStoreFor($this->zoneVendor('@'), $zone);
        $this->activeStoreFor($this->zoneVendor('an-other-zone-vendor-token'), $otherZone);
        Queue::fake();

        ZoneDeactivated::dispatch($zone);

        $pushedTokens = $this->vendorFacingPushes()
            ->map(fn (object $push) => data_get($push->payload, 'message.token'))
            ->values()
            ->all();

        $this->assertSame(['a-zone-vendor-token'], $pushedTokens);
    }

    private function zoneVendor(?string $token): Vendor
    {
        $vendor = new Vendor;
        $vendor->forceFill([
            'f_name' => 'Zone',
            'phone' => '+880'.random_int(1000000000, 1999999999),
            'email' => 'zone-notify-'.uniqid().'@example.test',
            'password' => bcrypt('12345678'),
            'firebase_token' => $token,
        ])->save();

        return $vendor;
    }

    private function activeStoreFor(Vendor $vendor, Zone $zone): void
    {
        $store = new Store;
        $store->forceFill([
            'name' => 'Zone Notify Store',
            'phone' => '+880'.random_int(1000000000, 1999999999),
            'vendor_id' => $vendor->id,
            'module_id' => $this->store->module_id,
            'zone_id' => $zone->id,
            'status' => 1,
        ])->save();
    }

    private function employee(Store $store, string $token): VendorEmployee
    {
        $employee = new VendorEmployee;
        $employee->forceFill([
            'f_name' => 'Token',
            'l_name' => 'Test',
            'email' => 'employee-'.uniqid().'@example.test',
            'password' => bcrypt('12345678'),
            'employee_role_id' => EmployeeRole::query()->value('id') ?? 1,
            'vendor_id' => $store->vendor_id,
            'store_id' => $store->id,
            'auth_token' => $token,
        ])->save();

        return $employee;
    }

    private function providerStore(string $moduleType): Store
    {
        $provider = addon_published_status(ucfirst($moduleType))
            ? Store::withoutGlobalScopes()
                ->whereHas('vendor')
                ->whereHas('module', fn ($query) => $query->where('module_type', $moduleType))
                ->first()
            : null;

        if (! $provider) {
            $this->markTestSkipped('dataset has no '.$moduleType.' provider');
        }

        $provider->vendor->forceFill(['firebase_token' => 'a-provider-token', 'email' => $moduleType.'-provider@example.test'])->save();

        foreach (self::PROVIDER_SETTINGS[$moduleType] as $key) {
            NotificationSetting::where('type', 'provider')->where('key', $key)->delete();
            NotificationSetting::create([
                'type' => 'provider',
                'key' => $key,
                'module_type' => $moduleType,
                'title' => 'Provider notification test',
                'mail_status' => 'active',
                'push_notification_status' => 'active',
                'sms_status' => 'inactive',
            ]);
            StoreNotificationSetting::updateOrCreate(
                ['store_id' => $provider->id, 'key' => $key],
                ['mail_status' => 'active', 'push_notification_status' => 'active', 'sms_status' => 'inactive'],
            );
        }

        foreach (self::PROVIDER_MAIL_TEMPLATES[$moduleType] as $template) {
            BusinessSetting::updateOrCreate(['key' => $template], ['value' => '1']);
        }

        config()->set('mail.status', 1);

        return $provider->refresh();
    }

    private function campaign(): Campaign
    {
        $campaign = new Campaign;
        $campaign->forceFill(['id' => 31]);

        return $campaign;
    }

    private function advertisement(): Advertisement
    {
        $advertisement = new Advertisement;
        $advertisement->forceFill(['id' => 41, 'store_id' => $this->store->id]);
        $advertisement->setRelation('store', $this->store);

        return $advertisement;
    }

    private function enableNotifications(string $status = 'active'): void
    {
        foreach (self::SETTINGS as [$type, $key]) {
            NotificationSetting::where('type', $type)->where('key', $key)->delete();
            NotificationSetting::create([
                'type' => $type,
                'key' => $key,
                'module_type' => 'all',
                'title' => 'Store notification test',
                'mail_status' => $status,
                'push_notification_status' => $status,
                'sms_status' => 'inactive',
            ]);
        }

        StoreNotificationSetting::where('store_id', $this->store->id)
            ->whereIn('key', array_column(self::SETTINGS, 1))
            ->update(['mail_status' => 'active', 'push_notification_status' => 'active']);
        NotificationGate::flush();

        config()->set('mail.status', 1);

        foreach (self::MAIL_TEMPLATES as $template) {
            BusinessSetting::updateOrCreate(['key' => $template], ['value' => '1']);
        }
    }
}
