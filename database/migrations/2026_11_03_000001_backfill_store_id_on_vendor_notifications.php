<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * QA Vendor-49: an old order notification had no store to switch to, so following it landed on the
 * Business dashboard instead of the order.
 *
 * `user_notifications.store_id` arrived with multi-store and was first written on 14 Oct 2026.
 * Every row since has it; the ones before do not, and `VendorNotificationTarget::storeId()` reads
 * that column as the authority -- a null means "about the business", which for an order row is
 * simply wrong. The order id was always in `data`, so the store is recoverable.
 *
 * Done as a backfill rather than a lookup at read time on purpose: the feed renders twenty rows a
 * page and resolves the store for each, so deriving it there would be twenty extra queries per
 * page, for ever, to paper over a fixed-size set of old rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        $updated = 0;

        DB::table('user_notifications')
            ->whereNotNull('vendor_id')
            ->whereNull('store_id')
            ->orderBy('id')
            ->chunkById(500, function ($rows) use (&$updated) {
                foreach ($rows as $row) {
                    $orderId = $this->orderId($row->data);

                    if ($orderId === null) {
                        continue;
                    }

                    // The store has to belong to the vendor the notification was sent to. On a
                    // long-lived install a store can change hands, and pointing someone at a store
                    // they no longer own would have StoreContext refuse them -- a 403 instead of
                    // the dashboard, which is worse than what this fixes. Those rows stay null.
                    $storeId = DB::table('orders')
                        ->join('stores', 'stores.id', '=', 'orders.store_id')
                        ->where('orders.id', $orderId)
                        ->where('stores.vendor_id', $row->vendor_id)
                        ->value('orders.store_id');

                    if ($storeId === null) {
                        continue;
                    }

                    DB::table('user_notifications')->where('id', $row->id)->update(['store_id' => $storeId]);
                    $updated++;
                }
            });

        if ($updated > 0) {
            echo "  backfilled store_id on {$updated} vendor notifications".PHP_EOL;
        }
    }

    /** The order a row is about, or null when it names none or names something else. */
    private function orderId(mixed $data): ?int
    {
        $decoded = is_array($data) ? $data : json_decode((string) $data, true);

        if (! is_array($decoded)) {
            return null;
        }

        // Only rows that are actually about an order. A subscription, advertisement or zone
        // notice belongs to no store and must keep its null -- that is what sends it to the
        // Business level, which is where it belongs.
        if (! in_array($decoded['type'] ?? null, ['new_order', 'order_status'], true)) {
            return null;
        }

        $orderId = $decoded['order_id'] ?? null;

        // `order_id` is written as '' rather than null when there is no order.
        return filled($orderId) && is_numeric($orderId) ? (int) $orderId : null;
    }

    public function down(): void
    {
        // Not reversible: which rows were null before is not recorded, and clearing the column
        // would take the working ones with it.
    }
};
