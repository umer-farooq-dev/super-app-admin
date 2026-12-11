<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fills the multi-store columns and tables from the single-store data
 * (Documentation/multi-store/multi-store-implementation.md §4, steps M1–M9).
 *
 * This must run: the twelve 2026_10_0{6,7}_1000xx migrations only *add* the columns, leaving them
 * empty. An empty stores.approval_status is not 'approved', so without this backfill every
 * existing store fails the panel's approval gate and shows "Your store is under review".
 *
 * It lives in a migration rather than an artisan command because `migrate --force` is the only
 * thing the client updater runs (UpdateController::update_software), so a command would never
 * reach an installed site.
 *
 * The goal is that no current vendor sees any change: every vendor's one store becomes their
 * first store, and every vendor-level setting starts as a copy of that store's. So this writes
 * the new columns and tables, and rewrites exactly one existing value: a pending vendor's
 * status NULL → 0 (see vendorStatusAsSwitch(), which down() restores).
 *
 * Every step is idempotent — each only touches rows whose new column is still empty. A run that
 * dies part-way (a web-request timeout during the large M9 table) is not recorded as run, so the
 * next `migrate` retries it and picks up where it stopped.
 *
 * Where a vendor already has several stores (none do at upgrade time), vendor-level values are
 * copied from the lowest store id.
 *
 * **Self-contained on purpose — keep it that way.** A migration is history: it has to keep working
 * years from now, on a database whose app code has moved on. So this file depends only on the
 * framework (DB, Log) and on the schema as it stood on 2026-10-08 — table and column names are
 * spelled out, never read through a model (`StoreConfig::getTable()`), a config key
 * (`config('module')`) or a service. If one of those is renamed or deleted later, this file must
 * still run unchanged. Do not "tidy" it by reaching back into app/.
 */
return new class extends Migration
{
    /** order_transactions is the one large table; it is backfilled in id ranges of this size. */
    private const CHUNK = 50000;

    public function up(): void
    {
        $written = [
            'M1 vendor approval status' => $this->vendorApproval(),
            'M1 store approval status' => $this->storeApproval(),
            'M1 vendor status means on/off' => $this->vendorStatusAsSwitch(),
            'M2 payout methods -> vendor' => $this->payoutMethods(),
            'M3 employee roles -> vendor' => $this->employeeRoles(),
            'M3 employee store assignments' => $this->employeeStores(),
            'M4 vendor configs' => $this->vendorConfigs(),
            'M5 vendor schedules' => $this->vendorSchedules(),
            'M5 always-open stores keep their own hours' => $this->alwaysOpenStores(),
            'M6 vendor notification settings' => $this->vendorNotificationSettings(),
            'M7 vendor zone and address' => $this->vendorLocation(),
            'M8 vendor chat identity -> their store' => $this->chatIdentityStores(),
            'M8 admin threads -> vendor identity' => $this->adminThreads(),
            'M9 order transactions -> store' => $this->orderTransactionStores(),
            'M9 disbursement lines -> vendor' => $this->disbursementDetails(),
        ];

        Log::info('multi-store backfill', array_filter($written));

        $this->verify();
    }

    /**
     * Only the one existing value is restorable here: a pending vendor's status back to NULL.
     * Everything else this wrote lives in columns and tables the 2026_10_0{6,7}_1000xx migrations
     * own, so rolling those back removes it.
     */
    public function down(): void
    {
        DB::update("UPDATE vendors SET status = NULL WHERE approval_status = 'pending' AND status = 0");
    }

    private function vendorApproval(): int
    {
        // vendors.status is left as it is here; vendorStatusAsSwitch() below normalises it.
        return DB::update("
            UPDATE vendors
            SET approval_status = CASE WHEN status = 1 THEN 'approved' WHEN status = 0 THEN 'denied' ELSE 'pending' END,
                denied_at = CASE WHEN status = 0 THEN updated_at ELSE NULL END
            WHERE approval_status IS NULL
        ");
    }

    private function storeApproval(): int
    {
        // A store's approval was its vendor's until now, so it inherits the vendor's state.
        return DB::update("
            UPDATE stores s
            JOIN vendors v ON v.id = s.vendor_id
            SET s.approval_status = v.approval_status,
                s.approved_at = IF(v.approval_status = 'approved', s.created_at, NULL),
                s.denied_at = IF(v.approval_status = 'denied', v.denied_at, NULL),
                s.rejection_note = IF(v.approval_status = 'denied', v.rejection_note, NULL)
            WHERE s.approval_status IS NULL AND v.approval_status IS NOT NULL
        ");
    }

    /**
     * The one existing value this rewrites: now that every reader takes approval from
     * approval_status, vendors.status is only the admin's on/off switch, and is 0 for any vendor
     * not approved. That turns a pending vendor's NULL into 0.
     */
    private function vendorStatusAsSwitch(): int
    {
        return DB::update("UPDATE vendors SET status = 0 WHERE approval_status <> 'approved' AND (status IS NULL OR status <> 0)");
    }

    private function payoutMethods(): int
    {
        return DB::update('
            UPDATE disbursement_withdrawal_methods m JOIN stores s ON s.id = m.store_id
            SET m.vendor_id = s.vendor_id
            WHERE m.vendor_id IS NULL AND m.store_id IS NOT NULL
        ');
    }

    private function employeeRoles(): int
    {
        return DB::update('
            UPDATE employee_roles r JOIN stores s ON s.id = r.store_id
            SET r.vendor_id = s.vendor_id
            WHERE r.vendor_id IS NULL AND r.store_id IS NOT NULL
        ');
    }

    private function employeeStores(): int
    {
        // Only where the employee's store really belongs to the employee's vendor — a mismatched
        // row would otherwise grant access to a stranger's store.
        return DB::affectingStatement('
            INSERT INTO vendor_employee_stores (vendor_employee_id, store_id, created_at, updated_at)
            SELECT e.id, e.store_id, NOW(), NOW()
            FROM vendor_employees e
            JOIN stores s ON s.id = e.store_id AND s.vendor_id = e.vendor_id
            WHERE NOT EXISTS (SELECT 1 FROM vendor_employee_stores p WHERE p.vendor_employee_id = e.id AND p.store_id = e.store_id)
        ');
    }

    /**
     * Only the website-builder switch is a vendor-wide decision; item setup, reviews, POS,
     * store-managed delivery and edit-order stay on the store (2026_10_08_100002 drops those
     * columns). store_specific_hours starts off, so every store follows the common hours.
     *
     * Selected straight FROM vendors, with the store config read by subquery rather than joined:
     * store_configs.store_id carries a plain index, not a unique one, so an install holding two
     * config rows for one store made a join emit two rows for that vendor and the insert hit
     * vendor_configs' unique vendor_id. Where such rows disagree, MAX() means the switch is on if
     * any of them says on.
     */
    private function vendorConfigs(): int
    {
        return DB::affectingStatement("
            INSERT INTO vendor_configs
                (vendor_id, website_builder_status, store_specific_hours, created_at, updated_at)
            SELECT v.id, COALESCE((
                       SELECT MAX(c.website_builder_status) FROM store_configs c
                       WHERE c.store_id = (SELECT MIN(id) FROM stores WHERE vendor_id = v.id)
                   ), 0) > 0, 0, NOW(), NOW()
            FROM vendors v
            WHERE EXISTS (SELECT 1 FROM stores s WHERE s.vendor_id = v.id)
              AND NOT EXISTS (SELECT 1 FROM vendor_configs vc WHERE vc.vendor_id = v.id)
        ");
    }

    private function vendorSchedules(): int
    {
        return DB::affectingStatement('
            INSERT INTO vendor_schedules (vendor_id, day, opening_time, closing_time, created_at, updated_at)
            SELECT s.vendor_id, ss.day, ss.opening_time, ss.closing_time, NOW(), NOW()
            FROM store_schedule ss
            JOIN stores s ON s.id = ss.store_id
            WHERE s.id = (SELECT MIN(id) FROM stores WHERE vendor_id = s.vendor_id)
              AND NOT EXISTS (SELECT 1 FROM vendor_schedules vs WHERE vs.vendor_id = s.vendor_id)
        ');
    }

    /**
     * Stores of an always-open module keep their own round-the-clock hours and never follow a
     * vendor schedule (VendorSettingsService). follows_vendor_schedule defaults to 1.
     *
     * The list is spelled out rather than read from config('module'): a migration is history and
     * must keep working years from now, so it may only depend on the schema as it was on this
     * date — never on app config or models, which are free to change underneath it. These were the
     * always_open types when this migration was written; a later type is handled by whatever code
     * creates its stores, not by rewriting this file.
     */
    private const ALWAYS_OPEN_MODULE_TYPES = ['ecommerce', 'parcel'];

    private function alwaysOpenStores(): int
    {
        return DB::table('stores')
            ->join('modules', 'modules.id', '=', 'stores.module_id')
            ->whereIn('modules.module_type', self::ALWAYS_OPEN_MODULE_TYPES)
            ->where('stores.follows_vendor_schedule', 1)
            ->update(['stores.follows_vendor_schedule' => 0]);
    }

    private function vendorNotificationSettings(): int
    {
        return DB::affectingStatement('
            INSERT INTO vendor_notification_settings
                (vendor_id, module_type, `key`, title, sub_title, mail_status, sms_status, push_notification_status, created_at, updated_at)
            SELECT s.vendor_id, n.module_type, n.`key`, n.title, n.sub_title, n.mail_status, n.sms_status, n.push_notification_status, NOW(), NOW()
            FROM store_notification_settings n
            JOIN stores s ON s.id = n.store_id
            WHERE s.id = (SELECT MIN(id) FROM stores WHERE vendor_id = s.vendor_id)
              AND NOT EXISTS (SELECT 1 FROM vendor_notification_settings vn WHERE vn.vendor_id = s.vendor_id)
        ');
    }

    private function vendorLocation(): int
    {
        return DB::update('
            UPDATE vendors v
            JOIN stores s ON s.id = (SELECT MIN(id) FROM stores WHERE vendor_id = v.id)
            SET v.zone_id = s.zone_id, v.address = s.address, v.latitude = s.latitude, v.longitude = s.longitude
            WHERE v.zone_id IS NULL AND v.address IS NULL
        ');
    }

    private function orderTransactionStores(): int
    {
        $bounds = DB::table('order_transactions')->whereNull('store_id')->selectRaw('MIN(id) AS lo, MAX(id) AS hi')->first();

        if ($bounds?->lo === null) {
            return 0;
        }

        $written = 0;

        // Ranges over the primary key keep each statement short; this table runs to millions of rows.
        for ($from = (int) $bounds->lo; $from <= (int) $bounds->hi; $from += self::CHUNK) {
            $written += DB::update('
                UPDATE order_transactions ot
                JOIN orders o ON o.id = ot.order_id
                SET ot.store_id = o.store_id
                WHERE ot.id BETWEEN ? AND ? AND ot.store_id IS NULL
            ', [$from, $from + self::CHUNK - 1]);
        }

        return $written;
    }

    /**
     * A vendor's chat identity from before Phase 6 (vendor_id set, no store) becomes their first
     * store's — approved first, then lowest id. Skipped for a vendor who already has a store
     * identity, so a retry, or a run after Phase 6 created identities, changes nothing.
     */
    private function chatIdentityStores(): int
    {
        $rows = DB::select('
            SELECT ui.id, ui.vendor_id FROM user_infos ui
            WHERE ui.vendor_id IS NOT NULL AND ui.store_id IS NULL
              AND EXISTS (SELECT 1 FROM stores s WHERE s.vendor_id = ui.vendor_id)
              AND NOT EXISTS (SELECT 1 FROM user_infos x WHERE x.vendor_id = ui.vendor_id AND x.store_id IS NOT NULL)
            ORDER BY ui.id');

        // One per vendor: should a vendor have two store-less rows, the oldest takes the store.
        $rows = collect($rows)->unique('vendor_id');

        foreach ($rows as $row) {
            $storeId = DB::table('stores')->where('vendor_id', $row->vendor_id)
                ->orderByRaw("approval_status = 'approved' DESC")->orderBy('id')->value('id');
            DB::table('user_infos')->where('id', $row->id)->update(['store_id' => $storeId]);
        }

        return $rows->count();
    }

    /**
     * Threads between a store's chat identity and the admin belong to the vendor (decision #27):
     * the store side becomes the vendor-level identity (created once per vendor), and so do the
     * vendor's messages in those threads.
     */
    private function adminThreads(): int
    {
        $threads = $this->adminThreadsOnStoreIdentities();
        $vendorLevel = [];

        foreach ($threads as $thread) {
            $vendorLevel[$thread->vendor_id] ??= $this->vendorLevelIdentity($thread->vendor_id);
            $to = $vendorLevel[$thread->vendor_id];
            $side = (int) $thread->sender_id === (int) $thread->store_info_id ? 'sender_id' : 'receiver_id';

            DB::transaction(function () use ($thread, $side, $to) {
                DB::table('conversations')->where('id', $thread->id)->update([$side => $to]);
                DB::table('messages')->where('conversation_id', $thread->id)->where('sender_id', $thread->store_info_id)
                    ->update(['sender_id' => $to]);
            });
        }

        return count($threads);
    }

    private function adminThreadsOnStoreIdentities(): array
    {
        // The admin side is the sentinel 0 (admin panel), an 'admin' type, or an admin's own row.
        return DB::select("
            SELECT c.id, c.sender_id, ui.id AS store_info_id, ui.vendor_id FROM conversations c
            JOIN user_infos ui ON ui.store_id IS NOT NULL AND ui.id IN (c.sender_id, c.receiver_id)
            LEFT JOIN user_infos other ON other.id = IF(c.sender_id = ui.id, c.receiver_id, c.sender_id)
            WHERE IF(c.sender_id = ui.id, c.receiver_type, c.sender_type) = 'admin'
               OR IF(c.sender_id = ui.id, c.receiver_id, c.sender_id) = 0
               OR other.admin_id IS NOT NULL");
    }

    private function vendorLevelIdentity(int $vendorId): int
    {
        $existing = DB::table('user_infos')->where('vendor_id', $vendorId)->whereNull('store_id')->value('id');

        if ($existing) {
            return (int) $existing;
        }

        $vendor = DB::table('vendors')->where('id', $vendorId)->first(['f_name', 'l_name', 'phone', 'email', 'image']);

        return (int) DB::table('user_infos')->insertGetId([
            'vendor_id' => $vendorId,
            'f_name' => $vendor?->f_name,
            'l_name' => $vendor?->l_name ?? '',
            'phone' => $vendor?->phone,
            'email' => $vendor?->email,
            'image' => $vendor?->image,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function disbursementDetails(): int
    {
        return DB::update('
            UPDATE disbursement_details d JOIN stores s ON s.id = d.store_id
            SET d.vendor_id = s.vendor_id
            WHERE d.vendor_id IS NULL AND d.store_id IS NOT NULL
        ');
    }

    /**
     * Every vendor must come out looking exactly as it did. Each check counts offenders; any
     * non-zero count throws, so the update stops here rather than leaving a site half-migrated.
     *
     * Text columns of different tables are compared as BINARY: stores and vendors carry different
     * collations on some installs, and a plain <> between them is a MySQL error.
     */
    private function verify(): void
    {
        $checks = [
            'vendors without approval status' => 'SELECT COUNT(*) AS c FROM vendors WHERE approval_status IS NULL',
            'stores without approval status' => 'SELECT COUNT(*) AS c FROM stores s JOIN vendors v ON v.id = s.vendor_id WHERE s.approval_status IS NULL',
            'vendors switched on without approval' => "SELECT COUNT(*) AS c FROM vendors WHERE status = 1 AND approval_status <> 'approved'",
            'stores switched on without approval' => "SELECT COUNT(*) AS c FROM stores WHERE status = 1 AND approval_status <> 'approved'",
            'store approval differing from its single-store vendor' => '
                SELECT COUNT(*) AS c FROM stores s JOIN vendors v ON v.id = s.vendor_id
                WHERE CAST(s.approval_status AS BINARY) <> CAST(v.approval_status AS BINARY)
                  AND (SELECT COUNT(*) FROM stores x WHERE x.vendor_id = v.id) = 1',
            'vendors with a store but no config' => '
                SELECT COUNT(*) AS c FROM vendors v
                WHERE EXISTS (SELECT 1 FROM stores s WHERE s.vendor_id = v.id)
                  AND NOT EXISTS (SELECT 1 FROM vendor_configs vc WHERE vc.vendor_id = v.id)',
            // Only the website-builder switch is vendor-wide; the other five stayed on the store.
            'website-builder switch differing from the single store' => "
                SELECT COUNT(*) AS c FROM vendor_configs vc
                JOIN stores s ON s.vendor_id = vc.vendor_id
                WHERE (SELECT COUNT(*) FROM stores x WHERE x.vendor_id = vc.vendor_id) = 1
                  AND vc.website_builder_status <> (COALESCE((
                      SELECT MAX(c.website_builder_status) FROM store_configs c WHERE c.store_id = s.id
                  ), 0) > 0)",
            'stores whose schedule row count differs from the vendor schedule' => '
                SELECT COUNT(*) AS c FROM stores s
                WHERE (SELECT COUNT(*) FROM stores x WHERE x.vendor_id = s.vendor_id) = 1
                  AND (SELECT COUNT(*) FROM store_schedule ss WHERE ss.store_id = s.id)
                   <> (SELECT COUNT(*) FROM vendor_schedules vs WHERE vs.vendor_id = s.vendor_id)',
            'employees without their store assignment' => '
                SELECT COUNT(*) AS c FROM vendor_employees e
                JOIN stores s ON s.id = e.store_id AND s.vendor_id = e.vendor_id
                WHERE NOT EXISTS (SELECT 1 FROM vendor_employee_stores p WHERE p.vendor_employee_id = e.id AND p.store_id = e.store_id)',
            // Parcel orders have no store, so their transactions rightly stay without one.
            'store order transactions without a store' => '
                SELECT COUNT(*) AS c FROM order_transactions ot JOIN orders o ON o.id = ot.order_id
                WHERE ot.store_id IS NULL AND o.store_id IS NOT NULL',
            'vendor chat identities with no store' => '
                SELECT COUNT(*) AS c FROM vendors v
                WHERE EXISTS (SELECT 1 FROM stores s WHERE s.vendor_id = v.id)
                  AND EXISTS (SELECT 1 FROM user_infos ui WHERE ui.vendor_id = v.id)
                  AND NOT EXISTS (SELECT 1 FROM user_infos ui WHERE ui.vendor_id = v.id AND ui.store_id IS NOT NULL)',
        ];
        $checks['admin threads still on a store identity'] = null;

        $failures = [];

        foreach ($checks as $label => $sql) {
            $offenders = $sql === null
                ? count($this->adminThreadsOnStoreIdentities())
                : (int) (DB::selectOne($sql)->c ?? 0);

            if ($offenders > 0) {
                $failures[] = "$label: $offenders";
            }
        }

        if ($failures !== []) {
            Log::error('multi-store backfill verification failed', $failures);

            throw new RuntimeException(
                'Multi-store backfill verification failed — '.implode('; ', $failures).
                '. The data is written but does not match the single-store source; '.
                'fix the offenders above and run the migration again.'
            );
        }
    }
};
