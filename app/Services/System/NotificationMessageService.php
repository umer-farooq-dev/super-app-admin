<?php

namespace App\Services\System;

use App\Models\NotificationMessage;
use App\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\BaseService;

class NotificationMessageService extends BaseService
{
    private const ORDER_STATUS_KEYS = [
        'pending' => 'order_pending_message',
        'confirmed' => 'order_confirmation_msg',
        'processing' => 'order_processing_message',
        'picked_up' => 'out_for_delivery_message',
        'handover' => 'order_handover_message',
        'delivered' => 'order_delivered_message',
        'delivery_boy_delivered' => 'delivery_boy_delivered_message',
        'accepted' => 'delivery_boy_assign_message',
        'canceled' => 'order_cancled_message',
        'refunded' => 'order_refunded_message',
        'refund_request_canceled' => 'refund_request_canceled',
        'offline_verified' => 'offline_order_accept_message',
        'offline_denied' => 'offline_order_deny_message',
    ];

    /**
     * One row of an FCM message settings form: the English text and the on/off flag on the
     * notification_messages row, and a translation row for every locale that was filled in.
     *
     * $moduleType null means a platform-wide message (the monthly-order and subscription
     * reminders), which is matched on `key` alone; otherwise it is matched on module_type + key.
     *
     * This deliberately does **not** go through TranslationService::addOrUpdate(): that one
     * skips the 'default' locale and falls back to the row's own value when the default-language
     * field is empty. These forms do neither -- they write every non-empty locale, including
     * 'default', and write nothing at all for an empty one.
     */
    public function savePanelMessage(
        Request $request,
        ?string $moduleType,
        string $key,
        string $requestKey,
        string $statusKey,
        array $languages,
        mixed $enIndex
    ): void {
        $notification = NotificationMessage::query()
            ->where('key', $key)
            ->when($moduleType !== null, fn ($query) => $query->where('module_type', $moduleType))
            ->first() ?? new NotificationMessage;

        $notification->key = $key;
        $notification->module_type = $moduleType;

        $messages = $request->input($requestKey, []);
        $notification->message = $messages[$enIndex] ?? '';
        $notification->status = $request->input($statusKey) == 1 ? 1 : 0;
        $notification->save();

        foreach ($languages as $index => $locale) {
            if (! empty($messages[$index])) {
                Translation::updateOrInsert(
                    [
                        'translationable_type' => 'App\Models\NotificationMessage',
                        'translationable_id' => $notification->id,
                        'locale' => $locale,
                        'key' => $notification->key,
                    ],
                    ['value' => $messages[$index]]
                );
            }
        }
    }

    /**
     * The pro-member subscription reminder block, shared verbatim by the core and the service
     * module's FCM forms. Does nothing unless pro membership is on, and writes only the fields
     * the form actually posted -- a form without them must not blank them.
     */
    public function saveSubscriptionReminders(Request $request, array $languages, mixed $enIndex): void
    {
        if (app(BusinessSettingService::class)->value('pro_member_status') != 1) {
            return;
        }

        foreach (['subscription_reminder_before_time', 'subscription_reminder_before'] as $key) {
            if ($request->has($key)) {
                app(DataSettingService::class)->saveRowWithoutEvents('notification_settings', $key, $request->{$key});
            }
        }

        $subscriptionKeys = [
            'subscription_expire_reminder' => 'subscription_expire_reminder_status',
            'subscription_activated' => 'subscription_activated_status',
            'subscription_expired' => 'subscription_expired_status',
            'subscription_canceled' => 'subscription_canceled_status',
        ];

        foreach ($subscriptionKeys as $msgKey => $statusKey) {
            if (! $request->has($msgKey)) {
                continue;
            }

            $this->savePanelMessage($request, null, $msgKey, $msgKey, $statusKey, $languages, $enIndex);
        }
    }

    /**
     * The ride-share notification form's write, all of it, in one transaction.
     *
     * Deliberately **not** savePanelMessage() in a loop, though the two look alike. This one
     * uses updateOrCreate rather than find-or-new, and it replaces a locale's translation by
     * deleting then upserting with timestamps rather than updateOrInsert -- so a locale that was
     * filled in before and left blank now loses its row, where savePanelMessage() would leave
     * the old text in place. The two forms behave differently and are kept apart.
     *
     * One transaction around the whole form: the screen writes 20-odd messages and their
     * translations, and a half-written set would leave the app pushing a mix of old and new copy.
     * Throws on failure -- the caller logs and tells the admin.
     *
     * @param  array<string, list<array{key: string, value: string}>>  $userTypes
     * @param  list<string>  $activeLanguages
     */
    public function saveRideShareMessages(
        Request $request,
        string $moduleType,
        array $userTypes,
        array $activeLanguages,
        int $defaultLangIndex
    ): void {
        DB::transaction(function () use ($request, $moduleType, $userTypes, $activeLanguages, $defaultLangIndex) {
            foreach ($userTypes as $userType => $configs) {
                foreach ($configs as $config) {
                    $dbKey = $userType.'_'.$config['key'];
                    $input = $dbKey.'_message';

                    $notification = NotificationMessage::updateOrCreate(
                        ['module_type' => $moduleType, 'key' => $dbKey],
                        [
                            'message' => $request->input($input)[$defaultLangIndex] ?? null,
                            'status' => $request->has($dbKey.'_status') ? 1 : 0,
                        ]
                    );

                    $rows = [];
                    foreach ($activeLanguages as $index => $locale) {
                        $translated = $request->input($input)[$index] ?? '';

                        if ($translated !== '') {
                            $rows[] = [
                                'translationable_type' => 'App\Models\NotificationMessage',
                                'translationable_id' => $notification->id,
                                'locale' => $locale,
                                'key' => $dbKey,
                                'value' => $translated,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        }

                        Translation::where('translationable_type', 'App\Models\NotificationMessage')
                            ->where('translationable_id', $notification->id)
                            ->where('locale', $locale)
                            ->where('key', $dbKey)
                            ->delete();
                    }

                    if ($rows !== []) {
                        Translation::upsert(
                            $rows,
                            ['translationable_type', 'translationable_id', 'locale', 'key'],
                            ['value', 'updated_at']
                        );
                    }
                }
            }
        });
    }

    public function forOrderStatus(mixed $status, mixed $moduleType, string $locale = 'en'): mixed
    {
        $key = self::ORDER_STATUS_KEYS[$status] ?? null;

        if (! $key) {
            return 0;
        }

        return $this->forKey(key: $key, moduleType: $moduleType, locale: $locale);
    }

    public function forKey(string $key, mixed $moduleType, string $locale = 'en'): mixed
    {
        $data = NotificationMessage::with([
            'translations' => fn ($query) => $query->where('locale', $locale),
        ])->where('module_type', $moduleType)->where('key', $key)->first();

        if (! $data) {
            return false;
        }

        if ($data->status == 0) {
            return 0;
        }

        return count($data->translations) > 0 ? $data->translations[0]->value : $data->message;
    }

    public function isEnabled(string $key): bool
    {
        return NotificationMessage::where('key', $key)->where('status', 1)->exists();
    }

    public function findEnabledWithTranslations(string $key, string $locale): ?NotificationMessage
    {
        return NotificationMessage::with(['translations' => fn ($query) => $query->where('locale', $locale)])
            ->where('key', $key)
            ->where('status', 1)
            ->first();
    }

    /** Every message for a module, keyed by key, with translations -- for the settings form. */
    public function panelMessagesFor(mixed $moduleType): mixed
    {
        return NotificationMessage::with('translations')
            ->where('module_type', $moduleType)
            ->get()
            ->keyBy('key');
    }

    public function panelIsKeyEnabled(string $key): bool
    {
        return NotificationMessage::where('key', $key)->where('status', 1)->exists();
    }

    /** A platform-wide message row, matched on key alone. */
    public function panelFindByKey(string $key): ?NotificationMessage
    {
        return NotificationMessage::where('key', $key)->first();
    }
}
