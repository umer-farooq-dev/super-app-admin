<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Category;
use App\Models\Item;
use App\Models\Module;
use App\Models\Order;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Models\User;
use App\Observers\OrderObserver;
use App\Services\Item\PharmacyItemService;
use App\Services\Order\CartService;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\AI\app\Models\CustomerPreferenceSummary;
use Modules\AI\app\Services\AiChatService;
use Modules\AI\app\Services\Personalization\PersonalizationService;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Entities\VehicleCategory;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The chat sets the module the way ModuleCheckMiddleware does, personalisation reads that module
 * whether it is a Module model or an array, and a pharmacy medicine's signals score the pharmacy
 * the customer used — the medicine itself belongs to no store.
 */
class AiChatPersonalizationContextTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::query()->first();
        if (! $user) {
            $this->markTestSkipped('needs a customer');
        }
        $this->user = $user;

        Queue::fake();
        DB::table('business_settings')->updateOrInsert(['key' => 'customer_personalization_status'], ['value' => '1']);
        Helpers::clearBusinessSettingsCache();
        BusinessSettingService::forgetCache();
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        BusinessSettingService::forgetCache();
        RentalTripTypes::forget();
        parent::tearDown();
    }

    public function test_a_chat_with_a_module_sets_the_current_module(): void
    {
        $module = Module::query()->first();
        if (! $module) {
            $this->markTestSkipped('needs a module');
        }

        new AiChatService(null, $module->id);

        $this->assertInstanceOf(Module::class, config('module.current_module_data'));
        $this->assertSame($module->id, config('module.current_module_data')->id);
    }

    public function test_a_chat_without_a_known_module_sets_nothing(): void
    {
        new AiChatService(null, null);
        $this->assertNull(config('module.current_module_data'));

        new AiChatService(null, (int) DB::table('modules')->max('id') + 1000);
        $this->assertNull(config('module.current_module_data'));
    }

    public function test_item_personalisation_reads_a_module_model(): void
    {
        $module = Module::query()->first();
        $item = Item::query()->first();
        if (! $module || ! $item) {
            $this->markTestSkipped('needs a module and an item');
        }

        CustomerPreferenceSummary::updateOrCreate(['user_id' => $this->user->id, 'module_id' => $module->id], ['top_items' => [$item->id], 'update_count' => 0]);
        Config::set('module.current_module_data', $module);

        $sql = PersonalizationService::applyItemPersonalization(Item::query(), $this->user->id)->toSql();

        $this->assertStringContainsString('CASE WHEN items.id = '.$item->id, $sql);
    }

    public function test_a_storeless_medicine_scores_the_pharmacy_named(): void
    {
        [$item, $store] = $this->medicineAndPharmacy();

        $before = $this->storeScore($store);
        PersonalizationService::recordItemAction($this->user->id, $item->id, 'cart', $store->id);

        $this->assertSame($before + 7.0, $this->storeScore($store));
    }

    public function test_a_storeless_medicine_without_a_pharmacy_scores_no_store(): void
    {
        [$item, $store] = $this->medicineAndPharmacy();

        $before = $this->storeScore($store);
        PersonalizationService::recordItemAction($this->user->id, $item->id, 'cart');

        $this->assertSame($before, $this->storeScore($store));
    }

    public function test_an_item_with_its_own_store_keeps_scoring_that_store(): void
    {
        $item = Item::query()->whereNotNull('store_id')->first();
        $other = $item ? Store::query()->where('id', '!=', $item->store_id)->first() : null;
        if (! $item || ! $other) {
            $this->markTestSkipped('needs an item with a store and a second store');
        }

        $before = $this->storeScore($other);
        PersonalizationService::recordItemAction($this->user->id, $item->id, 'cart', $other->id);

        $this->assertSame($before, $this->storeScore($other));
    }

    public function test_a_pharmacy_cart_line_scores_its_pharmacy(): void
    {
        [$item, $store] = $this->medicineAndPharmacy();

        $before = $this->storeScore($store);
        app(CartService::class)->create([
            'user_id' => $this->user->id, 'module_id' => $item->module_id, 'store_id' => $store->id,
            'item_id' => $item->id, 'is_guest' => 0, 'item_type' => Item::class, 'reel_id' => null,
            'price' => 10, 'quantity' => 1, 'variation' => [],
        ]);

        $this->assertSame($before + 7.0, $this->storeScore($store));
    }

    public function test_the_pharmacy_list_puts_the_customers_picks_first(): void
    {
        [$older, $store] = $this->medicineAndPharmacy();
        $module = Module::findOrFail($older->module_id);

        $categoryId = DB::table('categories')->insertGetId([
            'name' => 'zz-ai-cat-'.uniqid(), 'module_id' => $module->id, 'parent_id' => 0, 'position' => 0,
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('items')->where('id', $older->id)->update(['category_id' => $categoryId]);
        $newer = $this->medicine($module->id, $categoryId);
        $this->listing($newer, $store);

        Config::set('module.current_module_data', $module);
        $filters = ['zone_ids' => [$store->zone_id], 'module_id' => $module->id, 'category_ids' => [$categoryId]];
        $ids = fn (array $extra) => collect(app(PharmacyItemService::class)->getCustomerList($filters + $extra, ['per_page' => 10])->items())->pluck('id')->all();

        $this->assertSame([$newer->id, $older->id], $ids([]));

        CustomerPreferenceSummary::updateOrCreate(['user_id' => $this->user->id, 'module_id' => $module->id], ['top_items' => [$older->id], 'update_count' => 0]);

        $this->assertSame([$older->id, $newer->id], $ids(['user_id' => $this->user->id]));
        // An explicit sort keeps its own order.
        DB::table('items')->where('id', $newer->id)->update(['order_count' => 5]);
        $this->assertSame([$newer->id, $older->id], $ids(['user_id' => $this->user->id, 'filter' => ['popular']]));
    }

    public function test_a_delivered_pharmacy_order_scores_its_pharmacy(): void
    {
        [$item, $store] = $this->medicineAndPharmacy();
        $template = DB::table('orders')->first();
        if (! $template) {
            $this->markTestSkipped('needs an order to copy');
        }

        $row = (array) $template;
        unset($row['id']);
        $orderId = DB::table('orders')->insertGetId(array_merge($row, [
            'user_id' => $this->user->id, 'is_guest' => 0, 'store_id' => $store->id, 'module_id' => $store->module_id,
            'order_status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]));
        DB::table('order_details')->insert([
            'order_id' => $orderId, 'item_id' => $item->id, 'price' => 20, 'quantity' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $before = $this->storeScore($store);
        $order = Order::findOrFail($orderId);
        $order->order_status = 'delivered';
        app(OrderObserver::class)->updated($order);

        $this->assertSame($before + 10.0, $this->storeScore($store));
    }

    public function test_item_personalisation_orders_the_table_it_is_given(): void
    {
        $this->buildRentalVehicle();
        $grocery = Module::query()->where('module_type', 'grocery')->first();
        if (! $grocery) {
            $this->markTestSkipped('needs a grocery module');
        }

        CustomerPreferenceSummary::updateOrCreate(['user_id' => $this->user->id, 'module_id' => $grocery->id], [
            'top_items' => [$this->vehicleId], 'top_categories' => [1], 'top_stores' => [$this->storeId], 'update_count' => 0,
        ]);
        // A grocery module is current, but the rows being ordered are vehicles.
        Config::set('module.current_module_data', $grocery);

        $query = PersonalizationService::applyItemPersonalization(Vehicle::query(), $this->user->id);

        $this->assertStringContainsString('vehicles.id = '.$this->vehicleId, $query->toSql());
        $this->assertStringContainsString('vehicles.provider_id', $query->toSql());
        $this->assertStringNotContainsString('items.', $query->toSql());
        $query->limit(1)->get();
    }

    public function test_item_personalisation_leaves_an_unknown_table_alone(): void
    {
        $module = Module::query()->first();
        CustomerPreferenceSummary::updateOrCreate(['user_id' => $this->user->id, 'module_id' => $module->id], ['top_items' => [1], 'update_count' => 0]);
        Config::set('module.current_module_data', $module);

        $query = PersonalizationService::applyItemPersonalization(Store::query(), $this->user->id);

        $this->assertStringNotContainsString('CASE', $query->toSql());
    }

    public function test_category_personalisation_orders_the_table_it_is_given(): void
    {
        $this->buildRentalVehicle();
        $grocery = Module::query()->where('module_type', 'grocery')->first();
        $categoryId = (int) DB::table('vehicle_categories')->insertGetId(['name' => 'zz-ai-vcat-'.uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        if (! $grocery) {
            $this->markTestSkipped('needs a grocery module');
        }

        CustomerPreferenceSummary::updateOrCreate(['user_id' => $this->user->id, 'module_id' => $grocery->id], ['top_categories' => [$categoryId], 'update_count' => 0]);
        Config::set('module.current_module_data', $grocery);

        $vehicleCategories = PersonalizationService::applyCategoryPersonalization(VehicleCategory::query(), $this->user->id);
        $this->assertStringContainsString('vehicle_categories.id = '.$categoryId, $vehicleCategories->toSql());
        $vehicleCategories->limit(1)->get();

        // And the other way round: a rental module current, ordering the shop categories.
        $rental = Module::findOrFail($this->moduleId);
        CustomerPreferenceSummary::updateOrCreate(['user_id' => $this->user->id, 'module_id' => $rental->id], ['top_categories' => [$categoryId], 'update_count' => 0]);
        Config::set('module.current_module_data', $rental);

        $categories = PersonalizationService::applyCategoryPersonalization(Category::query(), $this->user->id);
        $this->assertStringContainsString('categories.id = ', $categories->toSql());
        $this->assertStringNotContainsString('vehicle_categories', $categories->toSql());
        $categories->limit(1)->get();
    }

    public function test_the_vehicle_context_quotes_vehicle_prices(): void
    {
        $this->buildRentalVehicle();

        $method = new \ReflectionMethod(PersonalizationService::class, 'buildVehicleContext');
        $context = $method->invoke(null, [$this->vehicleId]);

        $this->assertStringContainsString('driver: 20/hourly', $context);
        $this->assertStringContainsString('80/day_wise', $context);
        $this->assertStringContainsString('self: 15/hourly', $context);
    }

    public function test_vehicle_keywords_skip_an_inactive_providers_vehicles(): void
    {
        $this->buildRentalVehicle();
        $keyword = 'zzaikw'.uniqid();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['name' => $keyword.'a']);

        $inactiveProvider = DB::table('stores')->insertGetId([
            'name' => 'zz-ai-inactive-provider', 'phone' => '01700000002', 'vendor_id' => DB::table('vendors')->value('id'),
            'zone_id' => $this->zoneId, 'module_id' => $this->moduleId, 'status' => 1, 'active' => 0,
            'store_business_model' => 'commission', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $hidden = DB::table('vehicles')->insertGetId([
            'name' => $keyword.'b', 'provider_id' => $inactiveProvider, 'zone_id' => $this->zoneId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $method = new \ReflectionMethod(PersonalizationService::class, 'resolveKeywordsToIds');
        $resolved = $method->invoke(null, [$keyword], [], [], [], $this->moduleId, 'vehicle');

        $this->assertContains($this->vehicleId, $resolved['primary']);
        $this->assertNotContains($hidden, $resolved['primary']);
    }

    private function buildRentalVehicle(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental module is off');
        }

        $this->buildRentalFixtures();
    }

    /** @return array{0: Item, 1: Store} a medicine one pharmacy in its zone sells */
    private function medicineAndPharmacy(): array
    {
        $store = Store::active()
            ->whereHas('module', fn ($module) => $module->where('module_type', 'pharmacy')->where('status', 1))
            ->whereHas('zone.modules', fn ($modules) => $modules->whereColumn('modules.id', 'stores.module_id'))
            ->first();

        if (! $store) {
            $this->markTestSkipped('needs an active pharmacy store');
        }

        $categoryId = (int) DB::table('categories')->where('module_id', $store->module_id)->where('parent_id', 0)->where('status', 1)->value('id');
        $item = $this->medicine((int) $store->module_id, $categoryId);
        $this->listing($item, $store);

        return [$item, $store];
    }

    private function medicine(int $moduleId, int $categoryId): Item
    {
        $item = new Item;
        $item->forceFill([
            'name' => 'zz-ai-med-'.uniqid(),
            'module_id' => $moduleId,
            'store_id' => null,
            'category_id' => $categoryId,
            'price' => 25,
            'stock' => 0,
            'is_approved' => 1,
            'status' => 1,
            'images' => [],
            'variations' => '[]',
            'choice_options' => '[]',
            'attributes' => '[]',
            'add_ons' => '[]',
            'food_variations' => '[]',
        ])->save();

        return $item;
    }

    private function listing(Item $item, Store $store): PharmacyStoreItem
    {
        return PharmacyStoreItem::create([
            'item_id' => $item->id, 'store_id' => $store->id, 'price' => 20, 'discount' => 0,
            'discount_type' => 'percent', 'stock' => 10, 'variations' => [], 'status' => 1,
        ]);
    }

    private function storeScore(Store $store): float
    {
        return (float) DB::table('customer_preferences')
            ->where(['user_id' => $this->user->id, 'preference_type' => 'store', 'reference_id' => $store->id, 'module_id' => $store->module_id])
            ->value('score');
    }
}
