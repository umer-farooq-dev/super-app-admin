<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AddStoreViewRenderTest extends TestCase
{
    public function test_store_management_add_store_page_renders_without_fixed_vendor(): void
    {
        $admin = Admin::find(1);

        if (! $admin) {
            $this->markTestSkipped('No admin id 1 in the dev database.');
        }

        $this->actingAs($admin, 'admin')
            ->withSession([
                'login_remember_token' => $admin->login_remember_token,
                'current_module' => DB::table('modules')->orderBy('id')->value('id'),
            ])
            ->get(route('admin.store.add'))
            ->assertOk()
            ->assertSee('js-vendor-select', false)
            ->assertSee(route('admin.store.store'), false)
            ->assertDontSee('store_module_id', false)
            ->assertDontSee('name="password"', false);
    }
}
