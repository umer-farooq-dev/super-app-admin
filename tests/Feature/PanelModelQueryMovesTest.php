<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Services\Customer\UserService;
use App\Services\Item\AddonCategoryService;
use App\Services\Item\AddonService;
use App\Services\Item\CategoryService;
use App\Services\Payment\DisbursementBatchService;
use App\Services\Store\StoreService;
use App\Services\System\AnalyticScriptService;
use App\Services\System\ModuleService;
use App\Services\Zone\AdditionalDeliveryChargeService;
use App\Services\Zone\ZoneService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Model queries that left panel controllers for services (doc section 145 on). Every method here is a verbatim move,
 * proven identical by AST; these tests check each one against an independent oracle (hand-written SQL or a known row).
 */
class PanelModelQueryMovesTest extends TestCase
{
    use DatabaseTransactions;

    private function ids($collection): array
    {
        return collect($collection)->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
    }

    // ---- AdditionalDeliveryChargeController -----------------------------------------------------------

    public function test_the_charge_form_vehicle_picker_lists_active_vehicles_as_id_and_type(): void
    {
        // With the RideShare add-on on, DMVehicle carries a global scope that keeps only delivery vehicles.
        $query = DB::table('d_m_vehicles')->where('status', 1)->orderBy('id');
        if (addon_published_status('RideShare')) {
            $query->where('is_delivery', 1);
        }
        $expected = $query->pluck('type', 'id')->all();

        $rows = app(AdditionalDeliveryChargeService::class)->vehicleOptions();

        $this->assertSame(array_map('strval', array_keys($expected)), $rows->pluck('id')->map(fn ($v) => (string) $v)->all());
        foreach ($rows as $row) {
            $this->assertSame(['id', 'type'], array_keys($row->getAttributes()));
        }
    }

    public function test_minutes_to_pair_is_the_models_own_answer(): void
    {
        $svc = app(AdditionalDeliveryChargeService::class);
        foreach ([null, 0, 45, 60, 90, 120] as $minutes) {
            $this->assertSame(\App\Models\AdditionalDeliveryCharge::minutesToPair($minutes), $svc->minutesToPair($minutes), (string) $minutes);
        }
    }

    // ---- DeliveryManDisbursementController ------------------------------------------------------------

    public function test_payable_delivery_men_are_zone_wise_earners_with_a_default_method(): void
    {
        $oracle = DB::table('delivery_men')->where('type', 'zone_wise')->where('earning', 1)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('disbursement_withdrawal_methods')->whereColumn('disbursement_withdrawal_methods.delivery_man_id', 'delivery_men.id')->where('disbursement_withdrawal_methods.is_default', 1))
            ->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();

        $men = app(DisbursementBatchService::class)->payableDeliveryMen();

        $this->assertSame($oracle, $this->ids($men));
        foreach ($men as $man) {
            $this->assertSame(['id'], array_keys($man->getAttributes()));
            $this->assertTrue($man->relationLoaded('wallet') && $man->relationLoaded('disbursement_method'));
        }
    }

    /** One batch for what the delivery man is owed: earning less withdrawn and pending, less the cash he holds. */
    public function test_a_delivery_man_batch_pays_earning_less_withdrawals_and_cash_in_hand(): void
    {
        $men = app(DisbursementBatchService::class)->payableDeliveryMen();
        $man = $men->first();
        if (! $man) {
            $this->markTestSkipped('needs a payable delivery man');
        }
        $man->wallet->forceFill(['total_earning' => 500, 'total_withdrawn' => 100, 'pending_withdraw' => 20, 'collected_cash' => 30])->save();
        $before = DB::table('disbursements')->count();
        $beforeDetails = DB::table('disbursement_details')->count();
        $nextId = (DB::table('disbursements')->max('id') ?? 999) + 1;

        $result = app(DisbursementBatchService::class)->generateDeliveryManBatch(DeliveryMan::with('wallet', 'disbursement_method')->whereKey($man->id)->get(), 0);

        $this->assertTrue($result);
        $this->assertSame($before + 1, DB::table('disbursements')->count());
        $batch = DB::table('disbursements')->where('id', $nextId)->first();
        $this->assertSame('delivery_man', $batch->created_for);
        $this->assertEquals(350, $batch->total_amount, '500 - (100 + 20) - 30');
        $this->assertSame('Disbursement # '.$nextId, $batch->title);
        $this->assertSame($beforeDetails + 1, DB::table('disbursement_details')->count());
        $detail = DB::table('disbursement_details')->where('disbursement_id', $nextId)->first();
        $this->assertEquals([$man->id, 350], [$detail->delivery_man_id, $detail->disbursement_amount]);
        $this->assertEquals(370, $man->wallet->fresh()->pending_withdraw, 'the amount is now pending');
    }

    public function test_a_delivery_man_batch_with_nothing_owed_writes_nothing(): void
    {
        $man = app(DisbursementBatchService::class)->payableDeliveryMen()->first();
        if (! $man) {
            $this->markTestSkipped('needs a payable delivery man');
        }
        $man->wallet->forceFill(['total_earning' => 10, 'total_withdrawn' => 100, 'pending_withdraw' => 0, 'collected_cash' => 0])->save();
        $before = [DB::table('disbursements')->count(), DB::table('disbursement_details')->count()];

        $this->assertTrue(app(DisbursementBatchService::class)->generateDeliveryManBatch(DeliveryMan::with('wallet', 'disbursement_method')->whereKey($man->id)->get(), 0));

        $this->assertSame($before, [DB::table('disbursements')->count(), DB::table('disbursement_details')->count()]);
    }

    // ---- CouponController -----------------------------------------------------------------------------

    public function test_the_coupon_pickers_return_only_the_requested_ids_and_columns(): void
    {
        $stores = DB::table('stores')->limit(3)->pluck('id')->all();
        $users = DB::table('users')->limit(3)->pluck('id')->all();
        $zones = DB::table('zones')->limit(2)->pluck('id')->all();
        if (! $stores || ! $users || ! $zones) {
            $this->markTestSkipped('needs stores, users and zones');
        }

        $s = app(StoreService::class)->idNameByIds($stores);
        $u = app(UserService::class)->namesByIdsUnscoped($users);
        $z = app(ZoneService::class)->idNameByIds($zones);

        $this->assertSame(collect($stores)->map(fn ($v) => (int) $v)->sort()->values()->all(), $this->ids($s));
        $this->assertSame(['id', 'name'], array_keys($s->first()->getAttributes()));
        $this->assertSame(collect($users)->map(fn ($v) => (int) $v)->sort()->values()->all(), $this->ids($u));
        $this->assertSame(['id', 'f_name', 'l_name'], array_keys($u->first()->getAttributes()));
        $this->assertSame(collect($zones)->map(fn ($v) => (int) $v)->sort()->values()->all(), $this->ids($z));
        $this->assertSame(['id', 'name'], array_keys($z->first()->getAttributes()));
        $this->assertCount(0, app(ZoneService::class)->idNameByIds([]));
    }

    // ---- System/AddonController (module publish) ------------------------------------------------------

    public function test_first_or_new_by_type_finds_the_module_or_builds_an_unsaved_one(): void
    {
        $svc = app(ModuleService::class);
        $existing = DB::table('modules')->first();
        if ($existing) {
            $found = $svc->firstOrNewByType($existing->module_type, 'ignored name');
            $this->assertTrue($found->exists);
            $this->assertSame((int) DB::table('modules')->where('module_type', $existing->module_type)->orderBy('id')->value('id'), (int) $found->id);
        }

        $before = DB::table('modules')->count();
        $new = $svc->firstOrNewByType('probe-type-not-there', 'Probe Name');

        $this->assertFalse($new->exists);
        $this->assertSame(['probe-type-not-there', 'Probe Name'], [$new->module_type, $new->module_name]);
        $this->assertSame($before, DB::table('modules')->count(), 'nothing is saved by the lookup');
    }

    // ---- Item/AddonController -------------------------------------------------------------------------

    public function test_active_addon_categories_of_the_current_module_or_shared(): void
    {
        $moduleId = (int) DB::table('modules')->value('id');
        config(['module.current_module_id' => $moduleId]);
        $oracle = DB::table('addon_categories')->where('status', 1)
            ->where(fn ($q) => $q->where('module_id', $moduleId)->orWhereNull('module_id'))
            ->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();

        $rows = app(AddonCategoryService::class)->activeForCurrentModule();

        $this->assertSame($oracle, $this->ids($rows));
        foreach ($rows as $row) {
            $this->assertSame(['id', 'name'], array_keys($row->getAttributes()));
        }
    }

    public function test_module_addon_query_is_the_addons_of_stores_in_the_current_module(): void
    {
        $moduleId = (int) DB::table('stores')->value('module_id');
        config(['module.current_module_id' => $moduleId]);
        $oracle = DB::table('add_ons')->whereIn('store_id', DB::table('stores')->where('module_id', $moduleId)->select('id'))
            ->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();

        $this->assertSame($oracle, $this->ids(app(AddonService::class)->moduleAddonQuery()->get(['add_ons.id'])));
    }

    // ---- Item/CategoryController (tax) ----------------------------------------------------------------

    public function test_the_category_tax_setup_is_the_active_default_for_the_payer(): void
    {
        $row = DB::table('system_tax_setups')->where('is_active', 1)->where('is_default', 1)->first();
        if (! $row) {
            $this->markTestSkipped('needs an active default tax setup');
        }

        $found = app(CategoryService::class)->taxSetupFor($row->tax_payer);

        $this->assertSame((int) DB::table('system_tax_setups')->where('is_active', 1)->where('tax_payer', $row->tax_payer)->where('is_default', 1)->orderBy('id')->value('id'), (int) $found->id);
        $this->assertNull(app(CategoryService::class)->taxSetupFor('nobody'));
    }

    public function test_add_taxable_ties_a_category_to_a_tax(): void
    {
        $row = DB::table('system_tax_setups')->first();
        if (! $row) {
            $this->markTestSkipped('needs a tax setup');
        }
        $before = DB::table('taxables')->count();

        $taxable = app(CategoryService::class)->addTaxable(987654, $row->id, 12345);

        $this->assertSame($before + 1, DB::table('taxables')->count());
        $saved = DB::table('taxables')->where('id', $taxable->id)->first();
        $this->assertSame(['App\Models\Category', 987654, (int) $row->id, 12345], [$saved->taxable_type, (int) $saved->taxable_id, (int) $saved->system_tax_setup_id, (int) $saved->tax_id]);
    }

    // ---- Marketing/AnalyticScriptController -----------------------------------------------------------

    public function test_analytic_script_lookups(): void
    {
        $svc = app(AnalyticScriptService::class);
        DB::table('analytic_scripts')->where('type', 'meta_pixel')->delete();
        DB::table('analytic_scripts')->insert(['type' => 'meta_pixel', 'name' => 'Meta_Pixel', 'script_id' => 'px-1', 'is_active' => 1]);

        $list = $svc->listForSetup();
        $this->assertSame(['id', 'type', 'script_id', 'is_active'], array_keys($list->first()->getAttributes()));
        $this->assertSame(DB::table('analytic_scripts')->count(), $list->count());

        $this->assertSame('px-1', $svc->findByType('meta_pixel')->script_id);
        $this->assertNull($svc->findByType('no_such_type'));
        $this->assertTrue($svc->firstOrNewByType('meta_pixel')->exists);
        $new = $svc->firstOrNewByType('no_such_type');
        $this->assertFalse($new->exists);
        $this->assertNull(DB::table('analytic_scripts')->where('type', 'no_such_type')->first());
    }

    public function test_the_analytics_pages_still_work(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);
        DB::table('analytic_scripts')->where('type', 'meta_pixel')->delete();
        DB::table('analytic_scripts')->insert(['type' => 'meta_pixel', 'name' => 'Meta_Pixel', 'script_id' => 'px-9', 'is_active' => 0]);

        $this->get('admin/business-settings/marketing/analytic-setup')->assertOk()->assertSee('px-9');

        $this->post('admin/business-settings/marketing/analytic-setup-update', ['type' => 'meta_pixel', 'script_id' => 'px-10']);
        $this->assertSame('px-10', DB::table('analytic_scripts')->where('type', 'meta_pixel')->value('script_id'));

        $this->get('admin/business-settings/marketing/analytic-status?type=meta_pixel');
        $this->assertSame(1, (int) DB::table('analytic_scripts')->where('type', 'meta_pixel')->value('is_active'), 'the switch flips');
    }

    // ---- the moved WRITES (sections 145 on): the route probe only reads, so each write is pinned here ----------------------

    public function test_the_checked_flags_are_cleared_for_parcel_orders_only_then_for_all(): void
    {
        $parcel = DB::table('orders')->where('order_type', 'parcel')->first();
        $other = DB::table('orders')->where('order_type', '!=', 'parcel')->first();
        if (! $parcel || ! $other) {
            $this->markTestSkipped('needs a parcel order and another order');
        }
        DB::table('orders')->whereIn('id', [$parcel->id, $other->id])->update(['checked' => 0]);
        $svc = app(\App\Services\Order\OrderService::class);

        $svc->markParcelOrdersChecked();
        $this->assertSame([1, 0], [(int) DB::table('orders')->where('id', $parcel->id)->value('checked'), (int) DB::table('orders')->where('id', $other->id)->value('checked')]);

        $svc->markOrdersChecked();
        $this->assertSame(0, DB::table('orders')->where('checked', 0)->count());
    }

    public function test_marking_messages_seen_leaves_the_admins_own_messages_alone(): void
    {
        $message = DB::table('messages')->first();
        if (! $message) {
            $this->markTestSkipped('needs a message');
        }
        DB::table('messages')->where('conversation_id', $message->conversation_id)->update(['is_seen' => 0]);
        $svc = app(\App\Services\Chat\ConversationService::class);
        $conversation = (object) ['id' => $message->conversation_id];
        $sender = $message->sender_id;

        $svc->markSeenForAdmin($conversation, [$sender]);
        $this->assertSame(0, (int) DB::table('messages')->where('id', $message->id)->value('is_seen'), "the excluded sender's message stays unseen");

        $svc->markSeenForAdmin($conversation, [987654321]);
        $this->assertSame(0, DB::table('messages')->where('conversation_id', $message->conversation_id)->where('is_seen', '!=', 1)->count());
    }

    public function test_maintenance_settings_are_upserted_by_key_and_cleared_together(): void
    {
        $svc = app(\App\Services\System\DataSettingService::class);
        DB::table('data_settings')->where('type', 'maintenance_mode')->delete();
        DB::table('data_settings')->insert(['key' => 'unrelated_probe', 'value' => 'keep', 'type' => 'maintenance_mode']);

        $svc->saveMaintenanceSetting('maintenance_system_setup', '["vendor_panel"]');
        $svc->saveMaintenanceSetting('maintenance_system_setup', '["rider_app"]');
        $svc->saveMaintenanceSetting('maintenance_duration_setup', '{}');
        $svc->saveMaintenanceSetting('maintenance_message_setup', '{}');

        $this->assertSame(1, DB::table('data_settings')->where('type', 'maintenance_mode')->where('key', 'maintenance_system_setup')->count(), 'upsert, not insert twice');
        $this->assertSame('["rider_app"]', DB::table('data_settings')->where('key', 'maintenance_system_setup')->value('value'));
        $this->assertSame('["rider_app"]', $svc->maintenanceSystemSetupValue());

        $svc->clearMaintenanceSettings();
        $this->assertSame(['unrelated_probe'], DB::table('data_settings')->where('type', 'maintenance_mode')->pluck('key')->all());
    }

    public function test_parcel_translations_are_inserted_and_upserted_per_locale_and_field(): void
    {
        $category = app(\App\Services\Parcel\ParcelCategoryService::class);
        $instruction = app(\App\Services\Parcel\ParcelDeliveryInstructionService::class);

        $category->insertTranslations([['translationable_type' => 'App\\Models\\ParcelCategory', 'translationable_id' => 987001, 'locale' => 'bn', 'key' => 'name', 'value' => 'one']]);
        $category->saveTranslation(987001, 'bn', 'name', 'two');
        $category->saveTranslation(987001, 'bn', 'description', 'desc');
        $rows = DB::table('translations')->where('translationable_type', 'App\Models\ParcelCategory')->where('translationable_id', 987001)->orderBy('key')->pluck('value', 'key')->all();
        $this->assertSame(['description' => 'desc', 'name' => 'two'], $rows, 'the name row is updated, the description is its own row');

        $instruction->saveInstructionTranslation(987002, 'bn', 'first');
        $instruction->saveInstructionTranslation(987002, 'bn', 'second');
        $this->assertSame(['second'], DB::table('translations')->where('translationable_type', 'App\Models\ParcelDeliveryInstruction')->where('translationable_id', 987002)->pluck('value')->all());
        $this->assertSame('instruction', DB::table('translations')->where('translationable_id', 987002)->value('key'));
    }

    public function test_item_and_temp_item_images_are_written_by_id(): void
    {
        $item = DB::table('items')->first();
        $temp = DB::table('temp_products')->first();
        if (! $item) {
            $this->markTestSkipped('needs an item');
        }
        app(\App\Services\Item\ItemService::class)->updateImagesById(['id' => $item->id], ['a.png', 'b.png']);
        $this->assertSame('["a.png","b.png"]', DB::table('items')->where('id', $item->id)->value('images'));
        $this->assertNotSame('["a.png","b.png"]', DB::table('items')->where('id', '!=', $item->id)->value('images'), 'only that item');
        if ($temp) {
            app(\App\Services\Item\TempProductService::class)->updateImagesById(['id' => $temp->id], ['t.png']);
            $this->assertSame('["t.png"]', DB::table('temp_products')->where('id', $temp->id)->value('images'));
        }
    }

    public function test_an_account_transaction_is_deleted_by_id_only(): void
    {
        $a = DB::table('account_transactions')->insertGetId(['from_type' => 'store', 'from_id' => 1, 'current_balance' => 1, 'amount' => 1, 'method' => 'cash']);
        $b = DB::table('account_transactions')->insertGetId(['from_type' => 'store', 'from_id' => 1, 'current_balance' => 1, 'amount' => 1, 'method' => 'cash']);

        app(\App\Services\Payment\AccountTransactionService::class)->deleteById($a);

        $this->assertNull(DB::table('account_transactions')->find($a));
        $this->assertNotNull(DB::table('account_transactions')->find($b));
    }

    public function test_translations_of_a_pending_item_are_repointed_at_the_approved_item(): void
    {
        DB::table('translations')->insert([
            ['translationable_type' => 'App\Models\TempProduct', 'translationable_id' => 987003, 'locale' => 'bn', 'key' => 'name', 'value' => 'v'],
            ['translationable_type' => 'App\Models\TempProduct', 'translationable_id' => 987004, 'locale' => 'bn', 'key' => 'name', 'value' => 'other'],
        ]);

        app(\App\Services\System\TranslationService::class)->deleteTranslationsOf((object) ['id' => 987003], (object) ['id' => 987005]);

        $this->assertSame(['App\Models\Item', 987005], [DB::table('translations')->where('value', 'v')->value('translationable_type'), (int) DB::table('translations')->where('value', 'v')->value('translationable_id')]);
        $this->assertSame('App\Models\TempProduct', DB::table('translations')->where('value', 'other')->value('translationable_type'), 'another pending item is untouched');
    }

    public function test_brand_rows_are_pointed_at_a_new_brand_or_removed_for_items_and_their_pending_copies(): void
    {
        $svc = app(\App\Services\Item\BrandService::class);
        DB::table('ecommerce_item_details')->whereIn('item_id', [987011, 987012])->orWhereIn('temp_product_id', [987011, 987012])->delete();
        // one row at a time: a multi-row insert takes its column list from the first row and would file the temp row under item_id
        DB::table('ecommerce_item_details')->insert(['item_id' => 987011, 'brand_id' => 1]);
        DB::table('ecommerce_item_details')->insert(['temp_product_id' => 987011, 'brand_id' => 1]);
        DB::table('ecommerce_item_details')->insert(['item_id' => 987012, 'brand_id' => 1]);

        $svc->reassignBrandOfItem(['id' => 987011], 7);
        $this->assertSame([7, 7, 1], DB::table('ecommerce_item_details')->whereIn('item_id', [987011, 987012])->orWhere('temp_product_id', 987011)->orderBy('id')->pluck('brand_id')->map(fn ($v) => (int) $v)->all());

        $svc->removeBrandFromItems([987011]);
        $this->assertSame(1, DB::table('ecommerce_item_details')->whereIn('item_id', [987011, 987012])->orWhere('temp_product_id', 987011)->count(), 'only the other item keeps its row');
    }

    public function test_item_seo_data_is_created_once_per_item(): void
    {
        $item = DB::table('items')->first();
        if (! $item) {
            $this->markTestSkipped('needs an item');
        }
        DB::table('item_seo_data')->where('item_id', $item->id)->delete();
        $svc = app(\App\Services\Item\ItemSeoDataService::class);

        $svc->saveForItem($item->id);
        $svc->saveForItem($item->id);

        $this->assertSame(1, DB::table('item_seo_data')->where('item_id', $item->id)->count());
    }

    // ---- Store.translations lazy-load hit on the customer list (doc section 146) -----------------------

    public function test_customer_list_store_lookup_keeps_returning_the_raw_stored_name_in_every_locale(): void
    {
        $ids = DB::table('stores')->limit(8)->pluck('id');
        if ($ids->count() < 2) {
            $this->markTestSkipped('needs two stores');
        }
        $svc = app(\App\Services\Admin\CustomerPanelService::class);
        $original = app()->getLocale();

        try {
            foreach (['en', 'bn'] as $locale) {
                app()->setLocale($locale);
                // The old expression: it reads the bare column, so it never applies a translation.
                $this->assertSame(
                    \App\Models\Store::whereIn('id', $ids)->pluck('name', 'id')->all(),
                    $svc->storefrontLookup($ids),
                    "locale $locale"
                );
            }
        } finally {
            app()->setLocale($original);
        }

        $this->assertSame([], $svc->storefrontLookup(collect()));
    }

    // ---- Inline full-name calls that left panel controllers (doc section 147) --------------------------

    public function test_the_default_tax_setup_and_taxable_writes_match_the_tables(): void
    {
        if (! addon_published_status('TaxModule')) {
            $this->markTestSkipped('needs the TaxModule');
        }
        $svc = app(\Modules\TaxModule\Services\SystemTaxSetupService::class);
        $expected = DB::table('system_tax_setups')->where('is_active', 1)->where('is_default', 1)->first();

        $this->assertSame($expected?->id, $svc->defaultSetup()?->id);

        $setup = DB::table('system_tax_setups')->first();
        $tax = DB::table('taxes')->first();
        if (! $setup || ! $tax) {
            $this->markTestSkipped('needs a tax setup and a tax');
        }
        $svc->addTaxable('App\\Models\\TempProduct', 987654, $setup->id, $tax->id);
        $this->assertSame(1, DB::table('taxables')->where(['taxable_type' => 'App\\Models\\TempProduct', 'taxable_id' => 987654, 'tax_id' => $tax->id])->count());

        $svc->repointTaxables(987654, 987655);
        $this->assertSame(0, DB::table('taxables')->where(['taxable_type' => 'App\\Models\\TempProduct', 'taxable_id' => 987654])->count());
        $this->assertSame(1, DB::table('taxables')->where(['taxable_type' => 'App\\Models\\Item', 'taxable_id' => 987655])->count());
    }

    public function test_a_stores_categories_come_back_by_priority_and_the_small_finds_match_the_tables(): void
    {
        $storeId = DB::table('stores')->value('id');
        if ($storeId) {
            // Three active categories with different priorities and one inactive, so the order and the filter are both exercised.
            $now = now();
            $row = fn ($name, $priority, $status) => ['store_id' => $storeId, 'name' => $name, 'priority' => $priority, 'status' => $status, 'created_at' => $now, 'updated_at' => $now];
            $low = DB::table('store_categories')->insertGetId($row('row7 low', 1, 1));
            $high = DB::table('store_categories')->insertGetId($row('row7 high', 9, 1));
            $mid = DB::table('store_categories')->insertGetId($row('row7 mid', 5, 1));
            $off = DB::table('store_categories')->insertGetId($row('row7 off', 99, 0));

            $got = app(\App\Services\Store\StoreCategoryService::class)->activeByPriorityForStore($storeId)->pluck('id')->all();
            $mine = array_values(array_intersect($got, [$low, $high, $mid, $off]));

            $this->assertSame([$high, $mid, $low], $mine);
        }

        $this->assertSame(
            DB::table('offline_payment_methods')->where('status', 1)->count(),
            app(\App\Services\Payment\SettingService::class)->activeOfflineMethodCount()
        );

        $dm = DB::table('delivery_men')->first();
        if ($dm) {
            $this->assertSame((int) $dm->id, (int) app(\App\Services\DeliveryMan\DeliveryManService::class)->findDeliveryManById($dm->id)->id);
        }
        $this->assertNull(app(\App\Services\DeliveryMan\DeliveryManService::class)->findDeliveryManById(0));
    }
}
