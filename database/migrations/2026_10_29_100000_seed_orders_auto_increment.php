<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const START_AT = 100000;

    public function up(): void
    {
        if ((int) DB::table('orders')->max('id') >= self::START_AT) {
            return;
        }

        DB::statement('alter table `orders` auto_increment = '.self::START_AT);
    }

    public function down(): void
    {
    }
};
