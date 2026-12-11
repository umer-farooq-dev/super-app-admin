<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const RESET_INDEXES = [
        'password_resets_email_index' => 'email',
        'password_resets_phone_index' => 'phone',
        'password_resets_token_index' => 'token',
    ];

    public function up(): void
    {
        $this->addPaymentRequestKey();
        $this->addCampaignStoreKey();
        $this->addPasswordResetKey();
    }

    public function down(): void
    {
        if (Schema::hasTable('password_resets')) {
            foreach (array_keys(self::RESET_INDEXES) as $name) {
                if (Schema::hasIndex('password_resets', $name)) {
                    Schema::table('password_resets', fn (Blueprint $table) => $table->dropIndex($name));
                }
            }

            if (Schema::hasColumn('password_resets', 'id')) {
                Schema::table('password_resets', fn (Blueprint $table) => $table->dropColumn('id'));
            }
        }

        foreach (['payment_requests', 'campaign_store'] as $table) {
            if (Schema::hasTable($table) && $this->hasPrimaryKey($table)) {
                DB::statement("ALTER TABLE `{$table}` DROP PRIMARY KEY");
            }
        }
    }

    private function addPaymentRequestKey(): void
    {
        if (! Schema::hasTable('payment_requests') || $this->hasPrimaryKey('payment_requests')) {
            return;
        }

        DB::table('payment_requests')->whereNull('id')->orWhere('id', '')->delete();

        $duplicates = DB::table('payment_requests')
            ->selectRaw('id, COUNT(*) AS copies')
            ->groupBy('id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            for ($i = 1; $i < $duplicate->copies; $i++) {
                DB::table('payment_requests')
                    ->where('id', $duplicate->id)
                    ->limit(1)
                    ->update(['id' => (string) Str::uuid()]);
            }
        }

        DB::statement('ALTER TABLE `payment_requests` ADD PRIMARY KEY (`id`)');
    }

    private function addCampaignStoreKey(): void
    {
        if (! Schema::hasTable('campaign_store') || $this->hasPrimaryKey('campaign_store')) {
            return;
        }

        DB::table('campaign_store')->whereNull('campaign_id')->orWhereNull('store_id')->delete();

        $rows = DB::table('campaign_store')->get();
        $unique = $rows->unique(fn ($row) => $row->campaign_id.'-'.$row->store_id)->values();

        if ($unique->count() !== $rows->count()) {
            DB::table('campaign_store')->delete();
            $unique->chunk(500)->each(
                fn ($chunk) => DB::table('campaign_store')->insert($chunk->map(fn ($row) => (array) $row)->all())
            );
        }

        DB::statement('ALTER TABLE `campaign_store` ADD PRIMARY KEY (`campaign_id`, `store_id`)');
    }

    private function addPasswordResetKey(): void
    {
        if (! Schema::hasTable('password_resets')) {
            return;
        }

        if (! $this->hasPrimaryKey('password_resets') && ! Schema::hasColumn('password_resets', 'id')) {
            DB::statement('ALTER TABLE `password_resets` ADD `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST');
        }

        foreach (self::RESET_INDEXES as $name => $column) {
            if (Schema::hasIndex('password_resets', $name) || ! Schema::hasColumn('password_resets', $column)) {
                continue;
            }

            Schema::table('password_resets', fn (Blueprint $table) => $table->index($column, $name));
        }
    }

    private function hasPrimaryKey(string $table): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('TABLE_SCHEMA', DB::connection()->getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_TYPE', 'PRIMARY KEY')
            ->exists();
    }
};
