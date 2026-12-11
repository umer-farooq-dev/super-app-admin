<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('message_type', 30)->default('text')->after('message');
            $table->string('voice_file', 255)->nullable()->after('file');
            $table->unsignedSmallInteger('voice_duration_sec')->nullable()->after('voice_file');
            $table->decimal('offer_amount', 14, 2)->nullable()->after('voice_duration_sec');
            $table->tinyInteger('offer_percent')->nullable()->after('offer_amount');
            $table->string('offer_status', 20)->nullable()->after('offer_percent');
            $table->unsignedBigInteger('classified_listing_id')->nullable()->after('order_id');
        });

        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->string('voice_direction_file', 255)->nullable()->after('house');
            $table->unsignedSmallInteger('voice_direction_sec')->nullable()->after('voice_direction_file');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn([
                'message_type',
                'voice_file',
                'voice_duration_sec',
                'offer_amount',
                'offer_percent',
                'offer_status',
                'classified_listing_id',
            ]);
        });

        Schema::table('customer_addresses', function (Blueprint $table) {
            $table->dropColumn(['voice_direction_file', 'voice_direction_sec']);
        });
    }
};
