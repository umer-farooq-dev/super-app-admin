<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Modules\Classifieds\Entities\ClassifiedAttribute;
use Modules\Classifieds\Entities\ClassifiedCategory;
use Tests\TestCase;

class ClassifiedsModuleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_categories_api_returns_dynamic_attributes_and_c2c_listing_respects_admin_auto_approve(): void
    {
        $category = ClassifiedCategory::create([
            'name' => 'Used Cars',
            'slug' => 'used-cars-test-' . uniqid(),
            'vertical_type' => 'cars',
            'voice_prompt_key' => 'category.cars',
            'status' => true,
            'sort_order' => 1,
        ]);

        ClassifiedAttribute::create([
            'classified_category_id' => $category->id,
            'name' => 'Fuel',
            'field_key' => 'fuel',
            'field_type' => 'select',
            'options_json' => ['Petrol', 'Diesel'],
            'is_required' => true,
            'status' => true,
        ]);

        $catResponse = $this->getJson('/api/v1/classifieds/categories?vertical_type=cars');
        $catResponse->assertStatus(200)
            ->assertJsonPath('content.categories.0.name', 'Used Cars')
            ->assertJsonPath('content.categories.0.attributes.0.field_key', 'fuel');

        $user = User::create([
            'f_name' => 'Moussa',
            'l_name' => 'Ouedraogo',
            'phone' => '+22670' . random_int(100000, 999999),
            'email' => 'moussa.' . uniqid() . '@example.com',
            'password' => Hash::make('Secret123!'),
        ]);

        app(BusinessSettingService::class)->saveValue('superapp_c2c_auto_approve', 1);

        $createResponse = $this->actingAs($user, 'api')->postJson('/api/v1/classifieds/listings', [
            'classified_category_id' => $category->id,
            'title' => 'Toyota Corolla 2016 Ouaga',
            'price' => 4500000,
            'is_negotiable' => true,
            'condition' => 'used',
            'attributes' => ['fuel' => 'Petrol'],
        ]);

        $createResponse->assertStatus(200)
            ->assertJsonPath('content.listing.approval_status', 'approved')
            ->assertJsonPath('content.listing.attributes_json.fuel', 'Petrol');

        $listResponse = $this->getJson('/api/v1/classifieds/listings?vertical_type=cars');
        $listResponse->assertStatus(200)
            ->assertJsonPath('content.listings.0.title', 'Toyota Corolla 2016 Ouaga');
    }
}
