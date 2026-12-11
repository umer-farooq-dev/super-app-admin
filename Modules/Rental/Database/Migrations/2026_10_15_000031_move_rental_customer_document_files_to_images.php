<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration 000014 first created `rental_customer_documents` with `front_image` / `back_image`, then
 * was edited in place to hold 1–4 files in `images`. Its `hasTable` guard skips a database that
 * already ran the first version, so that table never got `images` and every document save failed.
 *
 * This brings such a table to the current shape: the front and back files become the first entries
 * of `images` ([{"name": "...", "type": "image|pdf"}]) and the two old columns go. A table created
 * by the current 000014 has no `front_image` and is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rental_customer_documents') || ! Schema::hasColumn('rental_customer_documents', 'front_image')) {
            return;
        }

        if (! Schema::hasColumn('rental_customer_documents', 'images')) {
            Schema::table('rental_customer_documents', function (Blueprint $table) {
                $table->text('images')->nullable()->after('expiry_date');
            });
        }

        DB::table('rental_customer_documents')->select('id', 'front_image', 'back_image')->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    $files = array_map(fn ($name) => [
                        'name' => $name,
                        'type' => strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf' ? 'pdf' : 'image',
                    ], array_values(array_filter([$row->front_image, $row->back_image])));

                    DB::table('rental_customer_documents')->where('id', $row->id)->update(['images' => json_encode($files)]);
                }
            });

        Schema::table('rental_customer_documents', function (Blueprint $table) {
            $table->dropColumn(['front_image', 'back_image']);
        });

        // Same column as a table created by the current 000014.
        Schema::table('rental_customer_documents', function (Blueprint $table) {
            $table->text('images')->nullable(false)->change();
        });
    }

    /** Nothing to undo: the old columns only ever existed on dev databases, and 000014's down drops the table. */
    public function down(): void
    {
    }
};
