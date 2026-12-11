<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TempStoreViewOneTest extends TestCase
{
    use DatabaseTransactions;

    public function test_one(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        $store = DB::table('stores')->orderBy('id')->first(['id', 'module_id']);
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $store->module_id]);
        $this->withoutExceptionHandling();
        try {
            $this->get('admin/store/view/'.$store->id.'/'.(getenv('TAB') ?: 'reviews'));
            echo "\nOK no exception\n";
        } catch (\Throwable $e) {
            echo "\nEXC ".get_class($e).': '.$e->getMessage()."\n  at ".$e->getFile().':'.$e->getLine()."\n";
        }
        $this->assertTrue(true);
    }
}
