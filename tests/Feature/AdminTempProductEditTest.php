<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\TempProduct;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Admin > item edit for a pending item (`?temp_product=1`, 2026-11-22). The lookup eager-loaded
 * tags, nutritions, allergies and generic, which a pending item does not have as relations (it
 * keeps them as tag_ids / nutrition_ids / allergy_ids / generic_ids), so the page threw
 * RelationNotFoundException for [tags] on every pending item.
 */
class AdminTempProductEditTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_pending_item_opens_in_the_edit_form(): void
    {
        $admin = Admin::where('role_id', 1)->first() ?? $this->markTestSkipped('needs the master admin');

        // One pending item per non-pharmacy module type the edit form serves.
        $temps = TempProduct::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'ecommerce']))
            ->get()->unique(fn ($temp) => $temp->module_id);

        if ($temps->isEmpty()) {
            $this->markTestSkipped('needs a pending item in a grocery, food or ecommerce module');
        }

        foreach ($temps as $temp) {
            $this->actingAs($admin, 'admin')
                ->withSession(['login_remember_token' => $admin->login_remember_token, 'current_module' => $temp->module_id])
                ->get(route('admin.item.edit', [$temp->id, 'temp_product' => 1]))
                ->assertOk()
                ->assertSee('id="tags"', false);
        }
    }
}
