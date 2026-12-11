<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Item;
use App\Support\ExportCellLimit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An Excel cell holds 32,767 characters. One item with a longer description used to kill the
 * streamed bulk export half-way, so the browser showed ERR_INVALID_RESPONSE. The export now
 * checks its rows first and comes back to the page naming the item.
 */
class BulkExportCellLimitTest extends TestCase
{
    use DatabaseTransactions;

    public function test_first_overflow_names_the_row_and_column(): void
    {
        $rows = [
            ['Id' => 1, 'Description' => 'short'],
            ['Id' => 2, 'Description' => str_repeat('a', ExportCellLimit::MAX_CHARACTERS)],
            ['Id' => 3, 'Description' => str_repeat('ب', ExportCellLimit::MAX_CHARACTERS + 1)],
        ];

        // Exactly at the limit fits; one over does not, counted in characters, not bytes.
        $this->assertSame(
            ['id' => 3, 'column' => 'Description', 'length' => ExportCellLimit::MAX_CHARACTERS + 1],
            ExportCellLimit::firstOverflow($rows),
        );
        $this->assertNull(ExportCellLimit::firstOverflow(array_slice($rows, 0, 2)));
    }

    public function test_pharmacy_export_with_an_oversized_description_returns_to_the_page(): void
    {
        $item = $this->pharmacyItem(str_repeat('x', ExportCellLimit::MAX_CHARACTERS + 10));

        $this->actor()
            ->from(route('admin.item.bulk-export-index'))
            ->post(route('admin.item.bulk-export'), ['type' => 'id_wise', 'start_id' => $item->id, 'end_id' => $item->id])
            ->assertRedirect(route('admin.item.bulk-export-index'));

        $this->assertStringContainsString('Id '.$item->id.', Description', json_encode(session('toastr::messages')));
    }

    public function test_pharmacy_export_within_the_limit_still_downloads(): void
    {
        $item = $this->pharmacyItem('A normal description.');

        $response = $this->actor()
            ->post(route('admin.item.bulk-export'), ['type' => 'id_wise', 'start_id' => $item->id, 'end_id' => $item->id]);

        $response->assertOk();
        $this->assertStringContainsString('Medicines.xlsx', (string) $response->headers->get('content-disposition'));
    }

    private function actor()
    {
        $admin = Admin::find(1);
        $moduleId = $this->moduleId();

        if (! $admin || ! $moduleId) {
            $this->markTestSkipped('admin id 1 and a pharmacy module must exist');
        }

        return $this->actingAs($admin, 'admin')->withSession([
            'login_remember_token' => $admin->login_remember_token,
            'current_module' => $moduleId,
        ]);
    }

    private function moduleId(): ?int
    {
        return DB::table('modules')->where('module_type', 'pharmacy')->orderBy('id')->value('id');
    }

    private function pharmacyItem(string $description): Item
    {
        $moduleId = $this->moduleId() ?? $this->markTestSkipped('a pharmacy module must exist');
        $categoryId = Category::withoutGlobalScopes()->where('module_id', $moduleId)->where('parent_id', 0)->value('id');

        $item = new Item;
        $item->name = 'zz-export-limit-'.uniqid();
        $item->description = $description;
        $item->module_id = $moduleId;
        $item->store_id = null;
        $item->is_approved = 1;
        $item->category_id = $categoryId;
        $item->category_ids = json_encode([['id' => $categoryId, 'position' => 1]]);
        $item->price = 10;
        $item->images = [];
        $item->variations = '[]';
        $item->choice_options = '[]';
        $item->attributes = '[]';
        $item->food_variations = '[]';
        $item->add_ons = '[]';
        $item->save();

        return $item;
    }
}
