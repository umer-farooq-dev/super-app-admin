<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boost_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->unsignedInteger('duration_hours')->default(24);
            $table->decimal('price_xof', 14, 2);
            $table->unsignedSmallInteger('priority_weight')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('boost_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('boost_package_id')->constrained('boost_packages')->cascadeOnDelete();
            $table->string('target_type', 30);
            $table->unsignedBigInteger('target_id');
            $table->decimal('amount_paid_xof', 14, 2);
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['target_type', 'target_id', 'status']);
        });

        Schema::create('sponsored_video_ads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advertiser_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 191);
            $table->string('video_url', 255);
            $table->string('target_city', 100)->nullable();
            $table->string('target_language', 20)->nullable();
            $table->decimal('budget_xof', 14, 2)->default(0);
            $table->unsignedInteger('impressions_count')->default(0);
            $table->unsignedInteger('clicks_count')->default(0);
            $table->string('approval_status', 20)->default('pending');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['approval_status', 'status', 'target_city'], 'sva_status_city_idx');
        });

        Schema::create('seller_kycs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('business_name', 191)->nullable();
            $table->string('document_type', 30)->default('cnib');
            $table->string('document_number', 100);
            $table->string('document_file', 255)->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('admin_note', 500)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_kycs');
        Schema::dropIfExists('sponsored_video_ads');
        Schema::dropIfExists('boost_orders');
        Schema::dropIfExists('boost_packages');
    }
};
