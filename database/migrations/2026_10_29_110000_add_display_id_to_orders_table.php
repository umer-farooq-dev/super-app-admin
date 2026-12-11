<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('display_id', 20)->nullable()->index();
        });

        DB::table('orders')->whereNotNull('repeat_type')->whereNull('parent_order_id')->orderBy('id')->each(function ($root) {
            DB::table('orders')->where('id', $root->id)->orWhere('parent_order_id', $root->id)
                ->orderBy('schedule_at')->orderBy('id')->pluck('id')
                ->each(fn ($id, $index) => DB::table('orders')->where('id', $id)->update(['display_id' => $root->id.'-'.chr(65 + $index)]));
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['display_id']);
            $table->dropColumn('display_id');
        });
    }
};
