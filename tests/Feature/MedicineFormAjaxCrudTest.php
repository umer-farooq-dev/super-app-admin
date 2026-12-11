<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\MedicineForm;
use App\Models\Translation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MedicineFormAjaxCrudTest extends TestCase
{
    private function actor()
    {
        $admin = Admin::find(1);

        if (! $admin) {
            $this->markTestSkipped('admin id 1 must exist');
        }

        return $this->actingAs($admin, 'admin')
            ->withSession(['login_remember_token' => $admin->login_remember_token]);
    }

    private function ajax()
    {
        return $this->actor()->withHeaders(['X-Ajax-Request' => '1']);
    }

    private function createForm(string $name): MedicineForm
    {
        $this->ajax()
            ->postJson('admin/medicine-form/store', ['name' => [$name], 'lang' => ['default']])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        return MedicineForm::query()->where('name', $name)->firstOrFail();
    }

    public function test_the_page_ships_the_form_the_list_and_the_delete_modal(): void
    {
        $html = $this->actor()->get('admin/medicine-form')->assertStatus(200)->getContent();

        $this->assertStringContainsString('id="medicine-form-add-form"', $html);
        $this->assertStringContainsString('id="medicine-form-list-wrapper"', $html);
        $this->assertStringContainsString('id="medicine-form-delete-modal"', $html);
        $this->assertSame(4, substr_count($html, 'medicine-form-suggestion"'));
        $this->assertStringContainsString('maxlength="100"', $html);
    }

    public function test_add_validates_length_and_uniqueness(): void
    {
        $name = 'zz-medicine-form-'.uniqid();
        $form = $this->createForm($name);

        $this->ajax()
            ->postJson('admin/medicine-form/store', ['name' => [$name], 'lang' => ['default']])
            ->assertStatus(422);

        $this->ajax()
            ->postJson('admin/medicine-form/store', ['name' => [str_repeat('a', 101)], 'lang' => ['default']])
            ->assertStatus(422);

        $form->delete();
    }

    public function test_search_edit_update_and_status(): void
    {
        $name = 'zz-medicine-form-'.uniqid();
        $form = $this->createForm($name);

        $this->actor()->get('admin/medicine-form?search='.$name)
            ->assertStatus(200)
            ->assertSee($name);

        $view = $this->actor()->getJson('admin/medicine-form/edit/'.$form->id)
            ->assertStatus(200)
            ->json('view');

        $this->assertStringContainsString('id="medicine-form-edit-form"', $view);
        $this->assertStringContainsString('id="default-link_edit"', $view);

        $this->ajax()
            ->postJson('admin/medicine-form/update/'.$form->id, ['name' => [$name.'-updated'], 'lang' => ['default']])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $this->assertSame($name.'-updated', $form->fresh()->getRawOriginal('name'));

        $this->ajax()->getJson('admin/medicine-form/status/'.$form->id.'/0')->assertStatus(200);
        $this->assertFalse($form->fresh()->status);

        $form->delete();
    }

    public function test_the_api_lists_active_forms_only_with_search_and_pagination(): void
    {
        $name = 'zz-medicine-form-'.uniqid();
        $form = $this->createForm($name);

        $this->getJson('api/v1/medicine-form/list?limit=5&offset=1&search='.$name)
            ->assertStatus(200)
            ->assertJsonPath('content.data.0.name', $name)
            ->assertJsonStructure(['content' => ['data' => [['id', 'name']], 'pagination']]);

        $form->update(['status' => false]);

        $this->getJson('api/v1/medicine-form/list?search='.$name)
            ->assertStatus(200)
            ->assertJsonCount(0, 'content.data');

        $form->delete();
    }

    public function test_delete_nulls_the_pharmacy_item_details_and_drops_translations(): void
    {
        $name = 'zz-medicine-form-'.uniqid();
        $form = $this->createForm($name);

        Translation::insert([
            'translationable_type' => MedicineForm::class,
            'translationable_id' => $form->id,
            'locale' => 'ar',
            'key' => 'name',
            'value' => 'قرص',
        ]);

        $detailId = DB::table('pharmacy_item_details')->insertGetId([
            'medicine_form_id' => $form->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->ajax()
            ->postJson('admin/medicine-form/delete/'.$form->id, ['_method' => 'delete'])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $this->assertNull(MedicineForm::find($form->id));
        $this->assertNull(DB::table('pharmacy_item_details')->where('id', $detailId)->value('medicine_form_id'));
        $this->assertSame(0, Translation::where('translationable_type', MedicineForm::class)->where('translationable_id', $form->id)->count());

        DB::table('pharmacy_item_details')->where('id', $detailId)->delete();
    }

    public function test_translations_are_saved_on_add_and_update(): void
    {
        $name = 'zz-medicine-form-'.uniqid();

        $this->ajax()
            ->postJson('admin/medicine-form/store', ['name' => [$name, 'قرص'], 'lang' => ['default', 'ar']])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $form = MedicineForm::query()->where('name', $name)->firstOrFail();
        $translation = fn () => Translation::where('translationable_type', MedicineForm::class)
            ->where('translationable_id', $form->id)->where('locale', 'ar')->where('key', 'name')->value('value');

        $this->assertSame('قرص', $translation());

        $this->ajax()
            ->postJson('admin/medicine-form/update/'.$form->id, ['name' => [$name, 'شراب'], 'lang' => ['default', 'ar']])
            ->assertStatus(200)
            ->assertJson(['ok' => true]);

        $this->assertSame('شراب', $translation());

        $form->delete();
    }

    public function test_export_downloads(): void
    {
        $this->actor()->get('admin/medicine-form/export/csv')->assertStatus(200)->assertDownload('MedicineForms.csv');
    }
}
