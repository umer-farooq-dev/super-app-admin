<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->rewrite(fn (array $modules) => in_array('order', $modules, true) && ! in_array('prescription_request', $modules, true)
            ? [...$modules, 'prescription_request']
            : $modules);
    }

    public function down(): void
    {
        $this->rewrite(fn (array $modules) => array_values(array_diff($modules, ['prescription_request'])));
    }

    private function rewrite(callable $change): void
    {
        if (! Schema::hasTable('admin_roles')) {
            return;
        }

        DB::table('admin_roles')->select('id', 'modules')->orderBy('id')->chunkById(100, function ($roles) use ($change) {
            foreach ($roles as $role) {
                $modules = json_decode((string) $role->modules, true);

                if (! is_array($modules)) {
                    continue;
                }

                $updated = $change($modules);

                if ($updated !== $modules) {
                    DB::table('admin_roles')->where('id', $role->id)->update(['modules' => json_encode(array_values($updated))]);
                }
            }
        });
    }
};
