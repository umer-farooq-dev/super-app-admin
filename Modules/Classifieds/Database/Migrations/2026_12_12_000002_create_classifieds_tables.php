<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classified_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('vertical_type', 40)->default('classifieds');
            $table->string('icon', 255)->nullable();
            $table->string('voice_prompt_key', 120)->nullable();
            $table->boolean('status')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('classified_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classified_category_id')->constrained('classified_categories')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('field_key', 80);
            $table->string('field_type', 30)->default('text');
            $table->json('options_json')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('status')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['classified_category_id', 'field_key']);
        });

        Schema::create('classified_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('classified_category_id')->constrained('classified_categories')->cascadeOnDelete();
            $table->unsignedBigInteger('zone_id')->nullable();
            $table->string('title', 191);
            $table->text('description')->nullable();
            $table->decimal('price', 14, 2)->default(0);
            $table->boolean('is_negotiable')->default(true);
            $table->string('condition', 30)->default('used');
            $table->string('voice_note', 255)->nullable();
            $table->string('video_file', 255)->nullable();
            $table->json('images_json')->nullable();
            $table->json('attributes_json')->nullable();
            $table->string('latitude', 40)->nullable();
            $table->string('longitude', 40)->nullable();
            $table->string('address_text', 255)->nullable();
            $table->string('approval_status', 20)->default('pending');
            $table->string('status', 20)->default('active');
            $table->boolean('is_boosted')->default(false);
            $table->timestamp('boost_expires_at')->nullable();
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamps();

            $table->index(['classified_category_id', 'approval_status', 'status'], 'cls_cat_app_status_idx');
            $table->index(['zone_id', 'is_boosted', 'created_at'], 'cls_zone_boost_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classified_listings');
        Schema::dropIfExists('classified_attributes');
        Schema::dropIfExists('classified_categories');
    }
};
