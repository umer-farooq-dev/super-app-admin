<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The AI assistant's variation step (every module except food) failed on every call since the
 * 2026-10-31 refactor: the controller still ran a description check against a `$validator` the
 * move to OtherVariationDataRequest had removed. The AI service is faked; nothing leaves the machine.
 */
class AiOtherVariationAutoFillTest extends TestCase
{
    private function admin()
    {
        $admin = Admin::find(1) ?? $this->markTestSkipped('admin id 1 must exist');
        if (! Route::has('admin.product.generate-other-variation-data')) {
            $this->markTestSkipped('the AI module routes are not registered');
        }

        return $this->actingAs($admin, 'admin')->withSession(['login_remember_token' => $admin->login_remember_token]);
    }

    public function test_the_variation_step_answers_with_generated_data(): void
    {
        config(['openai.api_key' => 'sk-test-fake']);
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => '{"choice_attributes":[]}']]]])]);

        $this->admin()->getJson(route('admin.product.generate-other-variation-data', [
            'name' => 'Napa 500 mg Tablet',
            'description' => '<p>Paracetamol tablet for fever and mild pain.</p>',
            'module_type' => 'pharmacy',
            'requestType' => 'admin',
        ]))->assertStatus(200)->assertJsonPath('status', 'success');

        Http::assertSentCount(1);
    }

    // The food variation step's request called the same description check, which was private to the
    // parent request, so it failed too ("descriptionEmptyValidation does not exist").
    public function test_the_food_variation_step_answers_too(): void
    {
        config(['openai.api_key' => 'sk-test-fake']);
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => '{"food_variations":[]}']]]])]);

        $this->admin()->getJson(route('admin.product.variation-setup-auto-fill', [
            'name' => 'Chicken Biryani',
            'description' => '<p>Fragrant rice with spiced chicken.</p>',
            'module_type' => 'food',
            'requestType' => 'admin',
        ]))->assertStatus(200);
    }

    // The AI answered a medicine's condition as a list ("Fever", "Pain"), trim() threw on it, and
    // the whole general setup failed with "trim(): Argument #1 must be of type string, array given".
    public function test_general_setup_takes_a_list_answer_as_its_first_known_choice(): void
    {
        $moduleId = \App\Models\Module::where('module_type', 'pharmacy')->value('id');
        $category = \App\Models\Category::withoutGlobalScopes()->where('module_id', $moduleId)->where('position', 0)->where('status', 1)->first();
        $condition = \App\Models\CommonCondition::withoutGlobalScopes()->where('status', 1)->first();
        if (! $moduleId || ! $category || ! $condition) {
            $this->markTestSkipped('needs a pharmacy category and a common condition');
        }

        config(['openai.api_key' => 'sk-test-fake']);
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'category_name' => ['Not A Real Category', $category->name],
            'common_conditions' => ['Not A Real Condition', $condition->name],
            'is_basic_medicine' => true,
            'is_prescription_required' => false,
        ])]]]])]);

        $this->admin()->getJson(route('admin.product.general-setup-auto-fill', [
            'name' => 'Napa 500 mg Tablet',
            'description' => '<p>Paracetamol tablet for fever and mild pain.</p>',
            'module_type' => 'pharmacy',
            'module_id' => $moduleId,
            'requestType' => 'admin',
        ]))->assertStatus(200)
            ->assertJsonPath('data.category_id', $category->id)
            ->assertJsonPath('data.condition_id', $condition->id);
    }

    public function test_a_markup_only_description_is_refused_without_calling_the_ai(): void
    {
        config(['openai.api_key' => 'sk-test-fake']);
        Http::fake();

        $response = $this->admin()->getJson(route('admin.product.generate-other-variation-data', [
            'name' => 'Napa 500 mg Tablet',
            'description' => '<p>  </p><br>',
            'module_type' => 'pharmacy',
            'requestType' => 'admin',
        ]));

        $this->assertContains($response->getStatusCode(), [403, 422], 'refused as a validation error, not a server error');
        Http::assertNothingSent();
    }
}
