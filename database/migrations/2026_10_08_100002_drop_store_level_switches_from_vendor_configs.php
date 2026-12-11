<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Item setup, reviews, POS, store-managed delivery and edit-order go back to being **store**
 * settings: two shops of one vendor can genuinely differ — one has a POS terminal, the other does
 * not. Only the website-builder switch stays a vendor-wide decision (decision #24), alongside
 * store_specific_hours, which is a permission rather than a copied value.
 *
 * The store columns these were mirrored into (stores.item_section, stores.reviews_section,
 * stores.pos_system, stores.self_delivery_system, store_configs.can_edit_order and the Service
 * module's own names) are untouched — they were always the read path and are now the only copy, so
 * no store changes behaviour when these five columns go.
 */
return new class extends Migration
{
    private const DROPPED = [
        'item_section',
        'reviews_section',
        'pos_system',
        'self_delivery_system',
        'can_edit_order',
    ];

    public function up(): void
    {
        $present = array_values(array_filter(
            self::DROPPED,
            fn (string $column) => Schema::hasColumn('vendor_configs', $column)
        ));

        if ($present === []) {
            return;
        }

        Schema::table('vendor_configs', function (Blueprint $table) use ($present) {
            $table->dropColumn($present);
        });
    }

    /**
     * Brings the columns back with their original defaults. The values are not restored — the
     * store columns hold them, and 2026_10_08_100001 rebuilds a vendor config from the store.
     */
    public function down(): void
    {
        Schema::table('vendor_configs', function (Blueprint $table) {
            if (! Schema::hasColumn('vendor_configs', 'item_section')) {
                $table->boolean('item_section')->default(true)->after('vendor_id');
            }
            if (! Schema::hasColumn('vendor_configs', 'reviews_section')) {
                $table->boolean('reviews_section')->default(true)->after('item_section');
            }
            if (! Schema::hasColumn('vendor_configs', 'pos_system')) {
                $table->boolean('pos_system')->default(false)->after('reviews_section');
            }
            if (! Schema::hasColumn('vendor_configs', 'self_delivery_system')) {
                $table->boolean('self_delivery_system')->default(false)->after('pos_system');
            }
            if (! Schema::hasColumn('vendor_configs', 'can_edit_order')) {
                $table->boolean('can_edit_order')->default(false)->after('self_delivery_system');
            }
        });
    }
};
