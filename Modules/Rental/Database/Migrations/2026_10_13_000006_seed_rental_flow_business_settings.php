<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Platform switches for the two rental flows. Driver-driven starts on with every type, which is
 * what the platform offered before; self-driven starts off. Only inserted when missing, so a
 * re-run never resets an admin's choice.
 */
return new class extends Migration
{
    private const SETTINGS = [
        'rental_driver_driven' => ['status' => 1, 'types' => ['hourly', 'day_wise', 'monthly', 'one_way', 'round_way']],
        'rental_self_driven' => ['status' => 0, 'types' => ['hourly', 'day_wise', 'monthly']],
    ];

    public function up(): void
    {
        foreach (self::SETTINGS as $key => $value) {
            if (DB::table('business_settings')->where('key', $key)->exists()) {
                continue;
            }

            DB::table('business_settings')->insert([
                'key' => $key,
                'value' => json_encode($value),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('business_settings')->whereIn('key', array_keys(self::SETTINGS))->delete();
    }
};
