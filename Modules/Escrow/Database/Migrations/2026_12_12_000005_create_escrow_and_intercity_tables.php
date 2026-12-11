<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escrow_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('classified_listing_id')->nullable();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->string('gateway', 40);
            $table->string('gateway_ref', 120)->nullable();
            $table->decimal('amount', 14, 2);
            $table->decimal('commission_amount', 14, 2)->default(0);
            $table->decimal('net_seller_amount', 14, 2);
            $table->string('delivery_otp', 6);
            $table->string('status', 30)->default('held');
            $table->string('dispute_reason', 500)->nullable();
            $table->string('admin_resolution_note', 500)->nullable();
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['buyer_id', 'status']);
            $table->index(['seller_id', 'status']);
        });

        Schema::create('intercity_hubs', function (Blueprint $table) {
            $table->id();
            $table->string('city_name', 100);
            $table->string('hub_name', 150);
            $table->string('carrier_name', 100);
            $table->string('address_text', 255)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->decimal('base_fee_xof', 12, 2)->default(1500);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $gateways = [
            'cinetpay' => ['gateway_title' => 'CinetPay (Burkina Faso)'],
            'ligdicash' => ['gateway_title' => 'LigdiCash'],
            'orange_money' => ['gateway_title' => 'Orange Money BF'],
            'moov_money' => ['gateway_title' => 'Moov Money BF'],
            'wave' => ['gateway_title' => 'Wave Mobile Money'],
        ];

        foreach ($gateways as $key => $meta) {
            $exists = DB::table('addon_settings')
                ->where('key_name', $key)
                ->where('settings_type', 'payment_config')
                ->exists();

            if (! $exists) {
                $payload = json_encode([
                    'gateway' => $key,
                    'mode' => 'test',
                    'status' => 0,
                    'api_key' => '',
                    'site_id' => '',
                    'secret_key' => '',
                ]);

                DB::table('addon_settings')->insert([
                    'id' => (string) Str::uuid(),
                    'key_name' => $key,
                    'live_values' => $payload,
                    'test_values' => $payload,
                    'settings_type' => 'payment_config',
                    'mode' => 'test',
                    'is_active' => 0,
                    'additional_data' => json_encode($meta),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('intercity_hubs');
        Schema::dropIfExists('escrow_transactions');
    }
};
