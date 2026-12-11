<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each store is approved on its own (plan §2.1). Until now a store's approval was read off its
 * vendor's status, so denying one store locked the owner out of every store.
 *
 * follows_vendor_schedule marks a store whose opening hours are copied from the vendor's common
 * schedule (plan §2.3). It defaults to 1 so an existing store keeps the hours it has — the data
 * migration copies those hours up to the vendor first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stores')) {
            return;
        }

        Schema::table('stores', function (Blueprint $table) {
            if (! Schema::hasColumn('stores', 'approval_status')) {
                $table->string('approval_status', 20)->nullable()->index();
            }
            if (! Schema::hasColumn('stores', 'rejection_note')) {
                $table->text('rejection_note')->nullable();
            }
            if (! Schema::hasColumn('stores', 'denied_at')) {
                $table->timestamp('denied_at')->nullable();
            }
            if (! Schema::hasColumn('stores', 'approved_at')) {
                $table->timestamp('approved_at')->nullable();
            }
            if (! Schema::hasColumn('stores', 'follows_vendor_schedule')) {
                $table->boolean('follows_vendor_schedule')->default(true);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('stores')) {
            return;
        }

        Schema::table('stores', function (Blueprint $table) {
            foreach (['approval_status', 'rejection_note', 'denied_at', 'approved_at', 'follows_vendor_schedule'] as $column) {
                if (Schema::hasColumn('stores', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
