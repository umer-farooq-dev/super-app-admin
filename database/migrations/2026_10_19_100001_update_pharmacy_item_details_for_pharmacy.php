<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pharmacy_item_details', function (Blueprint $table) {
            if (! Schema::hasColumn('pharmacy_item_details', 'strength')) {
                $table->string('strength', 100)->nullable()->after('item_id');
            }

            if (! Schema::hasColumn('pharmacy_item_details', 'medicine_form_id')) {
                $table->unsignedBigInteger('medicine_form_id')
                    ->nullable()
                    ->after('common_condition_id');
            }

            if (! Schema::hasColumn('pharmacy_item_details', 'is_rejected')) {
                $table->boolean('is_rejected')->default(false);
            }

            if (! Schema::hasColumn('pharmacy_item_details', 'note')) {
                $table->text('note')->nullable();
            }

            if (! Schema::hasColumn('pharmacy_item_details', 'item_id')) {
                $table->index('item_id');
            }

            if (! Schema::hasColumn('pharmacy_item_details', 'medicine_form_id')) {
                $table->index('medicine_form_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pharmacy_item_details', function (Blueprint $table) {
            $table->dropIndex(['item_id']);
            $table->dropIndex(['medicine_form_id']);
            $table->dropColumn(['strength', 'medicine_form_id', 'is_rejected', 'note']);
        });
    }
};
