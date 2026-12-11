<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Seeds a performance dataset of about 10 million linked rows into a database of its own.
 *
 *   php artisan perf:seed --create              # copy the .env database to 6ammart_perf, then seed
 *   php artisan perf:seed                       # seed (or resume seeding) 6ammart_perf
 *   php artisan perf:seed --scale=0.01          # ~100k rows, for a quick look
 *   php artisan perf:seed --purge               # delete every synthetic row again
 *
 * It never writes to the database .env points at unless told to with --force: the PHPUnit suite
 * runs against that one, and several sweeps run out of memory on a dataset this size.
 *
 * Every synthetic row has `id >= 300000000`, so the demo rows copied from the source stay
 * recognisable and --purge can remove the rest without touching them. (6ammart_service holds an
 * older dataset at `id >= 200000000`; the two ranges do not overlap.)
 *
 * Rows are cloned from real demo rows and then overridden, so every NOT NULL column carries a
 * realistic value without this file having to know all 80-odd columns of `orders`. Every id is
 * a pure function of its position — store s owns items s*12…, order o's lines are o*2… — so
 * foreign keys always point at a real row, nothing has to be looked up while generating, and
 * an interrupted run resumes from the last complete batch.
 *
 * Inserts go through the query builder in batches sized to stay under MySQL's 65,535
 * placeholder limit, with foreign-key and unique checks off for the session. Model events never
 * fire, so personalisation, notifications and denormalised counters are not touched.
 */
class SeedPerfDataset extends Command
{
    protected $signature = 'perf:seed
        {--database=6ammart_perf : The database to seed}
        {--create : First copy the .env database (schema, foreign keys and demo rows) into --database}
        {--scale=1 : Size multiplier; 1 is about 10 million rows}
        {--only= : Comma-separated tables to seed, e.g. orders,order_details}
        {--purge : Delete every synthetic row instead of seeding}
        {--force : Allow --database to be the database .env points at}';

    protected $description = 'Seed (or purge) a ~10M-row synthetic performance dataset in a separate database';

    public const BASE = 300000000;

    /** Catalog medicines live this far above BASE so they never collide with store items. */
    private const CATALOG_OFFSET = 50000000;

    private const CONNECTION = 'perf';

    /** Placeholders per INSERT, kept under MySQL's limit of 65,535. */
    private const PLACEHOLDERS = 60000;

    private const ITEMS_PER_STORE = 12;

    private const LISTINGS_PER_PHARMACY = 40;

    private const LINES_PER_ORDER = 2;

    /** Out of every 20 orders, the first 8 get a review; all 8 are delivered (see orderStatus()). */
    private const REVIEWED_PER_20 = 8;

    /** Share of stores per module type, out of 20. */
    private const TYPE_WEIGHTS = ['grocery' => 7, 'food' => 5, 'ecommerce' => 4, 'pharmacy' => 4];

    private Connection $db;

    private int $vendors;

    private int $stores;

    private int $users;

    private int $catalog;

    private int $orders;

    private int $reviews;

    private int $now;

    /** @var list<string> module type per slot, cycled by store number */
    private array $pattern = [];

    /** @var array<string, int> */
    private array $moduleIds = [];

    /** @var array<string, list<int>> */
    private array $zoneIds = [];

    /** @var array<string, list<array{0:int,1:int}>> [category id, top category id] per module type */
    private array $categories = [];

    /** @var array<string, array<string, mixed>> */
    private array $templates = [];

    /** @var array<string, mixed> */
    private array $itemDetailsTemplate = [];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }

        $default = config('database.default');
        $source = (string) config("database.connections.{$default}.database");
        $target = (string) $this->option('database');

        if (! preg_match('/^[A-Za-z0-9_]+$/', $target)) {
            $this->error("Invalid database name: {$target}");

            return self::FAILURE;
        }
        if ($target === $source && ! $this->option('force')) {
            $this->error("{$target} is the database .env points at (the test suite uses it). Pass --force to seed it anyway.");

            return self::FAILURE;
        }

        if ($this->option('create')) {
            $this->copyDatabase($source, $target);
        }

        if (! DB::selectOne('SELECT COUNT(*) AS c FROM information_schema.schemata WHERE schema_name = ?', [$target])->c) {
            $this->error("Database {$target} does not exist. Run with --create to copy {$source} into it first.");

            return self::FAILURE;
        }

        Config::set('database.connections.'.self::CONNECTION, array_merge(config("database.connections.{$default}"), ['database' => $target]));
        DB::purge(self::CONNECTION);
        $this->db = DB::connection(self::CONNECTION);
        $this->db->disableQueryLog();
        $this->db->statement('SET SESSION foreign_key_checks = 0');
        $this->db->statement('SET SESSION unique_checks = 0');

        if ($this->option('purge')) {
            $this->purge();

            return self::SUCCESS;
        }

        $this->sizeFromScale((float) $this->option('scale'));
        $this->loadContext();
        $this->seed();

        return self::SUCCESS;
    }

    private function copyDatabase(string $source, string $target): void
    {
        $exists = DB::selectOne('SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = ?', [$target])->c;
        if ($exists) {
            $this->warn("{$target} already has tables — skipping the copy and seeding into it as it is.");

            return;
        }

        $collation = DB::selectOne('SELECT DEFAULT_COLLATION_NAME AS co FROM information_schema.schemata WHERE schema_name = ?', [$source])->co;
        DB::statement("CREATE DATABASE IF NOT EXISTS `{$target}` CHARACTER SET utf8mb4 COLLATE {$collation}");

        $tables = collect(DB::select('SELECT TABLE_NAME AS t FROM information_schema.tables WHERE table_schema = ? AND table_type = ? ORDER BY TABLE_NAME', [$source, 'BASE TABLE']))->pluck('t');
        $this->info("Copying {$tables->count()} tables from {$source} to {$target}…");

        // SHOW CREATE TABLE rather than CREATE TABLE … LIKE: LIKE drops foreign keys, and a perf
        // database without them would plan joins differently from the real one.
        DB::statement('SET SESSION foreign_key_checks = 0');
        $bar = $this->output->createProgressBar($tables->count());
        foreach ($tables as $table) {
            $create = array_values((array) DB::selectOne("SHOW CREATE TABLE `{$source}`.`{$table}`"))[1];
            DB::statement("USE `{$target}`");
            DB::statement($create);
            DB::statement("USE `{$source}`");

            // Generated columns cannot be inserted into, so name the others explicitly.
            $columns = collect(DB::select('SELECT COLUMN_NAME AS c FROM information_schema.columns WHERE table_schema = ? AND table_name = ? AND EXTRA NOT LIKE ? ORDER BY ORDINAL_POSITION', [$source, $table, '%GENERATED%']))
                ->map(fn ($r) => "`{$r->c}`")->implode(', ');
            DB::statement("INSERT INTO `{$target}`.`{$table}` ({$columns}) SELECT {$columns} FROM `{$source}`.`{$table}`");
            $bar->advance();
        }
        DB::statement('SET SESSION foreign_key_checks = 1');
        $bar->finish();
        $this->newLine(2);
    }

    private function sizeFromScale(float $scale): void
    {
        if ($scale <= 0) {
            throw new RuntimeException('--scale must be greater than 0.');
        }
        $n = fn (int $base, int $min = 1) => max($min, (int) round($base * $scale));

        $this->vendors = $n(40000);
        $this->stores = max($this->vendors, $n(50000));
        $this->users = $n(300000);
        $this->catalog = $n(20000, self::LISTINGS_PER_PHARMACY);
        $this->orders = $n(2500000, 20);
        $this->reviews = min($n(1000000), intdiv($this->orders, 20) * self::REVIEWED_PER_20);
        $this->now = time();

        if (self::BASE + $this->stores * self::ITEMS_PER_STORE >= self::BASE + self::CATALOG_OFFSET) {
            throw new RuntimeException('--scale is too large: store items would run into the catalog id range.');
        }
    }

    private function loadContext(): void
    {
        $activeZones = $this->db->table('zones')->where('status', 1)->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach (array_keys(self::TYPE_WEIGHTS) as $type) {
            $moduleId = $this->db->table('modules')->where('module_type', $type)->where('status', 1)->orderBy('id')->value('id');
            if (! $moduleId) {
                continue;
            }
            $zones = array_values(array_intersect(
                $this->db->table('module_zone')->where('module_id', $moduleId)->pluck('zone_id')->map(fn ($id) => (int) $id)->all(),
                $activeZones
            ));
            $categories = $this->db->table('categories')->where('module_id', $moduleId)->where('status', 1)->get(['id', 'parent_id'])
                ->map(fn ($c) => [(int) $c->id, (int) ($c->parent_id ?: $c->id)])->all();
            if (! $zones || ! $categories) {
                $this->warn("Skipping {$type}: no active zone serves module {$moduleId}, or it has no active category.");

                continue;
            }

            $this->moduleIds[$type] = (int) $moduleId;
            $this->zoneIds[$type] = $zones;
            $this->categories[$type] = $categories;
            $this->pattern = array_merge($this->pattern, array_fill(0, self::TYPE_WEIGHTS[$type], $type));
        }

        if (! $this->pattern) {
            throw new RuntimeException('No grocery, food, ecommerce or pharmacy module has an active zone and category to seed into.');
        }
        // Interleave the types so neighbouring stores (and so one vendor's stores) differ.
        $this->pattern = $this->interleave($this->pattern);

        $this->templates['vendors'] = $this->template('vendors', fn ($q) => $q->where('status', 1));
        $this->templates['users'] = $this->template('users', fn ($q) => $q->where('status', 1));
        $this->templates['store_configs'] = $this->template('store_configs');
        $this->templates['store_schedule'] = $this->template('store_schedule', null, ['store_id' => 0, 'day' => 0, 'opening_time' => '08:00:00', 'closing_time' => '23:00:00', 'created_at' => null, 'updated_at' => null]);
        foreach ($this->moduleIds as $type => $moduleId) {
            $this->templates["stores.{$type}"] = $this->template('stores', fn ($q) => $q->where('module_id', $moduleId)->where('status', 1));
            if ($type !== 'pharmacy') {
                $this->templates["items.{$type}"] = $this->template('items', fn ($q) => $q->where('module_id', $moduleId)->whereNotNull('store_id'));
            }
        }
        if (isset($this->moduleIds['pharmacy'])) {
            $pharmacy = $this->moduleIds['pharmacy'];
            $this->templates['items.catalog'] = $this->template('items', fn ($q) => $q->where('module_id', $pharmacy)->whereNull('store_id'), null, fn ($q) => $q->where('module_id', $pharmacy));
            $this->templates['pharmacy_store_items'] = $this->template('pharmacy_store_items', null, [
                'item_id' => 0, 'store_id' => 0, 'store_category_id' => null, 'price' => 0, 'discount' => 0, 'discount_type' => 'percent',
                'stock' => 0, 'maximum_cart_quantity' => null, 'variations' => '[]', 'status' => 1, 'recommended' => 0, 'created_at' => null, 'updated_at' => null,
            ]);
        }

        $order = $this->db->table('orders')->where('order_status', 'delivered')->whereNotNull('store_id')
            ->whereExists(fn ($q) => $q->from('order_details')->whereColumn('order_details.order_id', 'orders.id'))->orderBy('id')->first();
        if (! $order) {
            throw new RuntimeException('Needs at least one delivered order with details to clone orders from.');
        }
        $this->templates['orders'] = $this->stripId((array) $order);
        $this->templates['order_details'] = $this->stripId((array) $this->db->table('order_details')->where('order_id', $order->id)->first());
        $this->itemDetailsTemplate = json_decode((string) ($this->templates['order_details']['item_details'] ?? ''), true) ?: [];
        $this->templates['reviews'] = $this->template('reviews', null, [
            'item_id' => null, 'user_id' => 0, 'comment' => null, 'attachment' => '[]', 'rating' => 5, 'order_id' => null, 'created_at' => null,
            'updated_at' => null, 'item_campaign_id' => null, 'status' => 1, 'module_id' => 0, 'store_id' => null, 'reply' => null, 'review_id' => null, 'replied_at' => null,
        ]);
    }

    private function seed(): void
    {
        $only = array_filter(array_map('trim', explode(',', (string) $this->option('only'))));
        $want = fn (string $table) => ! $only || in_array($table, $only, true);

        $this->info(sprintf(
            'Planned: %s vendors, %s stores (%s), %s users, ~%s items, %s catalog medicines, ~%s listings, %s orders, %s order lines, %s reviews.',
            number_format($this->vendors), number_format($this->stores), implode('/', array_keys($this->moduleIds)), number_format($this->users),
            number_format($this->stores * self::ITEMS_PER_STORE), number_format(isset($this->moduleIds['pharmacy']) ? $this->catalog : 0),
            number_format(isset($this->moduleIds['pharmacy']) ? (int) ($this->stores * self::TYPE_WEIGHTS['pharmacy'] / 20) * self::LISTINGS_PER_PHARMACY : 0),
            number_format($this->orders), number_format($this->orders * self::LINES_PER_ORDER), number_format($this->reviews)
        ));
        $started = microtime(true);

        if ($want('vendors')) {
            $this->fill('vendors', $this->vendors, 1, 0, fn (int $v, int $id) => [$this->vendorRow($v, $id)]);
        }
        if ($want('users')) {
            $this->fill('users', $this->users, 1, 0, fn (int $u, int $id) => [$this->userRow($u, $id)]);
        }
        if ($want('stores')) {
            $this->fill('stores', $this->stores, 1, 0, fn (int $s, int $id) => [$this->storeRow($s, $id)]);
        }
        if ($want('store_configs')) {
            $this->fill('store_configs', $this->stores, 1, 0, fn (int $s, int $id) => [$this->row('store_configs', [
                'id' => $id, 'store_id' => self::BASE + $s, 'created_at' => $this->stamp(0), 'updated_at' => $this->stamp(0),
            ])]);
        }
        if ($want('store_schedule')) {
            $this->fill('store_schedule', $this->stores, 7, 0, fn (int $s, int $id) => array_map(fn (int $day) => $this->row('store_schedule', [
                'id' => $id + $day, 'store_id' => self::BASE + $s, 'day' => $day, 'opening_time' => '08:00:00', 'closing_time' => '23:00:00',
                'created_at' => $this->stamp(0), 'updated_at' => $this->stamp(0),
            ]), range(0, 6)));
        }
        if ($want('items')) {
            $this->fill('items', $this->stores, self::ITEMS_PER_STORE, 0, fn (int $s, int $id) => $this->storeItemRows($s, $id));
            if (isset($this->moduleIds['pharmacy'])) {
                $this->fill('items', $this->catalog, 1, self::CATALOG_OFFSET, fn (int $c, int $id) => [$this->catalogRow($c, $id)], 'items (catalog medicines)');
            }
        }
        if ($want('pharmacy_store_items') && isset($this->moduleIds['pharmacy'])) {
            $this->fill('pharmacy_store_items', $this->stores, self::LISTINGS_PER_PHARMACY, 0, fn (int $s, int $id) => $this->listingRows($s, $id));
        }
        if ($want('orders')) {
            $this->fill('orders', $this->orders, 1, 0, fn (int $o, int $id) => [$this->orderRow($o, $id)]);
        }
        if ($want('order_details')) {
            $this->fill('order_details', $this->orders, self::LINES_PER_ORDER, 0, fn (int $o, int $id) => $this->lineRows($o, $id));
        }
        if ($want('reviews')) {
            $this->fill('reviews', $this->reviews, 1, 0, fn (int $r, int $id) => [$this->reviewRow($r, $id)]);
        }

        $this->info(sprintf('Done in %.1f min. Run ANALYZE TABLE on the big tables if query plans look off.', (microtime(true) - $started) / 60));
    }

    /**
     * Inserts $units units of $perUnit rows each. Unit u owns ids BASE + $offset + (u-1)*$perUnit + 1
     * onward; batches are only flushed between units, so the highest id present marks the last
     * complete unit and a re-run carries on after it.
     */
    private function fill(string $table, int $units, int $perUnit, int $offset, callable $rowsFor, ?string $label = null): void
    {
        $first = self::BASE + $offset + 1;
        $last = self::BASE + $offset + $units * $perUnit;
        $max = (int) $this->db->table($table)->whereBetween('id', [$first, $last])->max('id');
        $start = $max ? intdiv($max - $first, $perUnit) + 2 : 1;

        $label ??= $table;
        if ($start > $units) {
            $this->line("  {$label}: already complete");

            return;
        }
        $this->line("  {$label}".($start > 1 ? ' (resuming at unit '.number_format($start).')' : ''));

        $bar = $this->output->createProgressBar($units);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s%/%estimated:-6s%');
        $bar->setProgress($start - 1);

        $buffer = [];
        $batch = null;
        for ($u = $start; $u <= $units; $u++) {
            foreach ($rowsFor($u, $first + ($u - 1) * $perUnit) as $row) {
                $buffer[] = $row;
            }
            $batch ??= $buffer ? max(1, intdiv(self::PLACEHOLDERS, count($buffer[0]))) : null;
            if ($batch && count($buffer) >= $batch) {
                $this->db->table($table)->insert($buffer);
                $buffer = [];
                $bar->setProgress($u);
            }
        }
        if ($buffer) {
            $this->db->table($table)->insert($buffer);
        }
        $bar->finish();
        $this->newLine();
    }

    private function vendorRow(int $v, int $id): array
    {
        return $this->row('vendors', [
            'id' => $id, 'f_name' => 'Perf', 'l_name' => "Vendor {$v}", 'phone' => sprintf('+9991%09d', $v),
            'email' => "perf.vendor{$v}@example.test", 'status' => 1, 'approval_status' => 'approved', 'denied_at' => null,
            'rejection_note' => null, 'auth_token' => null, 'firebase_token' => null, 'login_remember_token' => null, 'remember_token' => null,
            'zone_id' => $this->zoneIds[$this->storeType($v)][0], 'created_at' => $this->stamp($this->hash("vc{$v}") % 900), 'updated_at' => $this->stamp(0),
        ]);
    }

    private function userRow(int $u, int $id): array
    {
        $type = $this->pattern[$u % count($this->pattern)];

        return $this->row('users', [
            'id' => $id, 'tenant_id' => 0, 'sub_tenant_id' => 0, 'f_name' => 'Perf', 'l_name' => "User {$u}",
            'phone' => sprintf('+9990%09d', $u), 'email' => "perf.user{$u}@example.test", 'ref_code' => 'PF'.strtoupper(base_convert((string) $u, 10, 36)),
            'ref_by' => null, 'status' => 1, 'order_count' => 0, 'wallet_balance' => 0, 'loyalty_point' => 0, 'social_id' => null,
            'login_medium' => 'manual', 'cm_firebase_token' => null, 'temp_token' => null, 'remember_token' => null, 'user_context' => null,
            'interest' => null, 'module_ids' => null, 'zone_id' => $this->pick($this->zoneIds[$type], "uz{$u}"),
            'created_at' => $this->stamp($this->hash("uc{$u}") % 900), 'updated_at' => $this->stamp(0),
        ]);
    }

    private function storeRow(int $s, int $id): array
    {
        $type = $this->storeType($s);
        $template = $this->templates["stores.{$type}"];
        [$status, $approval, $suspended] = $this->storeState($s);
        $jitter = fn (string $key) => (($this->hash("{$key}{$s}") % 10000) - 5000) / 100000;

        return $this->row("stores.{$type}", [
            'id' => $id, 'name' => 'Perf '.ucfirst($type)." Store {$s}", 'phone' => sprintf('+9992%09d', $s),
            'email' => "perf.store{$s}@example.test", 'vendor_id' => self::BASE + $this->vendorOf($s), 'module_id' => $this->moduleIds[$type],
            'zone_id' => $this->zoneOf($s), 'slug' => "perf-store-{$s}",
            'latitude' => is_numeric($template['latitude'] ?? null) ? round((float) $template['latitude'] + $jitter('la'), 6) : ($template['latitude'] ?? null),
            'longitude' => is_numeric($template['longitude'] ?? null) ? round((float) $template['longitude'] + $jitter('lo'), 6) : ($template['longitude'] ?? null),
            'status' => $status, 'active' => 1, 'approval_status' => $approval, 'suspended_for_cash' => $suspended, 'paused_by_vendor' => 0,
            'approved_at' => $approval === 'approved' ? $this->stamp(400) : null, 'denied_at' => $approval === 'denied' ? $this->stamp(300) : null,
            'rejection_note' => null, 'store_business_model' => 'commission', 'package_id' => null, 'off_day' => ' ', 'featured' => (int) ($this->hash("sf{$s}") % 25 === 0),
            'order_count' => 0, 'total_order' => 0, 'pickup_zone_id' => null, 'area_id' => null, 'zip_code_id' => null, 'delivery' => 1, 'take_away' => 1,
            'follows_vendor_schedule' => 0, 'meta_title' => null, 'meta_description' => null, 'created_at' => $this->stamp(500 + $this->hash("sc{$s}") % 300), 'updated_at' => $this->stamp(0),
        ]);
    }

    private function storeItemRows(int $s, int $id): array
    {
        $type = $this->storeType($s);
        if ($type === 'pharmacy') {
            return [];
        }

        $rows = [];
        for ($j = 0; $j < self::ITEMS_PER_STORE; $j++) {
            [$category, $top] = $this->pick($this->categories[$type], "ic{$s}.{$j}");
            $rows[] = $this->row("items.{$type}", [
                'id' => $id + $j, 'name' => 'Perf '.ucfirst($type)." Item {$s}-{$j}", 'slug' => "perf-item-{$s}-{$j}",
                'description' => 'Synthetic item for performance testing.', 'store_id' => self::BASE + $s, 'module_id' => $this->moduleIds[$type],
                'category_id' => $category, 'top_category_id' => $top, 'category_ids' => $this->categoryIds($category, $top),
                'price' => $this->itemPrice($s, $j), 'discount' => $this->hash("id{$s}.{$j}") % 4 === 0 ? 10 : 0, 'discount_type' => 'percent',
                'stock' => 50 + $this->hash("is{$s}.{$j}") % 450, 'status' => 1, 'is_approved' => 1, 'store_category_id' => null, 'zone_id' => null,
                'variations' => '[]', 'choice_options' => '[]', 'food_variations' => '[]', 'add_ons' => '[]', 'attributes' => '[]',
                'order_count' => $this->hash("io{$s}.{$j}") % 500, 'avg_rating' => 0, 'rating_count' => 0, 'rating' => null,
                'recommended' => (int) ($this->hash("ir{$s}.{$j}") % 10 === 0), 'veg' => $this->hash("iv{$s}.{$j}") % 2, 'maximum_cart_quantity' => null,
                'created_at' => $this->stamp(450 + $this->hash("it{$s}.{$j}") % 300), 'updated_at' => $this->stamp(0),
            ]);
        }

        return $rows;
    }

    private function catalogRow(int $c, int $id): array
    {
        [$category, $top] = $this->pick($this->categories['pharmacy'], "cc{$c}");

        return $this->row('items.catalog', [
            'id' => $id, 'name' => "Perf Medicine {$c}", 'slug' => "perf-medicine-{$c}", 'description' => 'Synthetic medicine for performance testing.',
            'store_id' => null, 'module_id' => $this->moduleIds['pharmacy'], 'category_id' => $category, 'top_category_id' => $top,
            'category_ids' => $this->categoryIds($category, $top), 'price' => $this->price("c{$c}"), 'discount' => 0, 'discount_type' => 'percent',
            'stock' => 0, 'status' => 1, 'is_approved' => 1, 'store_category_id' => null, 'zone_id' => null,
            'variations' => '[]', 'choice_options' => '[]', 'food_variations' => '[]', 'add_ons' => '[]', 'attributes' => '[]',
            'order_count' => $this->hash("co{$c}") % 800, 'avg_rating' => 0, 'rating_count' => 0, 'rating' => null, 'recommended' => 0,
            'maximum_cart_quantity' => null, 'created_at' => $this->stamp(600), 'updated_at' => $this->stamp(0),
        ]);
    }

    private function listingRows(int $s, int $id): array
    {
        if ($this->storeType($s) !== 'pharmacy') {
            return [];
        }

        $rows = [];
        for ($j = 0; $j < self::LISTINGS_PER_PHARMACY; $j++) {
            $rows[] = $this->row('pharmacy_store_items', [
                'id' => $id + $j, 'item_id' => $this->listingItem($s, $j), 'store_id' => self::BASE + $s, 'store_category_id' => null,
                'price' => $this->listingPrice($s, $j), 'discount' => $this->hash("ld{$s}.{$j}") % 5 === 0 ? 5 + $this->hash("lp{$s}.{$j}") % 16 : 0,
                'discount_type' => 'percent', 'stock' => $this->hash("ls{$s}.{$j}") % 10 === 0 ? 0 : 10 + $this->hash("lq{$s}.{$j}") % 290,
                'maximum_cart_quantity' => null, 'variations' => '[]', 'status' => (int) ($this->hash("lt{$s}.{$j}") % 20 !== 0),
                'recommended' => (int) ($this->hash("lr{$s}.{$j}") % 10 === 0), 'created_at' => $this->stamp(450), 'updated_at' => $this->stamp(0),
            ]);
        }

        return $rows;
    }

    private function orderRow(int $o, int $id): array
    {
        $s = $this->orderStore($o);
        $type = $this->storeType($s);
        $status = $this->orderStatus($o);
        $subtotal = array_sum(array_map(fn ($line) => $line['price'] * $line['quantity'], $this->orderLines($o)));
        $tax = round($subtotal * 0.05, 2);
        $delivery = (float) (20 + $this->hash("od{$o}") % 60);
        $created = $this->orderCreated($o);
        $at = fn (int $minutes) => date('Y-m-d H:i:s', $created + $minutes * 60);
        $method = ['cash_on_delivery', 'digital_payment', 'wallet'][$this->hash("om{$o}") % 3];
        $paid = $status === 'delivered' || ($method !== 'cash_on_delivery' && ! in_array($status, ['failed', 'canceled'], true));

        return $this->row('orders', [
            'id' => $id, 'display_id' => (string) $id, 'user_id' => self::BASE + $this->orderUser($o), 'is_guest' => 0,
            'store_id' => self::BASE + $s, 'zone_id' => $this->zoneOf($s), 'module_id' => $this->moduleIds[$type],
            'order_amount' => round($subtotal + $tax + $delivery, 2), 'total_tax_amount' => $tax, 'delivery_charge' => $delivery,
            'original_delivery_charge' => $delivery, 'store_discount_amount' => 0, 'coupon_discount_amount' => 0, 'coupon_code' => null,
            'coupon_discount_title' => null, 'flash_admin_discount_amount' => 0, 'flash_store_discount_amount' => 0, 'happy_hour_id' => null,
            'bogo_discount_amount' => 0, 'bundle_discount_amount' => 0, 'extra_discount_amount' => 0, 'ref_bonus_amount' => 0, 'dm_tips' => 0,
            'additional_charge' => 0, 'extra_packaging_amount' => 0, 'partially_paid_amount' => 0, 'order_status' => $status,
            'payment_status' => $paid ? 'paid' : 'unpaid', 'payment_method' => $method, 'transaction_reference' => null,
            'order_type' => $this->hash("ot{$o}") % 10 === 0 ? 'take_away' : 'delivery', 'delivery_man_id' => null, 'dm_vehicle_id' => null,
            'otp' => (string) (1000 + $this->hash("oo{$o}") % 9000), 'schedule_at' => $at(0), 'scheduled' => 0, 'edited' => 0, 'checked' => 1,
            'is_hidden' => 0, 'is_pos' => 0, 'prescription_order' => 0, 'parent_order_id' => null, 'repeat_type' => null, 'cash_back_id' => null,
            'cancellation_reason' => $status === 'canceled' ? 'Synthetic cancellation' : null, 'canceled_by' => $status === 'canceled' ? 'customer' : null,
            'pending' => $at(0), 'accepted' => $this->reached($status, 1) ? $at(3) : null, 'confirmed' => $this->reached($status, 2) ? $at(5) : null,
            'processing' => $this->reached($status, 3) ? $at(8) : null, 'handover' => $this->reached($status, 4) ? $at(25) : null,
            'picked_up' => $this->reached($status, 5) ? $at(30) : null, 'delivered' => $this->reached($status, 6) ? $at(55) : null,
            'canceled' => $status === 'canceled' ? $at(10) : null, 'failed' => $status === 'failed' ? $at(40) : null,
            'refund_requested' => $status === 'refunded' ? $at(120) : null, 'refunded' => $status === 'refunded' ? $at(300) : null,
            'refund_request_canceled' => null, 'created_at' => $at(0), 'updated_at' => $at(60),
        ]);
    }

    private function lineRows(int $o, int $id): array
    {
        $created = date('Y-m-d H:i:s', $this->orderCreated($o));
        $s = $this->orderStore($o);

        $rows = [];
        foreach ($this->orderLines($o) as $k => $line) {
            $details = array_merge($this->itemDetailsTemplate, [
                'id' => $line['item_id'], 'name' => $line['name'], 'price' => $line['price'], 'store_id' => self::BASE + $s,
                'module_id' => $this->moduleIds[$this->storeType($s)], 'variations' => [], 'add_ons' => [], 'food_variations' => [],
            ]);
            $rows[] = $this->row('order_details', [
                'id' => $id + $k, 'order_id' => self::BASE + $o, 'item_id' => $line['item_id'], 'price' => $line['price'],
                'quantity' => $line['quantity'], 'tax_amount' => round($line['price'] * 0.05, 2), 'discount_on_item' => 0,
                'item_details' => json_encode($details), 'variation' => '[]', 'add_ons' => '[]', 'variant' => null, 'total_add_on_price' => 0,
                'item_campaign_id' => null, 'bogo_offer_id' => null, 'bogo_group_id' => null, 'is_free_item' => 0, 'bogo_free_value' => 0,
                'bundle_id' => null, 'bundle_group_id' => null, 'bundle_name' => null, 'prescription_offer_item_id' => null, 'addon_discount' => 0,
                'created_at' => $created, 'updated_at' => $created,
            ]);
        }

        return $rows;
    }

    private function reviewRow(int $r, int $id): array
    {
        // Review r belongs to the r-th order among the first REVIEWED_PER_20 of every 20, all delivered.
        $o = intdiv($r - 1, self::REVIEWED_PER_20) * 20 + (($r - 1) % self::REVIEWED_PER_20) + 1;
        $s = $this->orderStore($o);
        $h = $this->hash("rr{$o}") % 10;
        $stamp = date('Y-m-d H:i:s', $this->orderCreated($o) + 2 * 86400);

        return $this->row('reviews', [
            'id' => $id, 'item_id' => $this->orderLines($o)[0]['item_id'], 'user_id' => self::BASE + $this->orderUser($o),
            'order_id' => self::BASE + $o, 'store_id' => self::BASE + $s, 'module_id' => $this->moduleIds[$this->storeType($s)],
            'rating' => [1, 2, 3, 3, 4, 4, 4, 5, 5, 5][$h], 'comment' => "Synthetic review {$r}", 'attachment' => '[]', 'status' => 1,
            'item_campaign_id' => null, 'reply' => null, 'review_id' => null, 'replied_at' => null, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]);
    }

    /**
     * The lines of order o, derived from its number alone so orders and order_details agree
     * without a lookup: two distinct items (or listings) of the order's store.
     *
     * @return list<array{item_id:int, name:string, price:float, quantity:int}>
     */
    private function orderLines(int $o): array
    {
        $s = $this->orderStore($o);
        $pharmacy = $this->storeType($s) === 'pharmacy';
        $count = $pharmacy ? self::LISTINGS_PER_PHARMACY : self::ITEMS_PER_STORE;
        $j0 = $this->hash("l0{$o}") % $count;

        $lines = [];
        for ($k = 0; $k < self::LINES_PER_ORDER; $k++) {
            $j = ($j0 + $k * (1 + $this->hash("l1{$o}") % ($count - 1))) % $count;
            $lines[] = $pharmacy
                ? ['item_id' => $this->listingItem($s, $j), 'name' => 'Perf Medicine '.($this->listingItem($s, $j) - self::BASE - self::CATALOG_OFFSET), 'price' => $this->listingPrice($s, $j), 'quantity' => 1 + $this->hash("q{$o}.{$k}") % 3]
                : ['item_id' => self::BASE + ($s - 1) * self::ITEMS_PER_STORE + $j + 1, 'name' => 'Perf '.ucfirst($this->storeType($s))." Item {$s}-{$j}", 'price' => $this->itemPrice($s, $j), 'quantity' => 1 + $this->hash("q{$o}.{$k}") % 3];
        }

        return $lines;
    }

    private function storeType(int $s): string
    {
        return $this->pattern[$s % count($this->pattern)];
    }

    private function zoneOf(int $s): int
    {
        $zones = $this->zoneIds[$this->storeType($s)];

        return $zones[intdiv($s, count($this->pattern)) % count($zones)];
    }

    /** Consecutive stores share a vendor, so with 50k stores over 40k vendors a quarter of vendors run two, in different modules. */
    private function vendorOf(int $s): int
    {
        return (int) ceil($s * $this->vendors / $this->stores);
    }

    /**
     * 90% approved and live, 5% pending, 3% denied, 2% approved but suspended for the cash limit.
     *
     * @return array{0:int, 1:string, 2:int} status, approval_status, suspended_for_cash
     */
    private function storeState(int $s): array
    {
        $h = $this->hash("ss{$s}") % 100;

        return match (true) {
            $h < 90 => [1, 'approved', 0],
            $h < 95 => [0, 'pending', 0],
            $h < 98 => [0, 'denied', 0],
            default => [0, 'approved', 1],
        };
    }

    private function orderStore(int $o): int
    {
        return $this->hash("os{$o}") % $this->stores + 1;
    }

    private function orderUser(int $o): int
    {
        return $this->hash("ou{$o}") % $this->users + 1;
    }

    /** Over two years, weighted towards the recent months. */
    private function orderCreated(int $o): int
    {
        $span = 730 * 86400;
        $x = ($this->hash("oc{$o}") % 1000000) / 1000000;

        return $this->now - (int) ($span * $x * $x) - 3600;
    }

    /** By residue mod 20: 11 delivered (residues 0–10, which reviewRow relies on), then canceled, pending and the rest. */
    private function orderStatus(int $o): string
    {
        return match (($o - 1) % 20) {
            0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 => 'delivered',
            11, 12 => 'canceled',
            13, 14 => 'pending',
            15 => 'confirmed',
            16 => 'processing',
            17 => intdiv($o, 20) % 2 ? 'handover' : 'picked_up',
            18 => 'failed',
            default => 'refunded',
        };
    }

    /** Whether an order in $status went through step $step (1 accepted … 6 delivered). */
    private function reached(string $status, int $step): bool
    {
        $depth = ['pending' => 0, 'canceled' => 1, 'confirmed' => 2, 'processing' => 3, 'handover' => 4, 'picked_up' => 5, 'failed' => 5, 'delivered' => 6, 'refunded' => 6];

        return ($depth[$status] ?? 0) >= $step;
    }

    private function itemPrice(int $s, int $j): float
    {
        return $this->price("i{$s}.{$j}");
    }

    private function listingItem(int $s, int $j): int
    {
        return self::BASE + self::CATALOG_OFFSET + (($s * 37 + $j) % $this->catalog) + 1;
    }

    private function listingPrice(int $s, int $j): float
    {
        return $this->price("l{$s}.{$j}");
    }

    private function price(string $key): float
    {
        return 20 + ($this->hash("p{$key}") % 98000) / 100;
    }

    private function categoryIds(int $category, int $top): string
    {
        $ids = $top !== $category ? [$top, $category] : [$category];

        return json_encode(array_map(fn ($id, $i) => ['id' => (string) $id, 'position' => $i + 1], $ids, array_keys($ids)));
    }

    private function stamp(int $daysAgo): string
    {
        return date('Y-m-d H:i:s', $this->now - $daysAgo * 86400);
    }

    private function hash(string $key): int
    {
        return crc32($key);
    }

    private function pick(array $values, string $key): mixed
    {
        return $values[$this->hash($key) % count($values)];
    }

    /** The template row with only the overrides that are real columns, in the template's column order. */
    private function row(string $template, array $overrides): array
    {
        $base = $this->templates[$template];

        return array_replace($base, array_intersect_key($overrides, $base));
    }

    /**
     * @param  callable|null  $where  narrows the preferred template row
     * @param  array|null  $fallback  used when the table has no row at all
     * @param  callable|null  $looser  a wider query tried before giving up
     */
    private function template(string $table, ?callable $where = null, ?array $fallback = null, ?callable $looser = null): array
    {
        foreach (array_filter([$where, $looser, fn ($q) => $q]) as $scope) {
            $row = $scope($this->db->table($table)->where('id', '<', self::BASE))->orderBy('id')->first();
            if ($row) {
                return $this->stripId((array) $row);
            }
        }
        if ($fallback !== null) {
            return ['id' => null] + $fallback;
        }

        throw new RuntimeException("Needs at least one {$table} row to clone.");
    }

    private function stripId(array $row): array
    {
        return ['id' => null] + array_diff_key($row, ['id' => true]);
    }

    /** Spreads each type evenly over the cycle, e.g. GGGFF → GFGFG. */
    private function interleave(array $pattern): array
    {
        $positions = [];
        foreach (array_count_values($pattern) as $type => $count) {
            for ($i = 0; $i < $count; $i++) {
                $positions[] = [($i + 0.5) / $count, $type];
            }
        }
        usort($positions, fn ($a, $b) => $a[0] <=> $b[0]);

        return array_column($positions, 1);
    }

    private function purge(): void
    {
        // Children first, so the database is consistent even if this is interrupted.
        $tables = ['reviews', 'order_details', 'orders', 'pharmacy_store_items', 'items', 'store_schedule', 'store_configs', 'stores', 'users', 'vendors'];
        $total = 0;
        foreach ($tables as $table) {
            $deleted = 0;
            do {
                $n = $this->db->delete("DELETE FROM `{$table}` WHERE id >= ? LIMIT 50000", [self::BASE]);
                $deleted += $n;
            } while ($n > 0);
            $this->line(sprintf('  %-22s %s rows deleted', $table, number_format($deleted)));
            $total += $deleted;
        }
        $this->info('Purged '.number_format($total).' synthetic rows from '.$this->db->getDatabaseName().'.');
    }
}
