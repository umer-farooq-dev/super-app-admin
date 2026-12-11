<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Item;
use App\Scopes\StoreScope;
use App\Services\Item\ItemService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The admin item list search also takes an item id ("660" or "#660"), on the regular list and
 * on the pharmacy one, which searches through its own query.
 */
class ItemListIdSearchTest extends TestCase
{
    use DatabaseTransactions;

    public function test_only_a_bare_number_counts_as_an_id(): void
    {
        $this->assertSame(660, ItemService::searchedItemId('660'));
        $this->assertSame(660, ItemService::searchedItemId(' #660 '));
        $this->assertNull(ItemService::searchedItemId('napa 500'));
        $this->assertNull(ItemService::searchedItemId('6.5'));
        $this->assertNull(ItemService::searchedItemId(''));
        $this->assertNull(ItemService::searchedItemId(null));
    }

    public function test_the_regular_item_list_finds_an_item_by_id(): void
    {
        // An existing approved store item whose name carries no digit, so only the id can match.
        $item = Item::withoutGlobalScope(StoreScope::class)
            ->whereNotNull('store_id')->where('is_approved', 1)
            ->whereRaw("name NOT REGEXP '[0-9]'")
            ->whereHas('module', fn ($module) => $module->where('module_type', '!=', 'pharmacy'))
            ->first();

        if (! $item) {
            $this->markTestSkipped('needs an approved, non-pharmacy store item');
        }

        $this->actor($item->module_id)
            ->get(route('admin.item.list', ['search' => '#'.$item->id]))
            ->assertOk()
            ->assertSee($item->getRawOriginal('name'));
    }

    public function test_the_pharmacy_list_finds_a_medicine_by_id(): void
    {
        $moduleId = DB::table('modules')->where('module_type', 'pharmacy')->orderBy('id')->value('id')
            ?? $this->markTestSkipped('a pharmacy module must exist');
        $categoryId = Category::withoutGlobalScopes()->where('module_id', $moduleId)->where('parent_id', 0)->value('id');

        $item = new Item;
        $item->name = 'zz-id-search-'.uniqid();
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

        $this->actor($moduleId)
            ->get(route('admin.item.list', ['search' => (string) $item->id]))
            ->assertOk()
            ->assertSee($item->name);

        // A word that matches nothing still finds nothing: the id branch does not open the list up.
        $this->actor($moduleId)
            ->get(route('admin.item.list', ['search' => 'zz-no-such-medicine-'.uniqid()]))
            ->assertOk()
            ->assertDontSee($item->name);
    }

    private function actor(int $moduleId)
    {
        $admin = Admin::find(1) ?? $this->markTestSkipped('admin id 1 must exist');

        return $this->actingAs($admin, 'admin')->withSession([
            'login_remember_token' => $admin->login_remember_token,
            'current_module' => $moduleId,
        ]);
    }
}
