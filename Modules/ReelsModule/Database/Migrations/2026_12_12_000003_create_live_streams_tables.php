<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reels') && ! Schema::hasColumn('reels', 'hls_url')) {
            Schema::table('reels', function (Blueprint $table) {
                $table->string('hls_url', 255)->nullable()->after('video');
                $table->string('low_data_video_url', 255)->nullable()->after('hls_url');
                $table->unsignedBigInteger('classified_listing_id')->nullable()->after('low_data_video_url');
            });
        }

        Schema::create('live_streams', function (Blueprint $table) {
            $table->id();
            $table->string('host_type', 20)->default('user');
            $table->unsignedBigInteger('host_id');
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('title', 191);
            $table->string('stream_key', 120)->unique();
            $table->string('channel_name', 120);
            $table->string('hls_url', 255)->nullable();
            $table->string('status', 30)->default('live');
            $table->unsignedInteger('viewer_count')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('kill_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'zone_id', 'started_at']);
        });

        Schema::create('live_stream_pinned_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_stream_id')->constrained('live_streams')->cascadeOnDelete();
            $table->string('item_type', 30)->default('item');
            $table->unsignedBigInteger('item_id');
            $table->decimal('pinned_price', 14, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['live_stream_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_stream_pinned_items');
        Schema::dropIfExists('live_streams');
    }
};
