<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Bulk synthetic orders for load and performance testing -- never for a live marketplace.
 *
 * Every order belongs to a real store, customer and zone already in the database, carries the
 * status timestamps the order screens read, and gets order-wise / product-wise tax rows that add
 * up to its total_tax_amount, plus 1..LARGE_SEED_MAX_LINES order_details lines picked from that
 * store's own items (each with the item snapshot the order page reads), whose total is the order's
 * item amount. Food lines also pick options from the item's own food_variations (the option prices
 * add to the line price, as PlaceNewOrderTrait does) and sometimes some of its add-ons, whose cost
 * lands in total_add_on_price and the order amount. Grocery and ecommerce lines pick one of the
 * item's variation rows (items.variations, {type, price, stock}), whose price replaces the base
 * price -- the other of the two variation shapes (see CLAUDE.md). Rows go straight into the tables (no models, no events), so nothing is notified, no
 * wallet moves and no stock changes.
 *
 *   LARGE_SEED_CONFIRM=yes php artisan db:seed --class=LargeOrderSeeder --force
 *
 * Env knobs: LARGE_SEED_ORDERS (default 1000000), LARGE_SEED_TAXES (default 10000000, spread over
 * the seeded orders), LARGE_SEED_DAYS (default 365, how far back created_at reaches),
 * LARGE_SEED_BATCH (default 2000 orders per transaction), LARGE_SEED_MAX_LINES (default 4 item
 * lines per order).
 *
 * Every seeded order has order_note = self::MARKER, and the id range is printed at the end, so the
 * data can be removed again (see the printed DELETE statements).
 */
class LargeOrderSeeder extends Seeder
{
    public const MARKER = '[large-order-seeder]';

    /** Module types that place store orders; parcel, rental, ride-share and service do not. */
    private const ORDER_MODULE_TYPES = ['grocery', 'food', 'pharmacy', 'ecommerce'];

    /** Real 6amMart statuses, weighted roughly like a running marketplace. */
    private const STATUS_WEIGHTS = [
        'delivered' => 62, 'canceled' => 10, 'pending' => 6, 'confirmed' => 4, 'accepted' => 3,
        'processing' => 3, 'handover' => 2, 'picked_up' => 3, 'failed' => 3, 'refund_requested' => 1,
        'refunded' => 2, 'refund_request_canceled' => 1,
    ];

    /** The order the status timestamp columns are filled in; each status fills up to itself. */
    private const STATUS_TRAIL = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up', 'delivered'];

    /** Module types whose variations are {type, price, stock} rows rather than food option groups. */
    private const ROW_VARIATION_TYPES = ['grocery', 'ecommerce'];

    private const PAYMENT_WEIGHTS = ['cash_on_delivery' => 70, 'digital_payment' => 20, 'wallet' => 10];

    private array $statusPool = [];

    private array $paymentPool = [];

    /** [id, name, rate] rows from the server's own tax setup (TaxModule), or one 5 % VAT if it has none. */
    private array $taxes = [];

    private int $taxSetupId = 1;

    public function run(): void
    {
        if (env('LARGE_SEED_CONFIRM') !== 'yes') {
            throw new RuntimeException('LargeOrderSeeder writes millions of fake orders. Run it only on a staging/test database, with LARGE_SEED_CONFIRM=yes.');
        }

        DB::disableQueryLog();
        @set_time_limit(0);

        $orderTotal = max(1, (int) env('LARGE_SEED_ORDERS', 1000000));
        $taxTotal = max(0, (int) env('LARGE_SEED_TAXES', 10000000));
        $days = max(1, (int) env('LARGE_SEED_DAYS', 365));
        $batch = max(100, (int) env('LARGE_SEED_BATCH', 2000));
        $maxLines = max(1, (int) env('LARGE_SEED_MAX_LINES', 4));

        $this->statusPool = $this->weightedPool(self::STATUS_WEIGHTS);
        $this->paymentPool = $this->weightedPool(self::PAYMENT_WEIGHTS);

        $this->loadTaxSetup();
        [$stores, $itemsByStore, $addOns] = $this->loadStores();
        $userIds = DB::table('users')->where('status', 1)->inRandomOrder()->limit(50000)->pluck('id')->all();
        if (empty($userIds)) {
            throw new RuntimeException('No active customers (users.status = 1) to place the orders.');
        }
        $deliveryMenByZone = DB::table('delivery_men')->where('status', 1)->where('application_status', 'approved')
            ->get(['id', 'zone_id'])->groupBy('zone_id')->map(fn ($rows) => $rows->pluck('id')->all())->all();

        $firstOrderId = (int) DB::table('orders')->max('id') + 1;
        $nextTaxId = (int) DB::table('order_taxes')->max('id') + 1;
        $firstTaxId = $nextTaxId;
        $nextDetailId = (int) DB::table('order_details')->max('id') + 1;
        $firstDetailId = $nextDetailId;

        // Spread the tax rows evenly: every order gets $base rows, the first $extra orders one more.
        $base = intdiv($taxTotal, $orderTotal);
        $extra = $taxTotal % $orderTotal;

        $this->command->info(sprintf(
            'Seeding %s orders (ids from %d) and %s tax rows across %d stores, %d customers, last %d days.',
            number_format($orderTotal), $firstOrderId, number_format($taxTotal), count($stores), count($userIds), $days
        ));

        $now = time();
        $started = microtime(true);
        $storeCount = count($stores);
        $userCount = count($userIds);

        for ($done = 0; $done < $orderTotal; $done += $batch) {
            $size = min($batch, $orderTotal - $done);
            $orders = [];
            $taxes = [];
            $details = [];

            for ($k = 0; $k < $size; $k++) {
                $n = $done + $k;
                $id = $firstOrderId + $n;
                $store = $stores[mt_rand(0, $storeCount - 1)];
                $status = $this->statusPool[mt_rand(0, count($this->statusPool) - 1)];
                $payment = $this->paymentPool[mt_rand(0, count($this->paymentPool) - 1)];
                $created = $now - mt_rand(0, $days * 86400);
                $orderType = mt_rand(1, 100) <= 90 ? 'delivery' : 'take_away';
                $storeItems = $itemsByStore[$store->id] ?? [];
                $lines = $this->detailLines($storeItems, $maxLines, $store->module_type, $addOns);
                $itemsAmount = $lines ? array_sum(array_column($lines, 'line_total')) : mt_rand(2000, 500000) / 100;
                $deliveryCharge = $orderType === 'delivery' ? mt_rand(2000, 12000) / 100 : 0;

                $taxRows = $base + ($n < $extra ? 1 : 0);
                $orderTax = 0.0;
                for ($t = 0; $t < $taxRows; $t++) {
                    $row = $this->taxRow($nextTaxId++, $id, $store, $lines ? array_column($lines, 'item_id') : [], $itemsAmount / max(1, $taxRows), $t === 0, $created);
                    $orderTax += $row['tax_amount'];
                    $taxes[] = $row;
                }

                foreach ($lines as $line) {
                    $details[] = $this->detailRow($nextDetailId++, $id, $line, $itemsAmount > 0 ? $orderTax * $line['line_total'] / $itemsAmount : 0, $created);
                }

                $orders[] = $this->orderRow($id, $store, $userIds[mt_rand(0, $userCount - 1)], $status, $payment, $orderType,
                    $created, round($itemsAmount + $deliveryCharge + $orderTax, 2), round($orderTax, 2), $deliveryCharge,
                    $deliveryMenByZone[$store->zone_id] ?? []);
            }

            DB::transaction(function () use ($orders, $taxes, $details) {
                foreach (array_chunk($orders, 1000) as $chunk) {
                    DB::table('orders')->insert($chunk);
                }
                foreach (array_chunk($details, 2000) as $chunk) {
                    DB::table('order_details')->insert($chunk);
                }
                foreach (array_chunk($taxes, 2500) as $chunk) {
                    DB::table('order_taxes')->insert($chunk);
                }
            });

            $finished = $done + $size;
            $rate = $finished / max(0.001, microtime(true) - $started);
            $this->command->info(sprintf('%s / %s orders  (%d/s, about %d min left)',
                number_format($finished), number_format($orderTotal), $rate, ($orderTotal - $finished) / max(1, $rate) / 60));
        }

        $lastOrderId = $firstOrderId + $orderTotal - 1;
        $this->command->info("Done. Orders {$firstOrderId}-{$lastOrderId}, order_details {$firstDetailId}-".($nextDetailId - 1).", order_taxes {$firstTaxId}-".($nextTaxId - 1).'.');
        $this->command->info('Next: php artisan cache:clear  (cached counts would otherwise hide the new orders for a while)');
        $this->command->warn('To remove this data later:');
        $this->command->line("  DELETE FROM order_details WHERE order_id BETWEEN {$firstOrderId} AND {$lastOrderId} AND id >= {$firstDetailId};");
        $this->command->line("  DELETE FROM order_taxes WHERE order_id BETWEEN {$firstOrderId} AND {$lastOrderId} AND order_type = 'App\\\\Models\\\\Order';");
        $this->command->line("  DELETE FROM orders WHERE id BETWEEN {$firstOrderId} AND {$lastOrderId} AND order_note = '".self::MARKER."';");
    }

    private function loadTaxSetup(): void
    {
        if (DB::getSchemaBuilder()->hasTable('taxes')) {
            $this->taxes = DB::table('taxes')->where('is_active', 1)->get(['id', 'name', 'tax_rate'])
                ->map(fn ($t) => [(int) $t->id, $t->name, (float) $t->tax_rate])->all();
        }
        if (empty($this->taxes)) {
            $this->taxes = [[1, 'VAT', 5.0]];
        }

        if (DB::getSchemaBuilder()->hasTable('system_tax_setups')) {
            $this->taxSetupId = (int) (DB::table('system_tax_setups')->where('is_active', 1)->where('tax_payer', 'vendor')
                ->orderByDesc('is_default')->value('id') ?? 1);
        }
    }

    /**
     * Approved, active stores in modules that place store orders, plus up to 20 approved items each
     * for the order lines. When any store has items, stores without any are left out, so every
     * order gets lines.
     */
    private function loadStores(): array
    {
        $stores = DB::table('stores')
            ->join('modules', 'modules.id', '=', 'stores.module_id')
            ->whereIn('modules.module_type', self::ORDER_MODULE_TYPES)
            ->where('modules.status', 1)
            ->where('stores.status', 1)
            ->whereNotNull('stores.zone_id')
            ->get(['stores.id', 'stores.module_id', 'stores.zone_id', 'stores.latitude', 'stores.longitude', 'modules.module_type'])
            ->all();

        if (empty($stores)) {
            throw new RuntimeException('No active store in an active grocery/food/pharmacy/ecommerce module to place the orders in.');
        }

        $itemsByStore = [];
        $columns = array_values(array_intersect(DB::getSchemaBuilder()->getColumnListing('items'),
            ['id', 'name', 'description', 'image', 'category_id', 'category_ids', 'price', 'tax', 'discount', 'discount_type', 'veg', 'unit_id', 'store_id', 'module_id', 'food_variations', 'add_ons', 'variations']));
        foreach (array_chunk(array_column($stores, 'id'), 1000) as $ids) {
            // ROW_NUMBER keeps the read to 20 items a store however big the catalogue is.
            $ranked = DB::table('items')->whereIn('store_id', $ids)->where('status', 1)->where('price', '>', 0)
                ->select($columns)->selectRaw('ROW_NUMBER() OVER (PARTITION BY store_id ORDER BY id) AS seed_rank');
            DB::query()->fromSub($ranked, 'ranked')->where('seed_rank', '<=', 20)->get()
                ->each(function ($item) use (&$itemsByStore) {
                    unset($item->seed_rank);
                    $itemsByStore[$item->store_id][] = $item;
                });
        }

        if (! empty($itemsByStore)) {
            $stores = array_values(array_filter($stores, fn ($store) => isset($itemsByStore[$store->id])));
        }

        // Add-ons by id, for the food stores only; an item lists the ids it offers in items.add_ons.
        $addOns = [];
        $foodStoreIds = array_column(array_filter($stores, fn ($store) => $store->module_type === 'food'), 'id');
        if ($foodStoreIds && DB::getSchemaBuilder()->hasTable('add_ons')) {
            foreach (array_chunk($foodStoreIds, 1000) as $ids) {
                DB::table('add_ons')->whereIn('store_id', $ids)->where('status', 1)->get(['id', 'name', 'price'])
                    ->each(function ($addOn) use (&$addOns) {
                        $addOns[(int) $addOn->id] = $addOn;
                    });
            }
        }

        return [$stores, $itemsByStore, $addOns];
    }

    private function orderRow(int $id, object $store, int $userId, string $status, string $payment, string $orderType,
        int $created, float $amount, float $tax, float $deliveryCharge, array $deliveryMen): array
    {
        $at = fn (int $ts) => date('Y-m-d H:i:s', $ts);

        // Fill each status timestamp up to the one reached; the side branches hang off a point in the trail.
        $stamps = array_fill_keys(['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up', 'delivered',
            'canceled', 'failed', 'refund_requested', 'refunded', 'refund_request_canceled'], null);
        $reached = match ($status) {
            'canceled' => 'confirmed',
            'failed' => 'pending',
            'refund_requested', 'refunded', 'refund_request_canceled' => 'delivered',
            default => $status,
        };
        $ts = $created;
        foreach (self::STATUS_TRAIL as $step) {
            $stamps[$step] = $at($ts);
            if ($step === $reached) {
                break;
            }
            $ts = min($ts + mt_rand(120, 900), time());
        }
        if (in_array($status, ['canceled', 'failed'], true)) {
            $stamps[$status] = $at($ts = min($ts + mt_rand(60, 600), time()));
        }
        if (in_array($status, ['refund_requested', 'refunded', 'refund_request_canceled'], true)) {
            $stamps['refund_requested'] = $at($ts = min($ts + mt_rand(3600, 86400), time()));
            if ($status !== 'refund_requested') {
                $stamps[$status] = $at($ts = min($ts + mt_rand(3600, 86400), time()));
            }
        }

        $paid = $payment !== 'cash_on_delivery' || in_array($status, ['delivered', 'refund_requested', 'refunded', 'refund_request_canceled'], true);
        $hasRider = $orderType === 'delivery' && ! empty($deliveryMen)
            && in_array($reached, ['accepted', 'confirmed', 'processing', 'handover', 'picked_up', 'delivered'], true);

        return array_merge($stamps, [
            'id' => $id,
            'display_id' => (string) $id,
            'user_id' => $userId,
            'store_id' => $store->id,
            'module_id' => $store->module_id,
            'zone_id' => $store->zone_id,
            'order_amount' => $amount,
            'total_tax_amount' => $tax,
            'delivery_charge' => $deliveryCharge,
            'original_delivery_charge' => $deliveryCharge,
            'payment_method' => $payment,
            'payment_status' => $paid ? 'paid' : 'unpaid',
            'order_status' => $status,
            'order_type' => $orderType,
            'delivery_man_id' => $hasRider ? $deliveryMen[mt_rand(0, count($deliveryMen) - 1)] : null,
            'checked' => 1,
            'schedule_at' => $at($created),
            'otp' => (string) mt_rand(1000, 9999),
            'distance' => $orderType === 'delivery' ? mt_rand(500, 9000) : 0,
            'order_note' => self::MARKER,
            'delivery_address' => $orderType === 'delivery' ? json_encode([
                'contact_person_name' => 'Customer '.$userId,
                'contact_person_number' => '+8801'.mt_rand(100000000, 999999999),
                'address_type' => 'others',
                'address' => 'Seeded address '.$id,
                'latitude' => (string) ((float) $store->latitude + mt_rand(-3000, 3000) / 100000),
                'longitude' => (string) ((float) $store->longitude + mt_rand(-3000, 3000) / 100000),
            ]) : null,
            'created_at' => $at($created),
            'updated_at' => $at($ts),
        ]);
    }

    /** 1..$maxLines distinct items from the store, each with a quantity and its line total. */
    private function detailLines(array $items, int $maxLines, string $moduleType, array $addOns): array
    {
        if (empty($items)) {
            return [];
        }

        $picked = (array) array_rand($items, min(count($items), mt_rand(1, $maxLines)));
        $lines = [];
        foreach ($picked as $index) {
            $item = $items[$index];
            $quantity = mt_rand(1, 100) <= 75 ? 1 : mt_rand(2, 4);
            $isFood = $moduleType === 'food';
            [$variation, $optionPrice] = $isFood ? $this->pickFoodVariation($item->food_variations ?? null) : [[], 0.0];
            [$lineAddOns, $addOnTotal] = $isFood ? $this->pickAddOns($item->add_ons ?? null, $addOns) : [[], 0.0];
            // food: options ADD to the base price; grocery/ecommerce: the chosen row's price REPLACES it.
            $unitPrice = round((float) $item->price + $optionPrice, 2);
            if (in_array($moduleType, self::ROW_VARIATION_TYPES, true) && ($row = $this->pickVariationRow($item->variations ?? null))) {
                $variation = [$row];
                $unitPrice = round((float) $row['price'], 2);
            }

            $snapshot = clone $item;
            unset($snapshot->food_variations, $snapshot->add_ons, $snapshot->variations);

            $lines[] = [
                'item_id' => (int) $item->id,
                'item' => $snapshot,
                'price' => $unitPrice,
                'quantity' => $quantity,
                'variation' => $variation,
                'add_ons' => $lineAddOns,
                'total_add_on_price' => $addOnTotal,
                // Add-ons carry their own quantity and are not multiplied by the item quantity.
                'line_total' => round($unitPrice * $quantity + $addOnTotal, 2),
            ];
        }

        return $lines;
    }

    /**
     * Picks options the way a customer would: every required group, and about half of the
     * optional ones; a single-choice group gets one value, a multi-choice group between its min and
     * max. Returns the chosen groups (food shape, chosen values only) and their summed optionPrice.
     */
    private function pickFoodVariation(?string $json): array
    {
        $groups = json_decode((string) $json, true);
        if (! is_array($groups)) {
            return [[], 0.0];
        }

        $chosen = [];
        $price = 0.0;
        foreach ($groups as $group) {
            $values = array_values(array_filter($group['values'] ?? [], fn ($v) => isset($v['label'])));
            $required = in_array($group['required'] ?? 'off', ['on', '1', 1, true], true);
            if (! $values || (! $required && mt_rand(0, 1) === 0)) {
                continue;
            }

            if (($group['type'] ?? 'single') === 'multi') {
                $min = max(1, (int) ($group['min'] ?? 1));
                $max = max($min, (int) ($group['max'] ?? count($values)));
                $count = min(count($values), mt_rand($min, $max));
            } else {
                $count = 1;
            }

            $picked = array_map(fn ($i) => $values[$i], (array) array_rand($values, $count));
            $price += array_sum(array_map(fn ($v) => (float) ($v['optionPrice'] ?? 0), $picked));
            $chosen[] = array_intersect_key($group, array_flip(['name', 'type', 'min', 'max', 'required'])) + [
                'values' => array_map(fn ($v) => ['label' => $v['label'], 'optionPrice' => (string) ($v['optionPrice'] ?? 0)], $picked),
            ];
        }

        return [$chosen, $price];
    }

    /**
     * One of the item's variation rows, preferring rows still in stock, or null when the item has
     * none (it is then ordered at its base price with no variation, as such items are).
     */
    private function pickVariationRow(?string $json): ?array
    {
        $rows = array_values(array_filter((array) json_decode((string) $json, true),
            fn ($row) => is_array($row) && isset($row['type'], $row['price']) && (float) $row['price'] > 0));
        if (! $rows) {
            return null;
        }

        $inStock = array_values(array_filter($rows, fn ($row) => (int) ($row['stock'] ?? 1) > 0));
        $pool = $inStock ?: $rows;
        $row = $pool[mt_rand(0, count($pool) - 1)];

        return ['type' => (string) $row['type'], 'price' => (float) $row['price'], 'stock' => (int) ($row['stock'] ?? 0)];
    }

    /** About half the time, one or two of the add-ons the item offers, each with quantity 1-2. */
    private function pickAddOns(?string $json, array $addOns): array
    {
        $offered = array_values(array_filter(array_map('intval', (array) json_decode((string) $json, true)), fn ($id) => isset($addOns[$id])));
        if (! $offered || mt_rand(0, 1) === 0) {
            return [[], 0.0];
        }

        $lines = [];
        $total = 0.0;
        foreach ((array) array_rand(array_flip($offered), min(count($offered), mt_rand(1, 2))) as $id) {
            $addOn = $addOns[$id];
            $quantity = mt_rand(1, 2);
            $lines[] = ['id' => (int) $addOn->id, 'name' => $addOn->name, 'price' => (float) $addOn->price, 'quantity' => $quantity, 'category_id' => null];
            $total += (float) $addOn->price * $quantity;
        }

        return [$lines, round($total, 2)];
    }

    /**
     * One order_details line. item_details is a trimmed snapshot of the item (the order page reads
     * its id and name; the live item supplies the image). variation/add_ons are empty lists except on
     * food lines, which use the food shape: [{name, type, min, max, required, values:[{label, optionPrice}]}]
     * and [{id, name, price, quantity, category_id}], and grocery/ecommerce lines, whose variation
     * is the one chosen row: [{type, price, stock}].
     */
    private function detailRow(int $id, int $orderId, array $line, float $tax, int $created): array
    {
        $at = date('Y-m-d H:i:s', $created);

        return [
            'id' => $id,
            'item_id' => $line['item_id'],
            'order_id' => $orderId,
            'price' => $line['price'],
            'item_details' => json_encode($line['item']),
            'variation' => json_encode($line['variation']),
            'add_ons' => json_encode($line['add_ons']),
            'variant' => null,
            'discount_on_item' => 0,
            'discount_type' => 'amount',
            'quantity' => $line['quantity'],
            'tax_amount' => round($tax, 2),
            'total_add_on_price' => $line['total_add_on_price'],
            'category_id' => $line['item']->category_id ?? null,
            'discount_on_product_by' => 'vendor',
            'created_at' => $at,
            'updated_at' => $at,
        ];
    }

    /** The first row of an order is an order-wise tax; the rest are product-wise on that store's items. */
    private function taxRow(int $id, int $orderId, object $store, array $itemIds, float $base, bool $orderWise, int $created): array
    {
        [$taxId, $taxName, $rate] = $this->taxes[mt_rand(0, count($this->taxes) - 1)];
        $before = round($base, 2);
        $amount = round($before * $rate / 100, 2);
        $productWise = ! $orderWise && ! empty($itemIds);
        $at = date('Y-m-d H:i:s', $created);

        return [
            'id' => $id,
            'tax_name' => $taxName,
            'tax_type' => $productWise ? 'product_wise' : 'order_wise',
            'tax_on' => 'basic',
            'tax_rate' => $rate,
            'tax_amount' => $amount,
            'before_tax_amount' => $before,
            'after_tax_amount' => $before + $amount,
            'tax_payer' => 'vendor',
            'order_id' => $orderId,
            'order_type' => 'App\\Models\\Order',
            'quantity' => 1,
            'tax_id' => $taxId,
            'taxable_id' => $productWise ? $itemIds[mt_rand(0, count($itemIds) - 1)] : null,
            'taxable_type' => $productWise ? 'App\\Models\\Item' : null,
            'store_id' => $store->id,
            'store_type' => 'App\\Models\\Store',
            'system_tax_setup_id' => $this->taxSetupId,
            'created_at' => $at,
            'updated_at' => $at,
        ];
    }

    private function weightedPool(array $weights): array
    {
        $pool = [];
        foreach ($weights as $value => $weight) {
            array_push($pool, ...array_fill(0, $weight, $value));
        }

        return $pool;
    }
}
