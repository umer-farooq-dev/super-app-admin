<?php

namespace App\Console\Commands;

use App\Models\StoreConfig;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Fills the multi-store columns and tables from the single-store data (docs/MULTI_STORE.md §4).
 *
 * The goal is that no current vendor sees any change: every vendor's one store becomes their
 * first store, and every vendor-level setting starts as a copy of that store's. So this command
 * writes the new columns and tables, and rewrites exactly one existing value: a pending
 * vendor's status NULL → 0 (see vendorStatusAsSwitch()). Undoing it is rolling back the
 * 2026_10_06_1000xx migrations plus that one update.
 *
 * Every step is idempotent: it only touches rows whose new column is still empty, so it can be
 * re-run after more data arrives (it is run again on release day).
 *
 *   php artisan vendor:migrate-multi-store            # dry run — counts what each step would touch
 *   php artisan vendor:migrate-multi-store --apply    # writes, then verifies
 *
 * Where a vendor already has several stores (none do today), vendor-level values are copied from
 * the lowest store id.
 *
 * M8 (per-store chat identities, added with Phase 6): each vendor's one chat identity becomes
 * their store's, and their threads with the admin move to a new vendor-level identity — the
 * conversation's side and the vendor's own messages in it.
 */
class MigrateMultiStoreVendors extends Command
{
    protected $signature = 'vendor:migrate-multi-store {--apply : Write. Without this the command only reports.}';

    protected $description = 'Backfill the multi-store vendor columns and tables from single-store data';

    /** order_transactions is the one large table; it is backfilled in id ranges of this size. */
    private const CHUNK = 50000;

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        $this->info($apply ? 'APPLYING' : 'DRY RUN — nothing will be written');
        $this->line('');

        $steps = [
            'M1 vendor approval status' => fn () => $this->vendorApproval($apply),
            'M1 store approval status' => fn () => $this->storeApproval($apply),
            'M1 vendor status means on/off' => fn () => $this->vendorStatusAsSwitch($apply),
            'M2 payout methods → vendor' => fn () => $this->payoutMethods($apply),
            'M3 employee roles → vendor' => fn () => $this->employeeRoles($apply),
            'M3 employee store assignments' => fn () => $this->employeeStores($apply),
            'M4 vendor configs' => fn () => $this->vendorConfigs($apply),
            'M5 vendor schedules' => fn () => $this->vendorSchedules($apply),
            'M5 always-open stores keep their own hours' => fn () => $this->alwaysOpenStores($apply),
            'M6 vendor notification settings' => fn () => $this->vendorNotificationSettings($apply),
            'M7 vendor zone and address' => fn () => $this->vendorLocation($apply),
            'M8 vendor chat identity → their store' => fn () => $this->chatIdentityStores($apply),
            'M8 admin threads → vendor identity' => fn () => $this->adminThreads($apply),
            'M9 order transactions → store' => fn () => $this->orderTransactionStores($apply),
            'M9 disbursement lines → vendor' => fn () => $this->disbursementDetails($apply),
        ];

        $rows = [];
        foreach ($steps as $label => $step) {
            $rows[] = [$label, $step()];
        }

        $this->table(['Step', $apply ? 'Rows written' : 'Rows to write'], $rows);

        if (! $apply) {
            $this->line('');
            $this->info('Re-run with --apply to write.');

            return self::SUCCESS;
        }

        return $this->verify() ? self::SUCCESS : self::FAILURE;
    }

    private function vendorApproval(bool $apply): int
    {
        if (! $apply) {
            return DB::table('vendors')->whereNull('approval_status')->count();
        }

        // vendors.status is left untouched: until Phase 2 swaps the readers, the pending and
        // denied lists still read approval off it.
        return DB::update("
            UPDATE vendors
            SET approval_status = CASE WHEN status = 1 THEN 'approved' WHEN status = 0 THEN 'denied' ELSE 'pending' END,
                denied_at = CASE WHEN status = 0 THEN updated_at ELSE NULL END
            WHERE approval_status IS NULL
        ");
    }

    private function storeApproval(bool $apply): int
    {
        if (! $apply) {
            return DB::table('stores')->whereNull('approval_status')->count();
        }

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
     * The one existing value this command rewrites (Phase 2): once every reader takes approval
     * from approval_status, vendors.status is only the admin's on/off switch, and is 0 for any
     * vendor not approved. That turns a pending vendor's NULL into 0. Reversible from
     * approval_status = 'pending' if ever needed.
     */
    private function vendorStatusAsSwitch(bool $apply): int
    {
        $where = "approval_status <> 'approved' AND (status IS NULL OR status <> 0)";

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c FROM vendors WHERE $where");
        }

        return DB::update("UPDATE vendors SET status = 0 WHERE $where");
    }

    private function payoutMethods(bool $apply): int
    {
        $where = 'm.vendor_id IS NULL AND m.store_id IS NOT NULL';

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c FROM disbursement_withdrawal_methods m JOIN stores s ON s.id = m.store_id WHERE $where");
        }

        return DB::update("UPDATE disbursement_withdrawal_methods m JOIN stores s ON s.id = m.store_id SET m.vendor_id = s.vendor_id WHERE $where");
    }

    private function employeeRoles(bool $apply): int
    {
        $where = 'r.vendor_id IS NULL AND r.store_id IS NOT NULL';

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c FROM employee_roles r JOIN stores s ON s.id = r.store_id WHERE $where");
        }

        return DB::update("UPDATE employee_roles r JOIN stores s ON s.id = r.store_id SET r.vendor_id = s.vendor_id WHERE $where");
    }

    private function employeeStores(bool $apply): int
    {
        // Only where the employee's store really belongs to the employee's vendor — a mismatched
        // row would otherwise grant access to a stranger's store.
        $source = '
            FROM vendor_employees e
            JOIN stores s ON s.id = e.store_id AND s.vendor_id = e.vendor_id
            WHERE NOT EXISTS (SELECT 1 FROM vendor_employee_stores p WHERE p.vendor_employee_id = e.id AND p.store_id = e.store_id)
        ';

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c $source");
        }

        return DB::affectingStatement("
            INSERT INTO vendor_employee_stores (vendor_employee_id, store_id, created_at, updated_at)
            SELECT e.id, e.store_id, NOW(), NOW() $source
        ");
    }

    private function vendorConfigs(bool $apply): int
    {
        $configs = (new StoreConfig)->getTable();

        // Service stores keep these switches in store_configs under their own names
        // (VendorSettingsMap); everyone else, Rental included, uses the store columns.
        $source = "
            FROM vendors v
            JOIN stores s ON s.id = (SELECT MIN(id) FROM stores WHERE vendor_id = v.id)
            LEFT JOIN `$configs` c ON c.store_id = s.id
            LEFT JOIN modules m ON m.id = s.module_id
            WHERE NOT EXISTS (SELECT 1 FROM vendor_configs vc WHERE vc.vendor_id = v.id)
        ";

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c $source");
        }

        return DB::affectingStatement("
            INSERT INTO vendor_configs
                (vendor_id, item_section, reviews_section, pos_system, self_delivery_system,
                 can_edit_order, website_builder_status, store_specific_hours, created_at, updated_at)
            SELECT v.id,
                IF(m.module_type = 'service', COALESCE(c.manage_service_setup, 1), s.item_section),
                IF(m.module_type = 'service', COALESCE(c.show_reviews_provider_panel, 1), s.reviews_section),
                s.pos_system,
                s.self_delivery_system,
                IF(m.module_type = 'service', COALESCE(c.can_edit_booking, 0), COALESCE(c.can_edit_order, 0)),
                COALESCE(c.website_builder_status, 0) > 0,
                0, NOW(), NOW()
            $source
        ");
    }

    private function vendorSchedules(bool $apply): int
    {
        $source = '
            FROM store_schedule ss
            JOIN stores s ON s.id = ss.store_id
            WHERE s.id = (SELECT MIN(id) FROM stores WHERE vendor_id = s.vendor_id)
              AND NOT EXISTS (SELECT 1 FROM vendor_schedules vs WHERE vs.vendor_id = s.vendor_id)
        ';

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c $source");
        }

        return DB::affectingStatement("
            INSERT INTO vendor_schedules (vendor_id, day, opening_time, closing_time, created_at, updated_at)
            SELECT s.vendor_id, ss.day, ss.opening_time, ss.closing_time, NOW(), NOW() $source
        ");
    }

    /**
     * Stores of an always-open module (ecommerce) keep their own round-the-clock hours and never
     * follow a vendor schedule (VendorSettingsService). follows_vendor_schedule defaulted to 1.
     */
    private function alwaysOpenStores(bool $apply): int
    {
        $types = collect(config('module'))->filter(fn ($cfg) => is_array($cfg) && ($cfg['always_open'] ?? false))->keys()->all();

        if ($types === []) {
            return 0;
        }

        $query = DB::table('stores')
            ->join('modules', 'modules.id', '=', 'stores.module_id')
            ->whereIn('modules.module_type', $types)
            ->where('stores.follows_vendor_schedule', 1);

        return $apply ? $query->update(['stores.follows_vendor_schedule' => 0]) : $query->count();
    }

    private function vendorNotificationSettings(bool $apply): int
    {
        $source = '
            FROM store_notification_settings n
            JOIN stores s ON s.id = n.store_id
            WHERE s.id = (SELECT MIN(id) FROM stores WHERE vendor_id = s.vendor_id)
              AND NOT EXISTS (SELECT 1 FROM vendor_notification_settings vn WHERE vn.vendor_id = s.vendor_id)
        ';

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c $source");
        }

        return DB::affectingStatement("
            INSERT INTO vendor_notification_settings
                (vendor_id, module_type, `key`, title, sub_title, mail_status, sms_status, push_notification_status, created_at, updated_at)
            SELECT s.vendor_id, n.module_type, n.`key`, n.title, n.sub_title, n.mail_status, n.sms_status, n.push_notification_status, NOW(), NOW()
            $source
        ");
    }

    private function vendorLocation(bool $apply): int
    {
        $where = 'v.zone_id IS NULL AND v.address IS NULL';

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c FROM vendors v JOIN stores s ON s.id = (SELECT MIN(id) FROM stores WHERE vendor_id = v.id) WHERE $where");
        }

        return DB::update("
            UPDATE vendors v
            JOIN stores s ON s.id = (SELECT MIN(id) FROM stores WHERE vendor_id = v.id)
            SET v.zone_id = s.zone_id, v.address = s.address, v.latitude = s.latitude, v.longitude = s.longitude
            WHERE $where
        ");
    }

    private function orderTransactionStores(bool $apply): int
    {
        if (! $apply) {
            return $this->count('SELECT COUNT(*) AS c FROM order_transactions ot JOIN orders o ON o.id = ot.order_id WHERE ot.store_id IS NULL AND o.store_id IS NOT NULL');
        }

        $bounds = DB::table('order_transactions')->whereNull('store_id')->selectRaw('MIN(id) AS lo, MAX(id) AS hi')->first();

        if ($bounds?->lo === null) {
            return 0;
        }

        $written = 0;

        // Ranges over the primary key keep each statement short; the dev dataset alone has 2M+ rows.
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
     * identity, so a second run, or one after Phase 6 created identities, changes nothing.
     */
    private function chatIdentityStores(bool $apply): int
    {
        $rows = DB::select('
            SELECT ui.id, ui.vendor_id FROM user_infos ui
            WHERE ui.vendor_id IS NOT NULL AND ui.store_id IS NULL
              AND EXISTS (SELECT 1 FROM stores s WHERE s.vendor_id = ui.vendor_id)
              AND NOT EXISTS (SELECT 1 FROM user_infos x WHERE x.vendor_id = ui.vendor_id AND x.store_id IS NOT NULL)
            ORDER BY ui.id');

        // One per vendor: should a vendor have two store-less rows, the oldest takes the store.
        $rows = collect($rows)->unique('vendor_id');

        if (! $apply) {
            return $rows->count();
        }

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
    private function adminThreads(bool $apply): int
    {
        $threads = $this->adminThreadsOnStoreIdentities();

        if (! $apply) {
            return count($threads);
        }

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

    private function disbursementDetails(bool $apply): int
    {
        $where = 'd.vendor_id IS NULL AND d.store_id IS NOT NULL';

        if (! $apply) {
            return $this->count("SELECT COUNT(*) AS c FROM disbursement_details d JOIN stores s ON s.id = d.store_id WHERE $where");
        }

        return DB::update("UPDATE disbursement_details d JOIN stores s ON s.id = d.store_id SET d.vendor_id = s.vendor_id WHERE $where");
    }

    /**
     * Every vendor must come out looking exactly as it did. Each check counts offenders; any
     * non-zero count fails the command so release day stops there.
     *
     * Text columns of different tables are compared as BINARY: stores and vendors carry
     * different collations on some installs, and a plain <> between them is a MySQL error.
     */
    private function verify(): bool
    {
        $configs = (new StoreConfig)->getTable();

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
            'configs differing from the single store (non-service)' => "
                SELECT COUNT(*) AS c FROM vendor_configs vc
                JOIN stores s ON s.vendor_id = vc.vendor_id
                LEFT JOIN `$configs` c ON c.store_id = s.id
                JOIN modules m ON m.id = s.module_id AND m.module_type <> 'service'
                WHERE (SELECT COUNT(*) FROM stores x WHERE x.vendor_id = vc.vendor_id) = 1
                  AND (vc.item_section <> s.item_section OR vc.reviews_section <> s.reviews_section
                       OR vc.pos_system <> s.pos_system OR vc.self_delivery_system <> s.self_delivery_system
                       OR vc.can_edit_order <> COALESCE(c.can_edit_order, 0))",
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

        $rows = [];
        $failed = false;

        foreach ($checks as $label => $sql) {
            $offenders = $sql === null ? count($this->adminThreadsOnStoreIdentities()) : $this->count($sql);
            $failed = $failed || $offenders > 0;
            $rows[] = [$label, $offenders, $offenders === 0 ? 'ok' : 'FAIL'];
        }

        $this->line('');
        $this->table(['Verification', 'Offenders', ''], $rows);

        if ($failed) {
            $this->error('Verification failed — see the rows above.');
        } else {
            $this->info('Verified: every vendor matches its single-store data.');
        }

        return ! $failed;
    }

    private function count(string $sql): int
    {
        return (int) (DB::selectOne($sql)->c ?? 0);
    }
}

