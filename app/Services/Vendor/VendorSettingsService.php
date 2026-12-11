<?php

namespace App\Services\Vendor;

use App\Models\Store;
use App\Models\StoreConfig;
use App\Models\StoreNotificationSetting;
use App\Support\Notification\StoreNotificationSettings;
use App\Models\StoreSchedule;
use App\Models\Vendor;
use App\Models\VendorConfig;
use App\Models\VendorNotificationSetting;
use App\Models\VendorSchedule;
use App\Services\BaseService;
use App\Support\Cache\ApiCache;
use App\Support\Notification\NotificationGate;
use App\Support\Vendor\VendorSettingsMap;
use Illuminate\Support\Facades\DB;

/**
 * Settings decided once per vendor and copied onto every store they own
 * (Documentation/multi-store/multi-store-implementation.md §2.3, Phase 3):
 *
 * - the website-builder switch (decision #24) — the only forced switch left. Item setup, reviews,
 *   POS, store-managed delivery and edit-order went back to the store on 2026-10-08 (see
 *   VendorSettingsMap);
 * - the common opening hours (decision #21) — copied into store_schedule for **every** store, an
 *   overriding one included, so an edit to the common hours resets them all. store_specific_hours
 *   says whether a store may then diverge again;
 * - notification preferences (decision #23).
 *
 * Copying, not re-pointing the readers: the ~33 files that ask "is this store open" and every
 * switch reader keep reading the store, unchanged.
 *
 * A store in an always-open module (ecommerce) keeps its own round-the-clock hours and never
 * follows a vendor schedule — otherwise a vendor with a grocery and an online shop would push
 * the shop's 24/7 onto the grocery, or the grocery's hours onto the shop.
 */
class VendorSettingsService extends BaseService
{
    public function configFor(Vendor $vendor): VendorConfig
    {
        return VendorConfig::firstOrCreate(['vendor_id' => $vendor->id]);
    }

    /**
     * The vendor's own opening hours, in the order the settings screen lists them.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, VendorSchedule>
     */
    public function slotsFor(Vendor $vendor)
    {
        return VendorSchedule::where('vendor_id', $vendor->id)->orderBy('opening_time')->get();
    }

    /** Saves the vendor's switches and forces them onto every store. */
    public function updateSwitches(Vendor $vendor, array $values): VendorConfig
    {
        $config = $this->configFor($vendor);
        $config->fill(array_intersect_key(
            array_map(fn ($value) => (bool) $value, $values),
            array_flip(VendorSettingsMap::SWITCHES)
        ))->save();

        foreach ($this->storesOf($vendor) as $store) {
            $this->writeSwitches($store, $config);
        }

        ApiCache::bust('store');

        return $config;
    }

    /** Brings one store in line with its vendor — on creation, and whenever the vendor changes. */
    public function applyToStore(Store $store): void
    {
        $vendor = $store->relationLoaded('vendor') && $store->vendor ? $store->vendor : Vendor::find($store->vendor_id);

        if (! $vendor) {
            return;
        }

        $this->writeSwitches($store, $this->configFor($vendor));

        if ($this->isAlwaysOpen($store)) {
            Store::withoutGlobalScopes()->whereKey($store->id)->update(['follows_vendor_schedule' => false]);
        } elseif ($this->follows($store, $vendor) && VendorSchedule::where('vendor_id', $vendor->id)->exists()) {
            $this->copySchedule($vendor, $store);
        }

        $this->copyNotificationSettings($vendor, [$store->id]);

        ApiCache::bust('store');
    }

    /**
     * The vendor's "store-specific opening hours" switch. Off: every store follows the common
     * schedule (and is brought back to it). On: each store may keep its own.
     */
    public function setStoreSpecificHours(Vendor $vendor, bool $allowed): void
    {
        $this->configFor($vendor)->forceFill(['store_specific_hours' => $allowed])->save();

        if (! $allowed) {
            // Their own hours are overwritten below, so nothing is left for the flag to remember.
            $ids = $this->storesOf($vendor)->reject(fn (Store $store) => $this->isAlwaysOpen($store))->pluck('id');
            Store::withoutGlobalScopes()->whereIn('id', $ids)->update(['follows_vendor_schedule' => 1]);
            $this->syncSchedules($vendor);
        }
    }

    /**
     * A store follows the vendor schedule or keeps its own. Keeping its own is allowed only while
     * the vendor allows store-specific hours; an always-open store never follows.
     */
    public function setStoreFollows(Store $store, bool $follows): bool
    {
        $vendor = $this->vendorOf($store);

        if (! $follows && ! $this->configFor($vendor)->store_specific_hours) {
            return false;
        }

        if ($follows && $this->isAlwaysOpen($store)) {
            return false;
        }

        Store::withoutGlobalScopes()->whereKey($store->id)->update(['follows_vendor_schedule' => $follows]);
        $store->follows_vendor_schedule = $follows;

        if ($follows) {
            $this->copySchedule($vendor, $store);
        }

        return true;
    }

    /** Adds a slot to the vendor's common hours; returns an error message, or null on success. */
    public function addSlot(Vendor $vendor, int $day, string $opening, string $closing): ?string
    {
        if ($this->overlaps(VendorSchedule::where('vendor_id', $vendor->id), $day, $opening, $closing)) {
            return translate('messages.Schedule overlapping warning');
        }

        VendorSchedule::create(['vendor_id' => $vendor->id, 'day' => $day, 'opening_time' => $opening, 'closing_time' => $closing]);
        $this->syncSchedules($vendor);

        return null;
    }

    public function removeSlot(Vendor $vendor, int $slotId): bool
    {
        $deleted = (bool) VendorSchedule::where('vendor_id', $vendor->id)->whereKey($slotId)->delete();

        if ($deleted) {
            $this->syncSchedules($vendor);
        }

        return $deleted;
    }

    /**
     * A slot added from a store's own screen (vendor panel, vendor app, the admin's store page) is
     * that store's alone (settled 2026-10-19): it never reaches the common hours or another store.
     * Returns an error message, or null on success.
     */
    public function addStoreSlot(Store $store, int $day, string $opening, string $closing): ?string
    {
        if ($this->overlaps(StoreSchedule::where('store_id', $store->id), $day, $opening, $closing)) {
            return translate('messages.Schedule overlapping warning');
        }

        StoreSchedule::insert(['store_id' => $store->id, 'day' => $day, 'opening_time' => $opening, 'closing_time' => $closing]);
        $this->keepOwnHours($store);
        ApiCache::bust('store');

        return null;
    }

    /** The counterpart of addStoreSlot(): $slotId is the store's own schedule row, removed there only. */
    public function removeStoreSlot(Store $store, int $slotId): bool
    {
        $row = StoreSchedule::where('store_id', $store->id)->find($slotId);
        if (! $row) {
            return false;
        }

        $row->delete();
        $this->keepOwnHours($store);
        ApiCache::bust('store');

        return true;
    }

    /**
     * A store whose hours were edited on its own screen has its own hours from then on: it keeps
     * the common hours it had as a starting point and stops following them. An edit to the
     * common hours still resets it, as it resets every store.
     */
    private function keepOwnHours(Store $store): void
    {
        if ($store->follows_vendor_schedule) {
            Store::withoutGlobalScopes()->whereKey($store->id)->update(['follows_vendor_schedule' => false]);
            $store->follows_vendor_schedule = false;
        }
    }

    /**
     * Copies the common hours onto **every** store of the vendor, including ones keeping their own
     * — editing the common hours resets them all. The panels warn before saving, so this is the
     * answer to a "Continue anyway". follows_vendor_schedule is left as it is: a store that was
     * overriding still is, it simply starts again from the common hours.
     *
     * An always-open store (ecommerce, parcel) is the one exception: it is open round the clock by
     * module, and a common 9-to-5 would close it.
     */
    public function syncSchedules(Vendor $vendor): void
    {
        foreach ($this->storesOf($vendor) as $store) {
            if (! $this->isAlwaysOpen($store)) {
                $this->copySchedule($vendor, $store);
            }
        }

        ApiCache::bust('store');
    }

    /** Stores a common-hours edit would overwrite — what the panels name in the warning. */
    public function storesAffectedByCommonHours(Vendor $vendor): int
    {
        return $this->storesOf($vendor)->reject(fn (Store $store) => $this->isAlwaysOpen($store))->count();
    }

    /**
     * Turns one notification channel on or off for the vendor (decision #23) and on every one of
     * their stores of that module type. $status is 'active' or 'inactive'.
     */
    public function setNotification(Vendor $vendor, string $moduleType, string $key, string $channel, string $status): void
    {
        abort_unless(in_array($channel, ['mail_status', 'sms_status', 'push_notification_status'], true), 422);

        $storeIds = $this->storesOf($vendor)->pluck('id');
        $template = StoreNotificationSetting::whereIn('store_id', $storeIds)
            ->where('module_type', $moduleType)->where('key', $key)->first();

        $row = VendorNotificationSetting::firstOrNew(['vendor_id' => $vendor->id, 'module_type' => $moduleType, 'key' => $key]);
        if (! $row->exists && $template) {
            $row->fill($template->only(['title', 'sub_title', 'mail_status', 'sms_status', 'push_notification_status']));
        }
        $row->{$channel} = $status;
        $row->save();

        StoreNotificationSetting::whereIn('store_id', $storeIds)
            ->where('module_type', $moduleType)->where('key', $key)
            ->update([$channel => $status]);

        foreach ($storeIds as $storeId) {
            NotificationGate::forgetStore($storeId);
        }
    }

    /**
     * Copies the vendor's notification preferences onto the given stores' rows (they are seeded
     * per store from the defaults first; the vendor's choices win). Channels a store has as
     * 'disable' — not offered for that key — stay disabled.
     */
    /** $onlyRowIds limits the copy to those store rows — the ones a reinstall has just seeded. */
    public function copyNotificationSettings(Vendor $vendor, iterable $storeIds, ?array $onlyRowIds = null): void
    {
        foreach (VendorNotificationSetting::where('vendor_id', $vendor->id)->get() as $row) {
            foreach (['mail_status', 'sms_status', 'push_notification_status'] as $channel) {
                StoreNotificationSetting::whereIn('store_id', collect($storeIds))
                    ->when($onlyRowIds !== null, fn ($q) => $q->whereIn('id', $onlyRowIds))
                    ->where('module_type', $row->module_type)->where('key', $row->key)
                    ->where($channel, '<>', 'disable')
                    ->update([$channel => $row->{$channel}]);
            }
        }

        foreach ($storeIds as $storeId) {
            NotificationGate::forgetStore($storeId);
        }
    }

    /** Notification topics about the vendor as a whole -- its account and its one wallet. */
    private const VENDOR_TOPICS = ['account_block', 'account_unblock', 'withdraw_approve', 'withdraw_rejaction'];

    /**
     * Topics every store kind has with the same meaning. The Business page lists them once, in the
     * 'general' group, and a change reaches every kind the vendor runs.
     */
    private const SHARED_TOPICS = [...self::VENDOR_TOPICS, 'subscription_cancel', 'subscription_plan_update',
        'subscription_renew', 'subscription_shift', 'subscription_success'];

    /** The key prefix of each store kind's notification rows. */
    private const KEY_PREFIX = ['all' => 'store_', 'rental' => 'provider_', 'service' => 'service_provider_'];

    private const PRESCRIPTION_TOPIC = 'store_prescription_request';

    /** A notification key without its store kind prefix (store_, provider_ or service_provider_). */
    private function topicOf(string $key): string
    {
        return preg_replace('/^(service_provider_|provider_|store_)/', '', $key);
    }

    /**
     * Whether a store's own notification page offers this topic. The vendor's topics are set at
     * the Business level only (they reach every store from there), and prescription requests
     * exist for a pharmacy only. Keys carry a store kind prefix: store_, provider_ or
     * service_provider_.
     */
    public function isStoreTopic(string $key, ?string $moduleType): bool
    {
        if (in_array($this->topicOf($key), self::VENDOR_TOPICS, true)) {
            return false;
        }

        return $key !== self::PRESCRIPTION_TOPIC || $moduleType === 'pharmacy';
    }

    /**
     * The vendor's notification choices. 'general' holds the shared topics once, under the bare
     * topic key; then one list per kind of store they run ('all', 'rental', 'service') with that
     * kind's own topics. A shared topic shows 'active' when it is on for any kind.
     *
     * @return \Illuminate\Support\Collection<string, \Illuminate\Support\Collection>
     */
    public function notificationList(Vendor $vendor)
    {
        $kinds = $this->kindLists($vendor);

        $general = collect(self::SHARED_TOPICS)->map(function (string $topic) use ($kinds) {
            $rows = $this->sharedRows($kinds, $topic);
            if ($rows->isEmpty()) {
                return null;
            }
            $row = clone ($rows->get('all') ?? $rows->first());
            $row->key = $topic;
            foreach (['mail_status', 'sms_status', 'push_notification_status'] as $channel) {
                $statuses = $rows->pluck($channel);
                $row->{$channel} = $statuses->contains('active') ? 'active' : ($statuses->contains('inactive') ? 'inactive' : 'disable');
            }

            return $row;
        })->filter()->values();

        return collect(['general' => $general])
            ->merge($kinds->map(fn ($rows) => $rows->reject(fn ($row) => in_array($this->topicOf($row->key), self::SHARED_TOPICS, true))->values()))
            ->filter(fn ($rows) => $rows->isNotEmpty());
    }

    /** Each kind's row for a shared topic, keyed by kind; kinds without the row are left out. */
    private function sharedRows($kinds, string $topic)
    {
        return $kinds->map(fn ($rows, $kind) => $rows->firstWhere('key', self::KEY_PREFIX[$kind].$topic))->filter();
    }

    /**
     * One list per kind of store the vendor runs ('all', 'rental', 'service'): each store kind's
     * seeded rows, with the vendor's own choice where they made one. Prescription requests are
     * listed only for a vendor with a pharmacy.
     */
    private function kindLists(Vendor $vendor)
    {
        $stores = $this->storesOf($vendor);
        // A store's rows are seeded on its first notification, so the list reads from a store of
        // that kind that has them; when none does yet, the newest store is seeded now.
        $types = $stores->groupBy(fn (Store $store) => in_array($store->module?->module_type, ['rental', 'service'], true) ? $store->module->module_type : 'all')
            ->map(function ($ofType, $type) {
                $withRows = $ofType->first(fn (Store $store) => StoreNotificationSetting::where('store_id', $store->id)->where('module_type', $type)->exists());
                if ($withRows) {
                    return $withRows->id;
                }
                StoreNotificationSettings::install($ofType->last()->id, $type === 'all' ? 'core' : $type);

                return $ofType->last()->id;
            });
        $own = VendorNotificationSetting::where('vendor_id', $vendor->id)->get()->keyBy(fn ($row) => $row->module_type.'|'.$row->key);
        $hasPharmacy = $stores->contains(fn (Store $store) => $store->module?->module_type === 'pharmacy');

        return $types->map(fn ($storeId, $type) => StoreNotificationSetting::where('store_id', $storeId)->where('module_type', $type)
            ->when(! $hasPharmacy, fn ($rows) => $rows->where('key', '!=', self::PRESCRIPTION_TOPIC))->get()
            ->map(function ($row) use ($own, $type) {
                $mine = $own->get($type.'|'.$row->key);
                foreach (['mail_status', 'sms_status', 'push_notification_status'] as $channel) {
                    if ($mine && $row->{$channel} !== 'disable') {
                        $row->{$channel} = $mine->{$channel};
                    }
                }

                return $row;
            }));
    }

    /**
     * Flips one channel of one notification for the vendor; false when it cannot be flipped. A
     * shared topic flips for every kind the vendor runs, whether it comes as 'general' + topic or,
     * from an older app build, as a kind + its prefixed key.
     */
    public function toggleNotification(Vendor $vendor, string $type, string $key, string $channel): bool
    {
        if (! in_array($channel, ['mail_status', 'sms_status', 'push_notification_status'], true) || ! in_array($type, ['general', ...array_keys(self::KEY_PREFIX)], true)) {
            return false;
        }

        $kinds = $this->kindLists($vendor);
        $topic = $this->topicOf($key);
        $targets = (in_array($topic, self::SHARED_TOPICS, true) ? $this->sharedRows($kinds, $topic) : collect([$type => $kinds->get($type)?->firstWhere('key', $key)])->filter())
            ->filter(fn ($row) => $row->{$channel} !== 'disable');

        if ($targets->isEmpty()) {
            return false;
        }

        $status = $targets->contains(fn ($row) => $row->{$channel} === 'active') ? 'inactive' : 'active';
        foreach ($targets as $kind => $row) {
            $this->setNotification($vendor, $kind, $row->key, $channel, $status);
        }

        return true;
    }

    /**
     * Whether the store's own screens (vendor panel, vendor app) may change its opening hours: only
     * while the vendor allows store-specific hours. Otherwise the common hours are edited at the
     * business level. An always-open store (an online shop) has no hours to edit: it is open round
     * the clock, and removing its slots would only make it look closed.
     */
    public function storeMayEditHours(Store $store): bool
    {
        return ! $this->isAlwaysOpen($store) && (bool) $this->configFor($this->vendorOf($store))->store_specific_hours;
    }

    /**
     * Whether the common opening hours apply to any store, so the business-level settings show
     * them: no store yet (the first one will take them), or one that is not always open. A vendor
     * with only online shops has nothing for them to set.
     */
    public function usesCommonHours(Vendor $vendor): bool
    {
        $stores = $this->storesOf($vendor);

        return $stores->isEmpty() || $stores->contains(fn (Store $store) => ! $this->isAlwaysOpen($store));
    }

    public function isAlwaysOpen(Store $store): bool
    {
        $moduleType = $store->module_type ?? $store->module?->module_type;

        return (bool) config('module.'.$moduleType.'.always_open', false);
    }

    private function follows(Store $store, Vendor $vendor): bool
    {
        return ! $this->configFor($vendor)->store_specific_hours || (bool) $store->follows_vendor_schedule;
    }

    private function writeSwitches(Store $store, VendorConfig $config): void
    {
        $moduleType = $store->module_type ?? $store->module?->module_type;
        $storeColumns = [];
        $configColumns = [];

        foreach (VendorSettingsMap::SWITCHES as $switch) {
            [$table, $column] = VendorSettingsMap::target($switch, $moduleType);
            $value = (int) $config->{$switch};

            $table === 'stores' ? $storeColumns[$column] = $value : $configColumns[$column] = $value;
        }

        if ($storeColumns !== []) {
            Store::withoutGlobalScopes()->whereKey($store->id)->update($storeColumns);
        }

        if ($configColumns !== []) {
            DB::table((new StoreConfig)->getTable())->updateOrInsert(['store_id' => $store->id], $configColumns);
        }
    }

    private function copySchedule(Vendor $vendor, Store $store): void
    {
        DB::transaction(function () use ($vendor, $store) {
            StoreSchedule::where('store_id', $store->id)->delete();

            $rows = VendorSchedule::where('vendor_id', $vendor->id)->get(['day', 'opening_time', 'closing_time'])
                ->map(fn ($slot) => [
                    'store_id' => $store->id,
                    'day' => $slot->day,
                    'opening_time' => $slot->opening_time,
                    'closing_time' => $slot->closing_time,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all();

            if ($rows) {
                StoreSchedule::insert($rows);
            }
        });
    }

    private function overlaps($query, int $day, string $opening, string $closing): bool
    {
        return $query->where('day', $day)
            ->where(fn ($q) => $q
                ->where(fn ($inner) => $inner->where('opening_time', '<=', $opening)->where('closing_time', '>=', $opening))
                ->orWhere(fn ($inner) => $inner->where('opening_time', '<=', $closing)->where('closing_time', '>=', $closing))
                ->orWhere(fn ($inner) => $inner->where('opening_time', '>=', $opening)->where('closing_time', '<=', $closing)))
            ->exists();
    }

    /** The store's owner, without lazy-loading the relation on a store read for some other purpose. */
    public function vendorOf(Store $store): Vendor
    {
        return $store->relationLoaded('vendor') && $store->vendor ? $store->vendor : Vendor::findOrFail($store->vendor_id);
    }

    private function storesOf(Vendor $vendor)
    {
        return Store::withoutGlobalScopes()->with('module:id,module_type')->where('vendor_id', $vendor->id)->get();
    }

    /** A vendor's common opening hours, by day and opening time. */
    public function vendorSchedulesFor($vendorId)
    {
        return VendorSchedule::where('vendor_id', $vendorId)->orderBy('day')->orderBy('opening_time')
                ->get(['id', 'day', 'opening_time', 'closing_time']);
    }
}
