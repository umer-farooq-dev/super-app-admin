<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\System\BusinessSettingService;
use App\Support\Cache\ApiCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The FCM message settings forms (core, rental, service).
 *
 * They had no test. Four methods each repeated the same unit -- find-or-make the
 * notification_messages row for a (module_type, key), write the English text and the on/off
 * flag, then a translation row per filled-in locale -- which is now
 * NotificationMessageService::savePanelMessage(). The pro-member subscription block, which the
 * core and service forms held verbatim twice, is saveSubscriptionReminders().
 */
class AdminFcmMessageSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Admin::where('role_id', 1)->first();

        if (! $admin) {
            $this->markTestSkipped('dataset has no admin');
        }

        $this->admin = $admin;
    }

    protected function tearDown(): void
    {
        // This test flips pro_member_status and busts a process-wide cache. The row itself rolls
        // back with the transaction, but the cache would not, so the next test in the run could
        // read a value the database no longer holds.
        ApiCache::forget('business_settings', 'all_data');
        BusinessSettingService::forgetCache();

        parent::tearDown();
    }

    public function test_a_core_message_is_saved_with_its_status_and_translations(): void
    {
        $this->submit('admin.business-settings.update-fcm-messages', [
            'module_type' => 'food',
        ] + $this->coreMessages(['pending_message' => ['EN pending', 'ES pending']]) + [
            'pending_status' => 1,
        ]);

        $row = $this->message('food', 'order_pending_message');

        $this->assertSame('EN pending', $row->message);
        $this->assertSame(1, (int) $row->status);
        $this->assertSame('ES pending', $this->translation($row->id, 'order_pending_message', 'es'));
    }

    public function test_a_blank_locale_gets_no_translation_row(): void
    {
        $existing = $this->message('food', 'order_confirmation_msg');
        if ($existing) {
            DB::table('translations')
                ->where('translationable_type', 'App\Models\NotificationMessage')
                ->where('translationable_id', $existing->id)->where('locale', 'es')->delete();
        }

        $this->submit('admin.business-settings.update-fcm-messages', [
            'module_type' => 'food',
        ] + $this->coreMessages(['confirm_message' => ['EN only', '']]));

        $row = $this->message('food', 'order_confirmation_msg');

        $this->assertSame('EN only', $row->message);
        $this->assertNull($this->translation($row->id, 'order_confirmation_msg', 'es'));
    }

    /**
     * The parcel module has no processing/handover/refund stages, so those rows must not be
     * written for it even though the form posts them.
     */
    public function test_parcel_skips_the_stages_it_does_not_have(): void
    {
        DB::table('notification_messages')->where('module_type', 'parcel')
            ->whereIn('key', ['order_processing_message', 'order_pending_message'])->delete();

        $this->submit('admin.business-settings.update-fcm-messages', [
            'module_type' => 'parcel',
        ] + $this->coreMessages([
            'pending_message' => ['P pending', ''],
            'processing_message' => ['P processing', ''],
        ]));

        $this->assertNotNull($this->message('parcel', 'order_pending_message'));
        $this->assertNull($this->message('parcel', 'order_processing_message'),
            'parcel was given a processing message it has no stage for');
    }

    public function test_the_rental_form_saves_its_own_module_rows(): void
    {
        $this->submit('admin.business-settings.update-fcm-messages-rental', [
            'trip_pending_message' => ['EN trip', 'ES trip'],
            'trip_pending_message_status' => 1,
            'trip_confirm_message' => ['EN confirm', ''],
            'trip_ongoing_message' => ['EN ongoing', ''],
            'trip_complete_message' => ['EN complete', ''],
            'trip_cancel_message' => ['EN cancel', ''],
        ]);

        $row = $this->message('rental', 'trip_pending_message');

        $this->assertSame('EN trip', $row->message);
        $this->assertSame(1, (int) $row->status);
        $this->assertSame('ES trip', $this->translation($row->id, 'trip_pending_message', 'es'));
    }

    /**
     * module_type is part of the identity: a rental trip message and a food order message can
     * hold the same key without being the same row.
     */
    public function test_two_modules_keep_their_own_row_for_a_shared_key(): void
    {
        $this->submit('admin.business-settings.update-fcm-messages', [
            'module_type' => 'food',
        ] + $this->coreMessages(['pending_message' => ['FOOD side', '']]));
        $this->submit('admin.business-settings.update-fcm-messages', [
            'module_type' => 'grocery',
        ] + $this->coreMessages(['pending_message' => ['GROCERY side', '']]));

        $this->assertSame('FOOD side', $this->message('food', 'order_pending_message')->message);
        $this->assertSame('GROCERY side', $this->message('grocery', 'order_pending_message')->message);
    }

    public function test_the_subscription_reminders_are_saved_only_while_pro_membership_is_on(): void
    {
        $payload = $this->serviceMessages() + [
            'subscription_reminder_before_time' => '9',
            'subscription_reminder_before' => 'week',
            'subscription_expire_reminder' => ['EN expiring', 'ES expiring'],
            'subscription_expire_reminder_status' => 1,
        ];

        $this->setProMember('1');
        $this->submit('admin.business-settings.update-fcm-messages-service', $payload);

        $this->assertSame('9', DB::table('data_settings')
            ->where('type', 'notification_settings')->where('key', 'subscription_reminder_before_time')->value('value'));
        $this->assertSame('EN expiring', $this->message(null, 'subscription_expire_reminder')->message);

        // Off: the same post must leave both alone.
        DB::table('data_settings')->where('type', 'notification_settings')
            ->where('key', 'subscription_reminder_before_time')->update(['value' => 'untouched']);
        $this->setProMember('0');
        $this->submit('admin.business-settings.update-fcm-messages-service', ['subscription_reminder_before_time' => '3'] + $payload);

        $this->assertSame('untouched', DB::table('data_settings')
            ->where('type', 'notification_settings')->where('key', 'subscription_reminder_before_time')->value('value'),
            'the pro-member gate no longer guards the subscription reminder settings');
    }

    /** @param array<string, mixed> $overrides */
    private function coreMessages(array $overrides = []): array
    {
        $keys = [
            'pending_message', 'confirm_message', 'processing_message', 'order_handover_message',
            'order_refunded_message', 'refund_request_canceled', 'out_for_delivery_message',
            'delivered_message', 'delivery_boy_assign_message', 'delivery_boy_delivered_message',
            'order_cancled_message', 'offline_order_accept_message', 'offline_order_deny_message',
        ];

        $fields = [];
        foreach ($keys as $key) {
            $fields[$key] = ['filler', ''];
        }

        return $overrides + $fields;
    }

    /** @return array<string, mixed> */
    private function serviceMessages(): array
    {
        $fields = [];
        foreach (['booking_place_message', 'booking_accepted_message', 'booking_ongoing_message',
            'booking_complete_message', 'booking_cancel_message'] as $key) {
            $fields[$key] = ['filler', ''];
        }

        return $fields;
    }

    private function setProMember(string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'pro_member_status'], ['value' => $value]);

        // Both layers: forgetCache() drops the in-process statics, but the settings also sit in
        // ApiCache, which would repopulate them with the old value on the next read.
        ApiCache::forget('business_settings', 'all_data');
        BusinessSettingService::forgetCache();
    }

    private function message(?string $moduleType, string $key): ?object
    {
        return DB::table('notification_messages')
            ->where('key', $key)
            ->when($moduleType === null, fn ($q) => $q->whereNull('module_type'))
            ->when($moduleType !== null, fn ($q) => $q->where('module_type', $moduleType))
            ->first();
    }

    private function translation(int $id, string $key, string $locale): ?string
    {
        return DB::table('translations')
            ->where('translationable_type', 'App\Models\NotificationMessage')
            ->where('translationable_id', $id)
            ->where('key', $key)
            ->where('locale', $locale)
            ->value('value');
    }

    /** @param array<string, mixed> $payload */
    private function submit(string $route, array $payload): void
    {
        $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token])
            ->post(route($route), ['lang' => ['en', 'es']] + $payload)
            ->assertRedirect();
    }
}
