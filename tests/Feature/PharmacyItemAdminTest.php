<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Item;
use App\Models\MedicineForm;
use App\Models\Store;
use App\Models\PharmacyStoreItem;
use App\Models\Translation;
use App\Services\Item\PharmacyItemService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PharmacyItemAdminTest extends TestCase
{
    private ?int $moduleId = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moduleId = DB::table('modules')->where('module_type', 'pharmacy')->orderBy('id')->value('id');
    }

    private array $createdItemIds = [];

    protected function tearDown(): void
    {
        foreach ($this->createdItemIds as $itemId) {
            app(PharmacyItemService::class)->delete($this->moduleId, $itemId);
        }

        parent::tearDown();
    }

    private function actor()
    {
        $admin = Admin::find(1);
        if (! $admin || ! $this->moduleId) {
            $this->markTestSkipped('admin id 1 and a pharmacy module must exist');
        }

        return $this->actingAs($admin, 'admin')->withSession([
            'login_remember_token' => $admin->login_remember_token,
            'current_module' => $this->moduleId,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        $categoryId = Category::withoutGlobalScopes()->where('module_id', $this->moduleId)->where('parent_id', 0)->value('id');

        return array_merge([
            'lang' => ['default', 'ar'],
            'name' => ['zz-pharmacy-'.uniqid(), 'نابا'],
            'short_description' => ['Pain relief tablet', 'قرص'],
            'description' => ['Long description', ''],
            'category_id' => $categoryId,
            'strength' => '500 mg',
            'manufacturer' => 'Beximco',
            'generic_name' => 'Paracetamol',
            'basic' => 1,
            'unit_value' => '10 pcs per strip',
            'price' => 25,
            'image' => UploadedFile::fake()->image('thumb.png'),
        ], $overrides);
    }

    private function createItem(array $overrides = []): Item
    {
        $payload = $this->payload($overrides);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/store', $payload)
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $item = Item::storelessQuery()->where('name', $payload['name'][0])->firstOrFail();
        $this->createdItemIds[] = $item->id;

        return $item;
    }

    public function test_old_item_urls_serve_the_pharmacy_pages(): void
    {
        $this->actor()->get('admin/item/list')->assertStatus(200)->assertSee('pharmacy-sort-link', false);
        $this->actor()->get('admin/item/add-new')->assertStatus(200)->assertSee('alternative-drawer');
    }

    public function test_create_saves_a_storeless_item_with_details_generic_and_translations(): void
    {
        $formId = MedicineForm::create(['name' => 'zz-form-'.uniqid()])->id;
        $item = $this->createItem(['medicine_form_id' => $formId]);

        $this->assertNull($item->store_id);
        $this->assertSame(1, $item->is_approved);
        $this->assertSame('500 mg', $item->pharmacy_item_details->strength);
        $this->assertSame($formId, $item->pharmacy_item_details->medicine_form_id);
        $this->assertSame('Paracetamol', $item->generic->first()->generic_name);
        $this->assertSame('قرص', Translation::where('translationable_type', Item::class)->where('translationable_id', $item->id)
            ->where('locale', 'ar')->where('key', 'short_description')->value('value'));

        MedicineForm::whereKey($formId)->delete();
    }

    // The long description is capped at 1000 characters a reader sees. It is rich-editor HTML, so the
    // limit counts its text, not its markup: formatting must not use up the allowance.
    public function test_long_description_is_limited_to_1000_visible_characters(): void
    {
        $this->assertSame(\App\Http\Requests\Pharmacy\PharmacyItemRequest::DESCRIPTION_MAX_CHARS, 1000);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/store', $this->payload(['description' => ['<p>'.str_repeat('a', 1001).'</p>', '']]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('description.0');

        // Exactly 1000 visible characters, inside markup that takes the raw HTML well past 1000.
        $formatted = '<p><strong>'.str_repeat('b', 500).'</strong></p>'."\n".'<ul><li><em>'.str_repeat('c', 499).'</em></li></ul>';
        $this->assertGreaterThan(1000, strlen($formatted));
        $this->assertSame(1000, \App\Http\Requests\Pharmacy\PharmacyItemRequest::visibleLength($formatted), 'the line break counts as one space');

        $item = $this->createItem(['description' => [$formatted, '']]);
        $this->assertSame($formatted, $item->getRawOriginal('description'));
    }

    public function test_bulk_import_refuses_a_long_description_over_the_limit(): void
    {
        $name = 'zz-bulk-'.uniqid();
        $row = array_fill_keys(['Id', 'Name', 'ShortDescription', 'Description', 'Image', 'CategoryId', 'SubCategoryId', 'UnitId', 'Price', 'Strength', 'GenericName', 'MedicineFormId', 'ConditionId', 'Manufacturer', 'UnitValue', 'IsBasic', 'IsPrescriptionRequired', 'Attributes', 'ChoiceOptions', 'Variations', 'Status'], '');
        $row = array_merge($row, ['Name' => $name, 'CategoryId' => '1', 'UnitId' => '1', 'Price' => '10', 'Description' => '<p>'.str_repeat('d', 1001).'</p>']);

        $result = app(PharmacyItemService::class)->bulkImport($this->moduleId, collect([$row]), false);

        $this->assertStringContainsString('1000', $result['error'] ?? '', 'the row is refused for its description');
        $this->assertFalse(Item::storelessQuery()->where('name', $name)->exists());
    }

    public function test_validation_requires_strength_price_and_thumbnail(): void
    {
        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/store', $this->payload(['strength' => '', 'price' => '', 'image' => null]))
            ->assertStatus(422);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/store', $this->payload(['short_description' => [str_repeat('a', 301), '']]))
            ->assertStatus(422);

        $otherCategory = Category::withoutGlobalScopes()->where('module_id', '!=', $this->moduleId)->value('id');

        if ($otherCategory) {
            $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
                ->post('admin/item/store', $this->payload(['category_id' => $otherCategory]))
                ->assertStatus(422)
                ->assertJsonValidationErrors('category_id');
        }
    }

    public function test_list_search_edit_update_alternatives_and_status(): void
    {
        $alternative = $this->createItem();
        $item = $this->createItem();

        $this->actor()->get('admin/item/list?search='.$item->name)->assertStatus(200)->assertSee($item->name);
        $this->actor()->get('admin/item/list?sort=price&direction=asc&status=1')->assertStatus(200)->assertSee('pharmacy-sort-link', false);
        $this->actor()->get('admin/item/list?status=0')->assertStatus(200)->assertDontSee($item->name);
        $this->actor()->get('admin/item/add-new')->assertStatus(200)->assertSee('alternative-drawer');
        $this->actor()->get('admin/item/edit/'.$item->id)->assertStatus(200)->assertSee('500 mg');

        $view = $this->actor()->getJson('admin/pharmacy-item/search-alternatives?search='.$alternative->name.'&except_id='.$item->id)
            ->assertStatus(200)->json('view');
        $this->assertStringContainsString('data-id="'.$alternative->id.'"', $view);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/update/'.$item->id, $this->payload([
                'name' => [$item->name, ''],
                'strength' => '650 mg',
                'image' => null,
                'alternative_ids' => [$alternative->id],
                'meta_title' => 'Napa meta title',
                'meta_description' => 'Napa meta description',
                'meta_no_follow' => 'nofollow',
            ]))
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $item = $item->fresh();
        $this->assertSame('650 mg', $item->pharmacy_item_details->strength);
        $this->assertSame([$alternative->id], $item->alternatives->pluck('id')->all());
        $this->assertSame('Napa meta title', $item->seoData->title);
        $this->assertSame('nofollow', $item->seoData->meta_data['meta_no_follow']);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/update/'.$item->id, $this->payload(['name' => [$item->name, ''], 'image' => null, 'alternative_ids' => [$item->id]]))
            ->assertStatus(422);

        $this->actor()->getJson('admin/item/status/'.$item->id.'/0')->assertStatus(200);
        $this->assertSame(0, (int) $item->fresh()->status);
    }

    public function test_attributes_save_choice_options_and_variant_base_prices(): void
    {
        $attributeId = DB::table('attributes')->value('id');

        if (! $attributeId) {
            $this->markTestSkipped('an attribute must exist');
        }

        $item = $this->createItem([
            'attribute_id' => [$attributeId],
            'choice_no' => [$attributeId],
            'choice' => ['Pack'],
            'choice_options_'.$attributeId => ['10 strip,20 strip'],
            'price_10strip' => 25,
            'price_20strip' => 45,
        ]);

        $this->assertSame([$attributeId], json_decode($item->attributes, true));
        $this->assertSame(['10 strip', '20 strip'], json_decode($item->choice_options, true)[0]['options']);
        $this->assertEquals([['type' => '10strip', 'price' => 25.0, 'stock' => 0], ['type' => '20strip', 'price' => 45.0, 'stock' => 0]], json_decode($item->variations, true));

        $html = $this->actor()->get('admin/item/edit/'.$item->id)->assertStatus(200)->getContent();
        $this->assertMatchesRegularExpression('/name="price_20strip"\s+value="45"/', $html);
        $this->assertStringNotContainsString('name="stock_20strip"', $html);
        $this->assertStringContainsString('name="choice_options_'.$attributeId.'[]"', $html);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/store', $this->payload([
                'attribute_id' => [$attributeId],
                'choice_no' => [$attributeId],
                'choice' => ['Pack'],
                'choice_options_'.$attributeId => ['10 strip'],
                'price_10strip' => -5,
            ]))
            ->assertStatus(422);

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->post('admin/item/store', $this->payload([
                'attribute_id' => [$attributeId],
                'choice_no' => [$attributeId],
                'choice' => ['Pack'],
                'choice_options_'.$attributeId => [''],
            ]))
            ->assertStatus(422);
    }

    public function test_delete_removes_item_store_rows_and_alternative_links(): void
    {
        $alternative = $this->createItem();
        $item = $this->createItem();
        $item->alternatives()->sync([$alternative->id]);

        $storeId = Store::where('module_id', $this->moduleId)->value('id');
        if ($storeId) {
            PharmacyStoreItem::create(['item_id' => $item->id, 'store_id' => $storeId, 'price' => 30, 'stock' => 5]);
        }

        $this->actor()->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson('admin/item/delete/'.$item->id, ['_method' => 'delete'])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $this->assertNull(Item::storelessQuery()->find($item->id));
        $this->assertSame(0, PharmacyStoreItem::where('item_id', $item->id)->count());
        $this->assertSame(0, DB::table('item_alternatives')->where('item_id', $item->id)->count());
        $this->assertSame(0, DB::table('pharmacy_item_details')->where('item_id', $item->id)->count());
    }

    public function test_form_ships_ai_buttons_with_the_ids_the_ai_scripts_use(): void
    {
        $html = $this->actor()->get('admin/item/add-new')->assertStatus(200)->getContent();

        $this->assertStringNotContainsString('<video class="upload-file-img"', $html);

        $this->assertStringContainsString('name="meta_title"', $html);

        foreach (['id="default_name"', 'id="description-default"', 'id="sub-categories"', 'id="generic_name_input"', 'id="is_basic_medicine"', 'id="prescription_required"', 'id="unit_price"', 'id="request_type"'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }

        if ((int) data_get(\App\CentralLogics\Helpers::get_business_settings('openai_config'), 'status') === 1) {
            foreach (['auto_fill_title', 'auto_fill_description', 'data-target="#short_description_default"', 'data-length="short"', 'general_setup_auto_fill', 'price_others_auto_fill'] as $needle) {
                $this->assertStringContainsString($needle, $html);
            }
        }
    }

    // The AI assistant (create a whole item from an image or a description) was never included on
    // the pharmacy form, though its script and stylesheet were loaded. Its button follows the AI switch.
    public function test_ai_assistant_shows_on_the_form_only_while_ai_is_on(): void
    {
        $settings = app(\App\Services\System\BusinessSettingService::class);
        $original = \App\CentralLogics\Helpers::get_business_settings('openai_config');

        try {
            $settings->saveValue('openai_config', array_merge((array) $original, ['status' => 1]));
            $html = $this->actor()->get('admin/item/add-new')->assertStatus(200)->getContent();
            $this->assertStringContainsString('id="aiAssistantModal"', $html);
            $this->assertStringContainsString('data-target="#aiAssistantModal"', $html);
            $this->assertStringContainsString('id="analyzeImageBtn"', $html);
            $this->assertStringContainsString('compressor/image-compressor.js', $html);
            $this->assertStringNotContainsString('id="store_id"', $html, 'an admin creates a storeless master medicine');

            $settings->saveValue('openai_config', array_merge((array) $original, ['status' => 0]));
            $html = $this->actor()->get('admin/item/add-new')->assertStatus(200)->getContent();
            $this->assertStringNotContainsString('data-target="#aiAssistantModal"', $html);
        } finally {
            $settings->saveValue('openai_config', $original);
        }
    }

    public function test_product_wise_tax_is_saved_like_other_items(): void
    {
        $taxSetup = \App\CentralLogics\Helpers::getTaxSystemType();

        if (! $taxSetup['productWiseTax'] || ! count($taxSetup['taxVats'])) {
            $this->markTestSkipped('product wise tax with at least one tax must be on');
        }

        $taxId = $taxSetup['taxVats']->first()->id;
        $item = $this->createItem(['tax_ids' => [$taxId]]);

        $this->assertSame([$taxId], $item->taxVats()->pluck('tax_id')->all());
        $this->actor()->get('admin/item/edit/'.$item->id)->assertStatus(200)->assertSee('name="tax_ids[]"', false);
    }

    public function test_export_downloads(): void
    {
        $this->actor()->get('admin/item/export?type=csv')->assertStatus(200)->assertDownload('PharmacyItems.csv');
    }

    // The sort arrow is the theme's th.sorting:after, outside the link, so a link covering only its
    // label left the arrow dead. Every sort link must cover its whole header cell.
    public function test_every_sort_header_link_covers_its_whole_cell(): void
    {
        $pages = ['admin/item/list'];
        if ($itemId = PharmacyStoreItem::withoutGlobalScopes()->whereHas('item', fn ($item) => $item->where('module_id', $this->moduleId))->value('item_id')) {
            $pages[] = 'admin/item/view/'.$itemId;
        }

        foreach ($pages as $page) {
            $html = $this->actor()->get($page)->assertStatus(200)->getContent();
            preg_match_all('~class="pharmacy-sort-link([^"]*)"~', $html, $links);

            $this->assertNotEmpty($links[1], "$page renders sort links");
            foreach ($links[1] as $classes) {
                $this->assertStringContainsString('stretched-link', $classes, "$page: a sort link covers only its label");
            }
        }
    }

    public function test_category_sort_follows_the_category_name_the_row_shows(): void
    {
        foreach (['asc', 'desc'] as $direction) {
            $shown = collect(app(PharmacyItemService::class)->getList($this->moduleId, ['sort' => 'category', 'direction' => $direction])->items())
                ->map(fn (Item $item) => mb_strtolower((string) ($item->category?->parent?->name ?? $item->category?->name)))
                ->values()->all();

            if (count(array_unique($shown)) < 2) {
                $this->markTestSkipped('needs medicines in at least two categories');
            }

            $expected = $shown;
            $direction === 'asc' ? sort($expected, SORT_STRING) : rsort($expected, SORT_STRING);
            $this->assertSame($expected, $shown, "category $direction follows the shown name");
        }
    }
}
