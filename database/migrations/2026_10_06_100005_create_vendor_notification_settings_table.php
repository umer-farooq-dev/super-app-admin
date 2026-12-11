<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notification preferences decided once per vendor (plan decision #23). Same shape as
 * store_notification_settings, keyed by vendor instead of store. module_type stays because the
 * keys differ by module (a rental store has trip alerts a grocery store does not), and one
 * vendor can own stores in several modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vendor_notification_settings')) {
            return;
        }

        Schema::create('vendor_notification_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vendor_id');
            $table->string('module_type', 20)->default('all');
            $table->string('key')->nullable();
            $table->string('title')->nullable();
            $table->text('sub_title')->nullable();
            $table->enum('mail_status', ['active', 'inactive', 'disable'])->default('disable');
            $table->enum('sms_status', ['active', 'inactive', 'disable'])->default('disable');
            $table->enum('push_notification_status', ['active', 'inactive', 'disable'])->default('disable');
            $table->timestamps();

            $table->index(['vendor_id', 'module_type', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_notification_settings');
    }
};
