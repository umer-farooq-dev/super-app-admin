<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ConversationController;
use App\Http\Controllers\Admin\DatabaseBackupController;
use App\Models\Admin;
use App\Contracts\Repositories\AddonRepositoryInterface;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Events\Promotion\PromotionInvitationSent;
use App\Http\Controllers\Admin\Item\AddonController;
use App\Http\Controllers\Admin\Item\CategoryController;
use App\Http\Requests\Admin\AddonBulkImportRequest;
use App\Http\Requests\Admin\CategoryBulkImportRequest;
use App\Services\Item\AddonService;
use App\Services\Item\CategoryService;
use App\Contracts\Repositories\StoreRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use Mockery;
use App\Models\Conversation;
use App\Models\Disbursement;
use App\Models\DisbursementDetails;
use App\Models\StoreWallet;
use App\Models\HappyHour;
use App\Models\HappyHourStore;
use App\Models\Store;
use App\Services\Admin\AdminService;
use App\Services\Item\ItemBulkService;
use App\Services\Item\ItemService;
use App\Services\Promotion\BundleService;
use App\Services\Payment\DisbursementBatchService;
use App\Services\Report\ItemOrderAggregateService;
use Illuminate\Http\Request;
use App\Services\Promotion\HappyHourAdminService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Panel controllers that stopped importing the `DB` facade (doc section 136). Each case pins what the move must not change.
 *
 * - `ConversationController::scopeUnread()` used `DB::raw(...)`, which is `new Expression(...)`: the SQL and the rows must be identical.
 * - `DatabaseBackupController::currentAdminSurvived()` read `admins` with `DB::table()`; it now asks `AdminService::existsById()`, the same query.
 * - The two disbursement controllers' status changes and the store batch generation were `DB::transaction` blocks (doc section 137); they are
 *   `DisbursementBatchService::update{Store,DeliveryMan}Status(es)` and `generateStoreBatch()` now. Money moves only inside the rolled-back test transaction.
 * - The Addon and Category bulk imports wrapped `addByChunk()`/`updateByChunk()` in a manual begin/commit/rollBack in the controller (doc section 138);
 *   the transaction is inside the repository methods now, and rethrows after the rollback so the controller's `catch` and toast are unchanged.
 * - `ReportController` had 22 `DB::raw()` calls (now `new Expression()`, the same object) and two `DB::table('order_details')` subqueries, which are
 *   `Report\ItemOrderAggregateService::byCreatedDate()` / `byScheduledDate()` now (doc section 139). Checked against SQL written out separately below.
 * - The admin item bulk import (`ItemController::bulk_import_data`) kept two manual begin/commit/rollBack blocks; they are `ItemBulkService::insertImported()` and
 *   `updateImported()` now (doc section 140), rolling back and rethrowing so the controller's `catch`, log line and toast are unchanged.
 * - `ItemController::update()` and `approved()` wrote the pharmacy/ecommerce/SEO detail tables with six `DB::table()` statements; they are
 *   `ItemService::savePharmacyDetails/saveItemBrand/adoptTemp*()` now (doc section 140).
 * - `HappyHourController::addStore()` wrapped the enrolment writes in `DB::transaction`; that statement is now `HappyHourAdminService::enrollStores()`.
 */
class PanelDbFacadeMovesTest extends TestCase
{
    use DatabaseTransactions;

    private function unreadSql(): string
    {
        return "CASE WHEN conversations.sender_type = 'admin' THEN conversations.receiver_id ELSE conversations.sender_id END";
    }

    private function viaController()
    {
        $controller = (new ReflectionClass(ConversationController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($controller, 'scopeUnread');

        return $method->invoke($controller, Conversation::query());
    }

    private function viaFacade()
    {
        return Conversation::query()->where('unread_message_count', '>', 0)
            ->whereHas('last_message', function ($builder) {
                $builder->whereColumn('messages.sender_id', DB::raw($this->unreadSql()));
            });
    }

    public function test_the_unread_filter_builds_the_same_sql_as_the_facade_version(): void
    {
        $this->assertSame($this->viaFacade()->toSql(), $this->viaController()->toSql());
        $this->assertStringContainsString($this->unreadSql(), $this->viaController()->toSql());
        $this->assertSame($this->viaFacade()->getBindings(), $this->viaController()->getBindings());
    }

    public function test_the_unread_filter_returns_the_same_rows_as_the_facade_version(): void
    {
        $this->assertSame($this->viaFacade()->orderBy('id')->pluck('id')->all(), $this->viaController()->orderBy('id')->pluck('id')->all());
    }

    public function test_the_admin_existence_check_answers_for_a_present_and_a_missing_row(): void
    {
        $id = (int) Admin::query()->value('id');
        $service = app(AdminService::class);

        $this->assertTrue($service->existsById($id));
        $this->assertFalse($service->existsById(999999999));
    }

    public function test_the_backup_controller_treats_a_missing_id_and_a_missing_row_as_not_surviving(): void
    {
        $controller = (new ReflectionClass(DatabaseBackupController::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($controller, 'currentAdminSurvived');
        $id = (int) Admin::query()->value('id');

        $this->assertTrue($method->invoke($controller, $id));
        $this->assertFalse($method->invoke($controller, 999999999));
        $this->assertFalse($method->invoke($controller, null));
        $this->assertFalse($method->invoke($controller, 0));
    }

    public function test_a_failing_lookup_counts_as_not_surviving(): void
    {
        $this->mock(AdminService::class, fn ($mock) => $mock->shouldReceive('existsById')->andThrow(new \RuntimeException('database is gone')));
        $controller = (new ReflectionClass(DatabaseBackupController::class))->newInstanceWithoutConstructor();

        $this->assertFalse((new ReflectionMethod($controller, 'currentAdminSurvived'))->invoke($controller, 1));
    }

    // ---- HappyHourAdminService::enrollStores

    private function openHappyHourAndFreeStores(int $howMany): array
    {
        $hh = HappyHour::where('module_id', 4)->get()->first(fn ($h) => ! $h->hasEnded());
        if (! $hh) {
            $this->markTestSkipped('no open happy hour in module 4');
        }
        $stores = Store::where('module_id', 4)->whereNotIn('id', HappyHourStore::where('happy_hour_id', $hh->id)->pluck('store_id'))->limit($howMany)->get()->all();
        if (count($stores) < $howMany) {
            $this->markTestSkipped("fewer than $howMany free stores in module 4");
        }

        return [$hh, $stores];
    }

    public function test_enrolling_stores_adds_one_pending_admin_request_each(): void
    {
        Carbon::setTestNow('2026-11-08 12:00:00');
        [$hh, $stores] = $this->openHappyHourAndFreeStores(2);

        app(HappyHourAdminService::class)->enrollStores($hh, $stores);

        $rows = HappyHourStore::where('happy_hour_id', $hh->id)->whereIn('store_id', array_map(fn ($s) => $s->id, $stores))->orderBy('store_id')->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(HappyHourStore::STATUS_PENDING, $row->status);
            $this->assertSame('admin', $row->requested_by);
            $this->assertSame(0, (int) $row->checked);
            $this->assertSame('2026-11-08 12:00:00', $row->joined_at->format('Y-m-d H:i:s'));
        }
    }

    public function test_enrolling_nothing_writes_nothing(): void
    {
        [$hh] = $this->openHappyHourAndFreeStores(1);
        $before = HappyHourStore::count();

        app(HappyHourAdminService::class)->enrollStores($hh, []);

        $this->assertSame($before, HappyHourStore::count());
    }

    /** One bad store must undo the whole batch: that is what the transaction is for. */
    public function test_a_failure_part_way_leaves_no_rows_behind(): void
    {
        [$hh, $stores] = $this->openHappyHourAndFreeStores(1);
        $broken = new Store();   // no id: its row cannot be written
        $before = HappyHourStore::count();

        try {
            app(HappyHourAdminService::class)->enrollStores($hh, [$stores[0], $broken]);
            $this->fail('the second store should have failed');
        } catch (\Throwable $e) {
            $this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
        }

        $this->assertSame($before, HappyHourStore::count(), 'the first store must not stay enrolled');
    }

    /** The route end to end, with the invitation event faked so no listener (notification, mail, push) runs. */
    public function test_the_add_store_route_enrols_the_stores_and_dispatches_one_invitation_each(): void
    {
        Event::fake([PromotionInvitationSent::class]);
        [$hh, $stores] = $this->openHappyHourAndFreeStores(2);
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);

        $res = $this->postJson("admin/happy-hour/add-store/{$hh->id}", ['store_ids' => array_map(fn ($s) => $s->id, $stores)]);

        if ($res->status() === 403) {
            $this->markTestSkipped('that happy hour no longer accepts stores: '.json_encode($res->json('errors')));
        }
        $res->assertOk();
        $this->assertSame(2, $res->json('added'));
        $this->assertSame([], $res->json('skipped'));
        Event::assertDispatchedTimes(PromotionInvitationSent::class, 2);
        $this->assertSame(2, HappyHourStore::where('happy_hour_id', $hh->id)->whereIn('store_id', array_map(fn ($s) => $s->id, $stores))->where('requested_by', 'admin')->count());
    }

    // ---- DisbursementBatchService (section 137)

    private function storePayout(): DisbursementDetails
    {
        $payout = DisbursementDetails::whereNotNull('vendor_id')->where('status', 'pending')->orderBy('id')->first();
        if (! $payout || ! StoreWallet::where('vendor_id', $payout->vendor_id)->exists()) {
            $this->markTestSkipped('no pending store payout with a wallet');
        }

        return $payout;
    }

    public function test_completing_a_store_payout_moves_the_money_and_rolls_the_batch_up(): void
    {
        $payout = $this->storePayout();
        $wallet = StoreWallet::where('vendor_id', $payout->vendor_id)->first();
        $amount = (float) $payout->disbursement_amount;

        app(DisbursementBatchService::class)->updateStoreStatus($payout->id, 'completed');

        $this->assertSame('completed', $payout->fresh()->status);
        $after = $wallet->fresh();
        $this->assertEqualsWithDelta((float) $wallet->pending_withdraw - $amount, (float) $after->pending_withdraw, 0.001);
        $this->assertEqualsWithDelta((float) $wallet->total_withdrawn + $amount, (float) $after->total_withdrawn, 0.001);
        $this->assertSame(1, DB::table('withdraw_requests')->where('transaction_note', $payout->id)->where('vendor_id', $payout->vendor_id)->count());
        // The batch is `completed` only when every one of its payouts is; with others still open it is `partially_completed`.
        $batchDone = DB::table('disbursement_details')->where('disbursement_id', $payout->disbursement_id)->where('status', '!=', 'completed')->doesntExist();
        $this->assertSame($batchDone ? 'completed' : 'partially_completed', Disbursement::find($payout->disbursement_id)->status);
    }

    /**
     * A wallet whose balance is exactly zero on paper (38280.06 - (25670.45 + 18925.99 - 6316.38)) comes out as -7.3e-12 in floating
     * point. The balance guards compared that with `< 0` and refused the payout; they now round to the money precision first.
     */
    public function test_a_wallet_balance_of_exactly_zero_does_not_block_a_payout_but_a_real_shortfall_does(): void
    {
        $payout = $this->storePayout();
        DB::table('disbursement_details')->where('id', $payout->id)->update(['disbursement_amount' => 18925.99]);
        $setWallet = fn (float $earning) => DB::table('store_wallets')->where('vendor_id', $payout->vendor_id)->update([
            'total_earning' => $earning, 'total_withdrawn' => 25670.45, 'pending_withdraw' => 18925.99, 'collected_cash' => -6316.38,
        ]);

        $this->assertLessThan(0.0, 38280.06 - (25670.45 + 18925.99 + -6316.38), 'the dust this test is about');

        $setWallet(38280.05);   // one cent short: still refused
        try {
            app(DisbursementBatchService::class)->updateStoreStatus($payout->id, 'completed');
            $this->fail('a real shortfall must still be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsStringIgnoringCase('balance', $e->getMessage());
        }
        $this->assertSame('pending', $payout->fresh()->status);

        $setWallet(38280.06);   // exactly zero: goes through
        app(DisbursementBatchService::class)->updateStoreStatus($payout->id, 'completed');
        $this->assertSame('completed', $payout->fresh()->status);
    }

    public function test_the_bulk_form_changes_only_the_named_vendors_and_a_missing_batch_changes_nothing(): void
    {
        $payout = $this->storePayout();
        $svc = app(DisbursementBatchService::class);

        $svc->updateStoreStatuses(new Request(['disbursement_id' => $payout->disbursement_id, 'status' => 'completed']));   // no vendor named
        $this->assertSame('pending', $payout->fresh()->status);

        $svc->updateStoreStatuses(new Request(['disbursement_id' => $payout->disbursement_id, 'vendor_ids' => [$payout->vendor_id], 'status' => 'canceled']));
        $this->assertSame('canceled', $payout->fresh()->status);

        $this->expectException(\Throwable::class);
        $svc->updateStoreStatuses(new Request(['disbursement_id' => 999999999, 'vendor_ids' => [$payout->vendor_id], 'status' => 'completed']));
    }

    /** One payout that cannot be applied must undo the ones already applied in the same call. */
    public function test_a_failure_on_a_later_payout_undoes_the_earlier_one(): void
    {
        $payout = $this->storePayout();
        $second = DisbursementDetails::find(DB::table('disbursement_details')->insertGetId([
            'disbursement_id' => $payout->disbursement_id, 'vendor_id' => 999999999, 'store_id' => null, 'disbursement_amount' => 1,
            'payment_method' => $payout->payment_method, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]));
        $wallet = StoreWallet::where('vendor_id', $payout->vendor_id)->first();

        try {
            app(DisbursementBatchService::class)->updateStoreStatuses(new Request([
                'disbursement_id' => $payout->disbursement_id, 'vendor_ids' => [$payout->vendor_id, $second->vendor_id], 'status' => 'completed',
            ]));
            $this->fail('the second payout has no wallet and must fail');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('wallet', strtolower($e->getMessage()));
        }

        $this->assertSame('pending', $payout->fresh()->status, 'the first payout must not stay completed');
        $this->assertEquals($wallet->pending_withdraw, $wallet->fresh()->pending_withdraw);
        $this->assertSame(0, DB::table('withdraw_requests')->where('transaction_note', $payout->id)->count());
    }

    public function test_a_completed_delivery_man_payout_cannot_be_cancelled_but_can_go_back_to_pending(): void
    {
        $payout = DisbursementDetails::whereNotNull('delivery_man_id')->where('status', 'completed')->first();
        if (! $payout) {
            $this->markTestSkipped('no completed delivery-man payout');
        }
        $svc = app(DisbursementBatchService::class);

        try {
            $svc->updateDeliveryManStatus($payout->id, 'canceled');
            $this->fail('cancelling a completed payout must be refused');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Cannot cancel completed', $e->getMessage());
        }
        $this->assertSame('completed', $payout->fresh()->status);

        $svc->updateDeliveryManStatus($payout->id, 'pending');
        $this->assertSame('pending', $payout->fresh()->status);
        $this->assertSame('pending', Disbursement::find($payout->disbursement_id)->status, 'the batch follows its payouts');
    }

    public function test_generating_the_store_batch_creates_one_batch_and_a_second_call_finds_nothing_left(): void
    {
        $batches = Disbursement::count();

        $this->assertTrue(app(DisbursementBatchService::class)->generateStoreBatch(
            \App\Models\Vendor::where('status', 1)->whereHas('stores', fn ($q) => $q->where('status', 1))->has('disbursement_method')->with('disbursement_method')->select(['id'])->get(),
            0
        ));
        $created = Disbursement::count() - $batches;
        $this->assertLessThanOrEqual(1, $created);

        if ($created === 1) {
            $batch = Disbursement::orderByDesc('id')->first();
            $this->assertSame('store', $batch->created_for);
            $this->assertEqualsWithDelta((float) DisbursementDetails::where('disbursement_id', $batch->id)->sum('disbursement_amount'), (float) $batch->total_amount, 0.001);
            $this->assertSame('Disbursement # '.$batch->id, $batch->title);
        }

        // the wallets now carry what was just batched, so nothing is owed a second time
        $this->assertTrue(app(DisbursementBatchService::class)->generateStoreBatch(
            \App\Models\Vendor::where('status', 1)->whereHas('stores', fn ($q) => $q->where('status', 1))->has('disbursement_method')->with('disbursement_method')->select(['id'])->get(),
            0
        ));
        $this->assertSame($batches + $created, Disbursement::count());
    }

    /** The minimum is strict: a vendor owed exactly the minimum is not batched. */
    public function test_a_vendor_owed_exactly_the_minimum_is_not_batched(): void
    {
        $vendors = \App\Models\Vendor::where('status', 1)->whereHas('stores', fn ($q) => $q->where('status', 1))->has('disbursement_method')->with('disbursement_method')->select(['id'])->get();
        $owedBy = function ($vendor) {
            $w = StoreWallet::where('vendor_id', $vendor->id)->first();
            if (! $w) {
                return 0;
            }
            $owed = $w->total_withdrawn + $w->pending_withdraw + $w->collected_cash;

            return ((string) $w->total_earning > (string) $owed) ? ($w->total_earning - $owed) : 0;
        };
        $largest = $vendors->map($owedBy)->max();
        if (! $largest) {
            $this->markTestSkipped('no vendor is owed anything');
        }
        $batches = Disbursement::count();

        app(DisbursementBatchService::class)->generateStoreBatch($vendors, $largest);

        $this->assertSame($batches, Disbursement::count(), 'nobody is owed MORE than the largest balance');
    }

    // ---- the routes still reach the service

    private function asAdmin(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);
    }

    public function test_the_store_status_routes_change_the_payout_through_the_service(): void
    {
        $payout = $this->storePayout();
        $this->asAdmin();

        $res = $this->getJson('admin/transactions/store-disbursement/status?'.http_build_query(['disbursement_id' => $payout->disbursement_id, 'vendor_ids' => [$payout->vendor_id], 'status' => 'canceled']));
        $res->assertOk();
        $this->assertSame('success', $res->json('status'));
        $this->assertSame('canceled', $payout->fresh()->status);

        $this->get("admin/transactions/store-disbursement/change-status/{$payout->id}/pending")->assertRedirect();
        $this->assertSame('pending', $payout->fresh()->status);
    }

    public function test_the_delivery_man_status_routes_report_the_refusal_and_apply_the_change(): void
    {
        $payout = DisbursementDetails::whereNotNull('delivery_man_id')->where('status', 'completed')->first();
        if (! $payout) {
            $this->markTestSkipped('no completed delivery-man payout');
        }
        $this->asAdmin();

        $res = $this->getJson('admin/transactions/dm-disbursement/status?'.http_build_query(['disbursement_id' => $payout->disbursement_id, 'delivery_man_ids' => [$payout->delivery_man_id], 'status' => 'canceled']));
        $this->assertSame('error', $res->json('status'));
        $this->assertStringContainsString('Cannot cancel completed', $res->json('message'));
        $this->assertSame('completed', $payout->fresh()->status);

        $this->get("admin/transactions/dm-disbursement/change-status/{$payout->id}/pending")->assertRedirect();
        $this->assertSame('pending', $payout->fresh()->status);
    }

    // ---- bulk imports: the transaction is inside the repository now (section 138)

    private function addonRows(int $n, string $prefix = 'PROBE'): array
    {
        $base = (array) DB::table('add_ons')->first();
        unset($base['id']);

        return array_map(fn ($i) => ['name' => "$prefix $i"] + $base, range(1, $n));
    }

    private function categoryRows(int $n, string $prefix = 'probe'): array
    {
        $base = (array) DB::table('categories')->where('parent_id', 0)->first();
        unset($base['id']);

        return array_map(fn ($i) => ['name' => "$prefix $i", 'slug' => "$prefix-$i-".uniqid()] + $base, range(1, $n));
    }

    public function test_the_addon_import_inserts_every_row_in_chunks(): void
    {
        $before = DB::table('add_ons')->count();

        $level = DB::transactionLevel();
        app(AddonRepositoryInterface::class)->addByChunk($this->addonRows(150));

        $this->assertSame($before + 150, DB::table('add_ons')->count(), 'two chunks: 100 and 50');
        $this->assertSame($level, DB::transactionLevel(), 'the import must commit what it opened');
    }

    /** The second chunk fails; the first chunk's 100 rows must not stay. */
    public function test_a_failing_addon_import_leaves_no_rows_behind_and_rethrows(): void
    {
        $level = DB::transactionLevel();
        $before = DB::table('add_ons')->count();
        $rows = $this->addonRows(100);
        $rows[] = ['id' => (int) DB::table('add_ons')->value('id')] + $this->addonRows(1)[0];   // duplicate primary key, in the second chunk

        try {
            app(AddonRepositoryInterface::class)->addByChunk($rows);
            $this->fail('a duplicate id must fail');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('Duplicate', $e->getMessage());
        }

        $this->assertSame($before, DB::table('add_ons')->count());
        $this->assertSame($level, DB::transactionLevel(), 'the rollback must close what the import opened');
    }

    public function test_the_addon_update_changes_existing_rows_and_adds_new_ones(): void
    {
        $existing = (array) DB::table('add_ons')->first();
        $new = ['id' => (int) DB::table('add_ons')->max('id') + 1000] + $this->addonRows(1)[0];

        $level = DB::transactionLevel();
        app(AddonRepositoryInterface::class)->updateByChunk([['name' => 'CHANGED', 'price' => 77.5] + $existing, $new]);
        $this->assertSame($level, DB::transactionLevel(), 'the update must commit what it opened');

        $this->assertSame('CHANGED', DB::table('add_ons')->where('id', $existing['id'])->value('name'));
        $this->assertEquals(77.5, DB::table('add_ons')->where('id', $existing['id'])->value('price'));
        $this->assertTrue(DB::table('add_ons')->where('id', $new['id'])->exists());
    }

    public function test_a_failing_addon_update_undoes_the_chunk_that_already_ran(): void
    {
        $level = DB::transactionLevel();
        $existing = (array) DB::table('add_ons')->first();
        $rows = array_fill(0, 100, ['name' => 'CHANGED'] + $existing);
        $rows[] = ['bogus_column' => 1] + $existing;   // the second chunk cannot run

        try {
            app(AddonRepositoryInterface::class)->updateByChunk($rows);
            $this->fail('an unknown column must fail');
        } catch (\Illuminate\Database\QueryException) {
        }

        $this->assertSame($existing['name'], DB::table('add_ons')->where('id', $existing['id'])->value('name'));
        $this->assertSame($level, DB::transactionLevel(), 'the rollback must close what the update opened');
    }

    public function test_the_category_import_inserts_rows_and_their_storage_entries(): void
    {
        $before = DB::table('categories')->count();
        $rows = $this->categoryRows(3);

        $level = DB::transactionLevel();
        app(CategoryRepositoryInterface::class)->addByChunk($rows);
        $this->assertSame($level, DB::transactionLevel(), 'the import must commit what it opened');

        $this->assertSame($before + 3, DB::table('categories')->count());
        $ids = DB::table('categories')->whereIn('slug', array_column($rows, 'slug'))->pluck('id');
        $this->assertCount(3, $ids);
        $this->assertSame(3, DB::table('storages')->where('data_type', \App\Models\Category::class)->whereIn('data_id', $ids)->count());
    }

    public function test_a_failing_category_import_leaves_no_rows_or_storage_entries_behind(): void
    {
        $level = DB::transactionLevel();
        $before = DB::table('categories')->count();
        $storages = DB::table('storages')->count();
        $rows = $this->categoryRows(2);
        $rows[] = ['id' => (int) DB::table('categories')->value('id')] + $this->categoryRows(1, 'dup')[0];   // duplicate primary key, last row

        try {
            app(CategoryRepositoryInterface::class)->addByChunk($rows);
            $this->fail('a duplicate id must fail');
        } catch (\Illuminate\Database\QueryException) {
        }

        $this->assertSame($before, DB::table('categories')->count(), 'the two rows before the bad one must be undone');
        $this->assertSame($storages, DB::table('storages')->count());
        $this->assertSame($level, DB::transactionLevel(), 'the rollback must close what the import opened');
    }

    public function test_the_category_update_changes_existing_rows_and_adds_unknown_ones(): void
    {
        $existing = (array) DB::table('categories')->where('parent_id', 0)->first();
        $new = $this->categoryRows(1, 'upd')[0];

        $level = DB::transactionLevel();
        app(CategoryRepositoryInterface::class)->updateByChunk([['priority' => 9] + $existing, $new]);
        $this->assertSame($level, DB::transactionLevel(), 'the update must commit what it opened');

        $this->assertSame(9, (int) DB::table('categories')->where('id', $existing['id'])->value('priority'));
        $this->assertTrue(DB::table('categories')->where('slug', $new['slug'])->exists());
    }

    public function test_a_failing_category_update_undoes_the_chunk_that_already_ran(): void
    {
        $level = DB::transactionLevel();
        $existing = (array) DB::table('categories')->where('parent_id', 0)->first();
        $rows = array_fill(0, 100, ['priority' => 9] + $existing);
        $rows[] = ['bogus_column' => 1] + $this->categoryRows(1, 'bad')[0];

        try {
            app(CategoryRepositoryInterface::class)->updateByChunk($rows);
            $this->fail('an unknown column must fail');
        } catch (\Illuminate\Database\QueryException) {
        }

        $this->assertSame((int) $existing['priority'], (int) DB::table('categories')->where('id', $existing['id'])->value('priority'));
        $this->assertSame($level, DB::transactionLevel(), 'the rollback must close what the update opened');
    }

    // ---- the controllers: a failing import is still caught and reported, a good one still says so

    /** The newest toast: the list accumulates over the test, so only the last belongs to the call just made. */
    private function lastToast(): string
    {
        $all = array_map(fn ($m) => ($m['type'] ?? '?').': '.($m['message'] ?? ''), session('toastr::messages') ?? []);

        return $all ? end($all) : '-';
    }

    public function test_the_addon_controller_reports_a_failed_import_and_a_good_one(): void
    {
        foreach ([[true, 'success: '], [false, 'error: Failed to import data']] as [$works, $expected]) {
            $this->flushSession();
            $repo = Mockery::mock(AddonRepositoryInterface::class);
            $works ? $repo->shouldReceive('addByChunk')->once() : $repo->shouldReceive('addByChunk')->once()->andThrow(new \Exception('boom'));
            $service = Mockery::mock(AddonService::class);
            $service->shouldReceive('getImportData')->andReturn([['name' => 'x']]);
            $controller = new AddonController($repo, $service, Mockery::mock(TranslationRepositoryInterface::class), Mockery::mock(StoreRepositoryInterface::class));
            $request = AddonBulkImportRequest::create('/x', 'POST', [], [], ['products_file' => \Illuminate\Http\UploadedFile::fake()->create('a.xlsx', 2)]);

            $controller->importBulkData($request);

            $this->assertStringStartsWith($expected, $this->lastToast(), $works ? 'good import' : 'failed import');
        }
    }

    public function test_the_category_controller_reports_a_failed_update_and_a_good_one(): void
    {
        foreach ([[true, 'success: Updated successfully'], [false, 'error: Failed to import data']] as [$works, $expected]) {
            $this->flushSession();
            $repo = Mockery::mock(CategoryRepositoryInterface::class);
            $works ? $repo->shouldReceive('updateByChunk')->once() : $repo->shouldReceive('updateByChunk')->once()->andThrow(new \Exception('boom'));
            $service = Mockery::mock(CategoryService::class);
            $service->shouldReceive('getImportData')->andReturn([['name' => 'x']]);
            $controller = new CategoryController($repo, $service, Mockery::mock(TranslationRepositoryInterface::class));
            $request = CategoryBulkImportRequest::create('/x', 'POST', [], [], ['products_file' => \Illuminate\Http\UploadedFile::fake()->create('a.xlsx', 2)]);

            $controller->updateBulkData($request);

            $this->assertSame($expected, $this->lastToast(), $works ? 'good update' : 'failed update');
        }
    }

    // ---- Report\ItemOrderAggregateService (section 139)

    /** The per-item totals, written out as plain SQL here and NOT copied from the service. */
    private function oracle(string $dateColumn, ?string $from, ?string $to, ?int $storeId = null, ?array $storeIds = null): array
    {
        $where = ["o.order_status in ('delivered','refund_requested','refund_request_canceled')"];
        $bind = [];
        if ($from && $to) {
            $where[] = "$dateColumn between ? and ?";
            array_push($bind, $from, $to);
        }
        if ($storeId) {
            $where[] = 'o.store_id = ?';
            $bind[] = $storeId;
        }
        if ($storeIds !== null) {
            $where[] = 'o.store_id in ('.($storeIds ? implode(',', array_map('intval', $storeIds)) : 'null').')';
        }
        $rows = DB::select('select od.item_id, count(distinct o.id) as orders_count, sum(od.quantity) as orders_sum_quantity, sum(od.price * od.quantity) as orders_sum_price, '
            .'sum(od.discount_on_item * od.quantity) + sum(ifnull(od.bogo_free_value, 0) * od.quantity) as total_discount '
            .'from order_details od join orders o on o.id = od.order_id where '.implode(' and ', $where).' group by od.item_id', $bind);

        return collect($rows)->keyBy('item_id')->map(fn ($r) => array_map('floatval', (array) $r))->all();
    }

    private function totals($query): array
    {
        return $query->get()->keyBy('item_id')->map(fn ($r) => array_map('floatval', (array) $r))->all();
    }

    private function assertSameTotals(array $expected, array $actual, string $why): void
    {
        $this->assertSame(array_keys($expected), array_keys($actual), "$why: the same items");
        foreach ($expected as $item => $row) {
            foreach ($row as $col => $value) {
                $this->assertEqualsWithDelta($value, $actual[$item][$col], 0.001, "$why: item $item $col");
            }
        }
    }

    public function test_the_item_totals_by_created_date_match_plain_sql_for_every_filter(): void
    {
        $svc = app(ItemOrderAggregateService::class);
        $store = (int) DB::table('orders')->whereIn('order_status', ['delivered', 'refund_requested'])->value('store_id');
        $zone = \App\Models\Zone::first();
        if (! $store || ! $zone || ! DB::table('order_details')->exists()) {
            $this->markTestSkipped('no delivered orders / zone');
        }

        $this->assertSameTotals($this->oracle('od.created_at', null, null), $this->totals($svc->byCreatedDate(null, null)), 'all time');
        $this->assertSameTotals($this->oracle('od.created_at', '2020-01-01 00:00:00', '2030-12-31 23:59:59'), $this->totals($svc->byCreatedDate('2020-01-01 00:00:00', '2030-12-31 23:59:59')), 'wide range');
        $this->assertSameTotals($this->oracle('od.created_at', '2021-01-01 00:00:00', '2021-12-31 23:59:59'), $this->totals($svc->byCreatedDate('2021-01-01 00:00:00', '2021-12-31 23:59:59')), 'one year');
        $this->assertSameTotals($this->oracle('od.created_at', null, null, $store), $this->totals($svc->byCreatedDate(null, null, null, (object) ['id' => $store])), 'one store');
        $zoneStores = \App\Models\Store::withoutGlobalScopes()->where('zone_id', $zone->id)->pluck('id')->all();
        $this->assertSameTotals($this->oracle('od.created_at', null, null, null, $zoneStores), $this->totals($svc->byCreatedDate(null, null, $zone)), 'one zone');
    }

    public function test_the_item_totals_by_scheduled_date_use_the_orders_schedule_column(): void
    {
        if (! DB::table('order_details')->exists()) {
            $this->markTestSkipped('no order lines');
        }
        $svc = app(ItemOrderAggregateService::class);

        $this->assertSameTotals($this->oracle('o.schedule_at', null, null), $this->totals($svc->byScheduledDate(null, null)), 'all time');
        $this->assertSameTotals($this->oracle('o.schedule_at', '2020-01-01 00:00:00', '2030-12-31 23:59:59'), $this->totals($svc->byScheduledDate('2020-01-01 00:00:00', '2030-12-31 23:59:59')), 'wide range');
        $this->assertSameTotals($this->oracle('o.schedule_at', '2021-01-01 00:00:00', '2021-12-31 23:59:59'), $this->totals($svc->byScheduledDate('2021-01-01 00:00:00', '2021-12-31 23:59:59')), 'one year');
    }

    public function test_a_period_that_has_no_orders_gives_no_rows_and_a_half_open_range_is_ignored(): void
    {
        $svc = app(ItemOrderAggregateService::class);

        $this->assertSame([], $this->totals($svc->byCreatedDate('1999-01-01 00:00:00', '1999-01-02 00:00:00')));
        $this->assertSame([], $this->totals($svc->byScheduledDate('1999-01-01 00:00:00', '1999-01-02 00:00:00')));
        $this->assertSameTotals($this->totals($svc->byCreatedDate(null, null)), $this->totals($svc->byCreatedDate('2020-01-01 00:00:00', null)), 'one end only means no period');
        $this->assertSameTotals($this->totals($svc->byScheduledDate(null, null)), $this->totals($svc->byScheduledDate(null, '2030-12-31 23:59:59')), 'one end only means no period');
    }

    /**
     * In the dev data the date columns of one row hold the same value, so a filter on the wrong column answers the same. Rows with
     * deliberately different dates in each column make the column that is filtered on observable.
     */
    private function lineWithDistinctDates(): array
    {
        $order = DB::table('orders')->where('order_status', 'delivered')->first();
        $line = $order ? DB::table('order_details')->where('order_id', $order->id)->first() : null;
        if (! $line) {
            $this->markTestSkipped('no delivered order with a line');
        }
        $newOrder = (array) $order;
        unset($newOrder['id']);
        $newOrder['created_at'] = '2031-01-01 00:00:00';
        $newOrder['updated_at'] = '2032-01-01 00:00:00';
        $newOrder['schedule_at'] = '2001-06-01 12:00:00';
        $orderId = DB::table('orders')->insertGetId($newOrder);
        $newLine = (array) $line;
        unset($newLine['id']);
        $newLine['order_id'] = $orderId;
        $newLine['created_at'] = '2000-06-01 12:00:00';
        $newLine['updated_at'] = '2033-01-01 00:00:00';
        DB::table('order_details')->insert($newLine);

        return [$line->item_id, $orderId];
    }

    public function test_the_created_date_filter_reads_the_order_line_creation_date_and_nothing_else(): void
    {
        [$item] = $this->lineWithDistinctDates();
        $svc = app(ItemOrderAggregateService::class);

        $in = $this->totals($svc->byCreatedDate('2000-01-01 00:00:00', '2000-12-31 23:59:59'));
        $this->assertArrayHasKey($item, $in, 'the line was created in 2000');
        $this->assertSame(1.0, $in[$item]['orders_count']);
        $this->assertSame([], $this->totals($svc->byCreatedDate('2033-01-01 00:00:00', '2033-12-31 23:59:59')), 'its updated_at is 2033, which must not count');
        $this->assertSame([], $this->totals($svc->byCreatedDate('2031-01-01 00:00:00', '2031-12-31 23:59:59')), 'its ORDER was created in 2031, which must not count');
    }

    public function test_the_scheduled_filter_reads_the_orders_schedule_date_and_nothing_else(): void
    {
        [$item] = $this->lineWithDistinctDates();
        $svc = app(ItemOrderAggregateService::class);

        $in = $this->totals($svc->byScheduledDate('2001-01-01 00:00:00', '2001-12-31 23:59:59'));
        $this->assertArrayHasKey($item, $in, 'the order was scheduled for 2001');
        $this->assertSame(1.0, $in[$item]['orders_count']);
        $this->assertSame([], $this->totals($svc->byScheduledDate('2031-01-01 00:00:00', '2031-12-31 23:59:59')), 'the order was CREATED in 2031, which must not count');
        $this->assertSame([], $this->totals($svc->byScheduledDate('2000-01-01 00:00:00', '2000-12-31 23:59:59')), 'the line was created in 2000, which must not count');
    }

    // ---- ItemBulkService::insertImported / updateImported (section 140)

    private function itemRows(int $n, string $prefix = 'Probe'): array
    {
        $base = (array) DB::table('items')->whereNotNull('store_id')->first();
        unset($base['id']);

        return array_map(fn ($i) => ['name' => "$prefix $i", 'image' => 'p.png'] + $base, range(1, $n));
    }

    public function test_the_item_import_inserts_every_row_with_its_storage_entry_in_two_chunks(): void
    {
        $before = DB::table('items')->count();
        $storages = DB::table('storages')->where('data_type', \App\Models\Item::class)->count();
        $level = DB::transactionLevel();

        app(ItemBulkService::class)->insertImported($this->itemRows(130), collect(), 'food');

        $this->assertSame($before + 130, DB::table('items')->count());
        $this->assertSame($storages + 130, DB::table('storages')->where('data_type', \App\Models\Item::class)->count());
        $this->assertSame($level, DB::transactionLevel(), 'the import must commit what it opened');
    }

    public function test_the_item_import_adds_a_brand_row_only_for_ecommerce_and_grocery_and_pharmacy_details_only_for_pharmacy(): void
    {
        $svc = app(ItemBulkService::class);
        $sheet = collect([['BrandId' => 1, 'IsPrescriptionRequired' => 1, 'CommonConditions' => 2, 'IsBasic' => 1, 'UnitValue' => '5mg', 'Manufacturer' => 'Acme']]);
        $count = fn ($t) => DB::table($t)->count();

        [$e, $p] = [$count('ecommerce_item_details'), $count('pharmacy_item_details')];
        $svc->insertImported($this->itemRows(1), $sheet, 'food');
        $this->assertSame([$e, $p], [$count('ecommerce_item_details'), $count('pharmacy_item_details')], 'food adds neither');

        $svc->insertImported($this->itemRows(1, 'E'), $sheet, 'ecommerce');
        $this->assertSame($e + 1, $count('ecommerce_item_details'));
        $this->assertSame(1, (int) DB::table('ecommerce_item_details')->orderByDesc('id')->value('brand_id'));

        $svc->insertImported($this->itemRows(1, 'G'), $sheet, 'grocery');
        $this->assertSame($e + 2, $count('ecommerce_item_details'));

        $svc->insertImported($this->itemRows(1, 'P'), $sheet, 'pharmacy');
        $this->assertSame($p + 1, $count('pharmacy_item_details'));
        $row = DB::table('pharmacy_item_details')->orderByDesc('id')->first();
        $this->assertSame(['5mg', 'Acme'], [$row->unit_value, $row->manufacturer]);
        $this->assertSame([1, 2, 1], [(int) $row->is_prescription_required, (int) $row->common_condition_id, (int) $row->is_basic]);
    }

    /** The second chunk fails; the first chunk's 100 items and their storage entries must not stay. */
    public function test_a_failing_item_import_leaves_nothing_behind_and_rethrows(): void
    {
        $before = DB::table('items')->count();
        $storages = DB::table('storages')->count();
        $level = DB::transactionLevel();
        $rows = $this->itemRows(100);
        $rows[] = ['id' => (int) DB::table('items')->value('id')] + $this->itemRows(1, 'Dup')[0];   // duplicate primary key, in the second chunk

        try {
            app(ItemBulkService::class)->insertImported($rows, collect(), 'food');
            $this->fail('a duplicate id must fail');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('Duplicate', $e->getMessage());
        }

        $this->assertSame($before, DB::table('items')->count());
        $this->assertSame($storages, DB::table('storages')->count());
        $this->assertSame($level, DB::transactionLevel(), 'the rollback must close what the import opened');
    }

    public function test_the_item_update_changes_existing_items_adds_unknown_ones_and_skips_store_less_ones(): void
    {
        $existing = (array) DB::table('items')->whereNotNull('store_id')->first();
        $storeless = (array) DB::table('items')->whereNull('store_id')->first();
        $new = ['id' => (int) DB::table('items')->max('id') + 5000] + $this->itemRows(1, 'New')[0];
        $rows = [['name' => 'RENAMED', 'image' => 'p.png'] + $existing, $new];
        if ($storeless) {
            $rows[] = ['name' => 'MUST NOT CHANGE', 'image' => 'p.png'] + $storeless;
        }
        $level = DB::transactionLevel();
        DB::table('storages')->where('data_type', \App\Models\Item::class)->where('data_id', $existing['id'])->delete();   // so it can only come back from this import

        app(ItemBulkService::class)->updateImported($rows, collect([[], [], []]), 'food');

        $this->assertSame('RENAMED', DB::table('items')->where('id', $existing['id'])->value('name'));
        $this->assertTrue(DB::table('items')->where('id', $new['id'])->exists(), 'an unknown id is inserted');
        if ($storeless) {
            $this->assertSame($storeless['name'], DB::table('items')->where('id', $storeless['id'])->value('name'), 'a store-less (shared) item is skipped');
        }
        $this->assertSame($level, DB::transactionLevel());
        $this->assertTrue(DB::table('storages')->where('data_type', \App\Models\Item::class)->where('data_id', $existing['id'])->where('key', 'image')->exists(), 'the updated item has its storage entry');
        $this->assertTrue(DB::table('storages')->where('data_type', \App\Models\Item::class)->where('data_id', $new['id'])->where('key', 'image')->exists(), 'the inserted item has its storage entry');
    }

    public function test_the_item_update_writes_the_brand_and_pharmacy_sidecars_by_id(): void
    {
        $existing = (array) DB::table('items')->whereNotNull('store_id')->first();
        $row = ['image' => 'p.png'] + $existing;
        $svc = app(ItemBulkService::class);

        $svc->updateImported([$row], collect([['BrandId' => 7]]), 'ecommerce');
        $this->assertSame(7, (int) DB::table('ecommerce_item_details')->where('item_id', $existing['id'])->value('brand_id'));
        $svc->updateImported([$row], collect([['BrandId' => 8]]), 'ecommerce');
        $this->assertSame(1, DB::table('ecommerce_item_details')->where('item_id', $existing['id'])->count(), 'updateOrInsert: one row per item');
        $this->assertSame(8, (int) DB::table('ecommerce_item_details')->where('item_id', $existing['id'])->value('brand_id'));

        $svc->updateImported([$row], collect([['IsPrescriptionRequired' => 1, 'CommonConditions' => 3, 'IsBasic' => 0, 'UnitValue' => '1g', 'Manufacturer' => 'M1']]), 'pharmacy');
        $svc->updateImported([$row], collect([['IsPrescriptionRequired' => 0, 'CommonConditions' => 4, 'IsBasic' => 1, 'UnitValue' => '2g', 'Manufacturer' => 'M2']]), 'pharmacy');
        $this->assertSame(1, DB::table('pharmacy_item_details')->where('item_id', $existing['id'])->count(), 'inserted once, then updated');
        $d = DB::table('pharmacy_item_details')->where('item_id', $existing['id'])->first();
        $this->assertSame(['2g', 'M2', 4], [$d->unit_value, $d->manufacturer, (int) $d->common_condition_id]);
    }

    public function test_a_failing_item_update_undoes_the_chunk_that_already_ran(): void
    {
        $existing = (array) DB::table('items')->whereNotNull('store_id')->first();
        $level = DB::transactionLevel();
        $rows = array_fill(0, 100, ['name' => 'RENAMED', 'image' => 'p.png'] + $existing);
        $rows[] = ['bogus_column' => 1, 'id' => $existing['id'], 'image' => 'p.png'] + $existing;   // the second chunk cannot run

        try {
            app(ItemBulkService::class)->updateImported($rows, collect(), 'food');
            $this->fail('an unknown column must fail');
        } catch (\Illuminate\Database\QueryException) {
        }

        $this->assertSame($existing['name'], DB::table('items')->where('id', $existing['id'])->value('name'));
        $this->assertSame($level, DB::transactionLevel(), 'the rollback must close what the update opened');
    }

    /** The controller still catches a failed import, logs it and answers with the message as a toast. */
    public function test_the_import_route_reports_a_service_failure_as_a_toast_and_changes_nothing(): void
    {
        $this->mock(ItemBulkService::class, fn ($m) => $m->shouldReceive('insertImported')->once()->andThrow(new \Exception('boom from the service')));
        $food = DB::table('items')->where('module_id', 4)->whereNotNull('store_id')->first();
        $path = sys_get_temp_dir().'/probe-item-'.uniqid().'.xlsx';
        (new \Rap2hpoutre\FastExcel\FastExcel(collect([['Id' => 0, 'Name' => 'Probe', 'Description' => 'd', 'Image' => 'p.png', 'Images' => '[]', 'CategoryId' => 70, 'SubCategoryId' => 86, 'UnitId' => 1, 'Stock' => 5, 'Price' => 10, 'Discount' => 0,
            'DiscountType' => 'percent', 'AvailableTimeStarts' => '08:00:00', 'AvailableTimeEnds' => '20:00:00', 'Variations' => '[]', 'ChoiceOptions' => '[]', 'AddOns' => '[]', 'Attributes' => '[]',
            'StoreId' => $food->store_id, 'ModuleId' => 4, 'Status' => 'active', 'Veg' => 'yes', 'Recommended' => 'no']])))->export($path);
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);
        $before = DB::table('items')->count();

        try {
            $this->post('admin/item/bulk-import', ['button' => 'import', 'products_file' => new \Illuminate\Http\UploadedFile($path, 'products_file.xlsx', null, null, true)])->assertRedirect();
        } finally {
            @unlink($path);
        }

        $this->assertSame('error: boom from the service', $this->lastToast());
        $this->assertSame($before, DB::table('items')->count());
    }

    public function test_both_imports_fill_the_derived_zone_and_top_category_columns(): void
    {
        $store = DB::table('stores')->whereNotNull('zone_id')->first();
        $sub = DB::table('categories')->where('parent_id', '!=', 0)->first();
        if (! $store || ! $sub) {
            $this->markTestSkipped('needs a store with a zone and a sub-category');
        }
        $row = ['store_id' => $store->id, 'category_id' => $sub->id, 'zone_id' => null, 'top_category_id' => null, 'image' => 'p.png'] + $this->itemRows(1)[0];
        $svc = app(ItemBulkService::class);

        $svc->insertImported([$row], collect(), 'food');
        $inserted = DB::table('items')->orderByDesc('id')->first();
        $this->assertSame([(int) $store->zone_id, (int) $sub->parent_id], [(int) $inserted->zone_id, (int) $inserted->top_category_id], 'insert');

        DB::table('items')->where('id', $inserted->id)->update(['zone_id' => null, 'top_category_id' => null]);
        $svc->updateImported([['id' => $inserted->id] + $row], collect(), 'food');
        $updated = DB::table('items')->where('id', $inserted->id)->first();
        $this->assertSame([(int) $store->zone_id, (int) $sub->parent_id], [(int) $updated->zone_id, (int) $updated->top_category_id], 'update');
    }

    public function test_only_the_insert_reprices_bundles_and_it_does_so_with_the_new_item_ids(): void
    {
        $seen = null;
        $this->mock(BundleService::class, function ($m) use (&$seen) {
            $m->shouldReceive('repriceForItems')->once()->andReturnUsing(function (array $ids) use (&$seen) {
                $seen = $ids;
            });
        });

        app(ItemBulkService::class)->insertImported($this->itemRows(3), collect(), 'food');

        $newest = DB::table('items')->orderByDesc('id')->limit(3)->pluck('id')->sort()->values()->all();
        $this->assertSame($newest, collect($seen)->sort()->values()->all());

        $this->mock(BundleService::class, fn ($m) => $m->shouldNotReceive('repriceForItems'));
        $existing = (array) DB::table('items')->whereNotNull('store_id')->first();
        app(ItemBulkService::class)->updateImported([['image' => 'p.png'] + $existing], collect(), 'food');
    }

    // ---- ItemService: the detail tables and the temp-product hand-over (section 140)

    private function anItemId(): int
    {
        return (int) DB::table('items')->whereNotNull('store_id')->value('id');
    }

    public function test_pharmacy_details_are_created_once_and_then_updated_by_item_id(): void
    {
        $item = $this->anItemId();
        DB::table('pharmacy_item_details')->where('item_id', $item)->delete();
        $other = (int) DB::table('items')->whereNotNull('store_id')->where('id', '!=', $item)->value('id');
        DB::table('pharmacy_item_details')->where('item_id', $other)->delete();
        // a neighbour that shares the condition id: a save that is not keyed by the item would update this row instead
        DB::table('pharmacy_item_details')->insert(['item_id' => $other, 'common_condition_id' => 3, 'is_basic' => 0, 'is_prescription_required' => 0, 'is_rejected' => 0, 'unit_value' => 'keep', 'manufacturer' => 'keep']);
        $svc = app(ItemService::class);
        $details = fn ($tag) => ['common_condition_id' => 3, 'is_basic' => 1, 'is_prescription_required' => 1, 'unit_value' => "u-$tag", 'manufacturer' => "m-$tag"];

        $rows = DB::table('pharmacy_item_details')->count();
        $svc->savePharmacyDetails($item, $details('one'));
        $this->assertSame($rows + 1, DB::table('pharmacy_item_details')->count(), 'the first save adds a row (it must not take over somebody else\'s)');
        $svc->savePharmacyDetails($item, $details('two'));
        $this->assertSame($rows + 1, DB::table('pharmacy_item_details')->count(), 'the second save adds none');

        $this->assertSame(1, DB::table('pharmacy_item_details')->where('item_id', $item)->count(), 'one row per item');
        $row = DB::table('pharmacy_item_details')->where('item_id', $item)->first();
        $this->assertSame(['u-two', 'm-two', 3], [$row->unit_value, $row->manufacturer, (int) $row->common_condition_id]);
        $this->assertSame(['keep', 'keep'], [DB::table('pharmacy_item_details')->where('item_id', $other)->value('unit_value'), DB::table('pharmacy_item_details')->where('item_id', $other)->value('manufacturer')], 'another item is untouched');
    }

    public function test_an_items_brand_is_created_once_and_then_updated(): void
    {
        $item = $this->anItemId();
        DB::table('ecommerce_item_details')->where('item_id', $item)->delete();
        $svc = app(ItemService::class);

        $svc->saveItemBrand($item, 5);
        $svc->saveItemBrand($item, 6);
        $svc->saveItemBrand($item, null);

        $this->assertSame(1, DB::table('ecommerce_item_details')->where('item_id', $item)->count());
        $this->assertNull(DB::table('ecommerce_item_details')->where('item_id', $item)->value('brand_id'), 'a cleared brand is stored as null');
    }

    public function test_approving_a_temp_product_hands_its_detail_rows_to_the_item_and_only_those(): void
    {
        $item = $this->anItemId();
        $temp = 987654321;
        $otherTemp = 987654322;
        DB::table('pharmacy_item_details')->insert([['temp_product_id' => $temp, 'item_id' => null, 'is_basic' => 0, 'is_prescription_required' => 0, 'is_rejected' => 0], ['temp_product_id' => $otherTemp, 'item_id' => null, 'is_basic' => 0, 'is_prescription_required' => 0, 'is_rejected' => 0]]);
        DB::table('ecommerce_item_details')->insert([['temp_product_id' => $temp, 'item_id' => null], ['temp_product_id' => $otherTemp, 'item_id' => null]]);
        DB::table('item_seo_data')->insert([['temp_item_id' => $temp, 'item_id' => null], ['temp_item_id' => $otherTemp, 'item_id' => null]]);
        $svc = app(ItemService::class);
        $held = DB::table('pharmacy_item_details')->where('item_id', $item)->count();

        $svc->adoptTempPharmacyDetails($temp, $item);
        $svc->adoptTempEcommerceDetails($temp, $item);
        $svc->adoptTempSeoData($temp, $item);

        $this->assertSame($held + 1, DB::table('pharmacy_item_details')->where('item_id', $item)->count(), 'exactly the one temp row became the item\'s');
        $this->assertFalse(DB::table('pharmacy_item_details')->where('temp_product_id', $temp)->exists(), 'the temp link is cleared');
        $this->assertFalse(DB::table('ecommerce_item_details')->where('temp_product_id', $temp)->exists());
        $this->assertFalse(DB::table('item_seo_data')->where('temp_item_id', $temp)->exists());
        $this->assertSame(1, DB::table('ecommerce_item_details')->where('item_id', $item)->count());
        $this->assertSame(1, DB::table('item_seo_data')->where('item_id', $item)->count());
        // the other temp product's rows are still waiting
        $this->assertTrue(DB::table('pharmacy_item_details')->where('temp_product_id', $otherTemp)->whereNull('item_id')->exists());
        $this->assertTrue(DB::table('ecommerce_item_details')->where('temp_product_id', $otherTemp)->whereNull('item_id')->exists());
        $this->assertTrue(DB::table('item_seo_data')->where('temp_item_id', $otherTemp)->whereNull('item_id')->exists());
    }

    public function test_the_item_controller_no_longer_touches_the_detail_tables_itself(): void
    {
        $source = file_get_contents(base_path('app/Http/Controllers/Admin/ItemController.php'));

        $this->assertStringNotContainsString('DB::', $source);
        $this->assertStringNotContainsString("Facades\\DB;", $source);
        foreach (['adoptTempPharmacyDetails', 'savePharmacyDetails', 'saveItemBrand', 'adoptTempEcommerceDetails', 'adoptTempSeoData', 'insertImported', 'updateImported'] as $method) {
            $this->assertStringContainsString("->$method(", $source, $method);
        }
    }

    // ---- section 141: Admin/POSController ----------------------------------------------------------------

    private function posAdmin(): void
    {
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);
    }

    /** The customer picker answers `{id, text}` with text = "first last (phone)", at most 8 rows, no image url. */
    public function test_the_pos_customer_picker_answers_id_and_text_only(): void
    {
        $user = DB::table('users')->whereNotNull('phone')->where('phone', '!=', '')->first();
        if (! $user) {
            $this->markTestSkipped('needs a customer with a phone');
        }
        $this->posAdmin();

        $rows = $this->get('admin/pos/customers?q='.urlencode($user->phone))->assertOk()->json();

        $mine = collect($rows)->firstWhere('id', $user->id);
        $this->assertNotNull($mine);
        $this->assertSame(['id', 'text'], array_keys($mine));
        $this->assertSame($user->f_name.' '.$user->l_name.' ('.$user->phone.')', $mine['text']);
        $this->assertLessThanOrEqual(8, count($rows));
    }

    /**
     * place_order answers 403 when the cart holds an item it cannot order for this store. It used to call DB::rollBack() first with no
     * transaction of its own open -- a no-op in production, but inside a test it closed the test's transaction. It must now
     * leave the transaction level and the orders table alone.
     */
    public function test_pos_place_order_403_reply_leaves_the_transaction_alone(): void
    {
        $customer = DB::table('users')->first();
        $item = DB::table('items')->where('status', 1)->whereNotNull('store_id')->where('module_id', '!=', 2)->first();
        $store = $item ? Store::withoutGlobalScopes()->where('id', '!=', $item->store_id)->where('store_business_model', '!=', 'unsubscribed')->first() : null;
        if (! $customer || ! $item || ! $store) {
            $this->markTestSkipped('needs a customer, an item and a second store');
        }
        $this->posAdmin();
        $level = DB::transactionLevel();
        $orders = DB::table('orders')->count();

        $res = $this->withSession([
            'cart' => [['item_id' => $item->id, 'quantity' => 1, 'item_type' => 'App\\Models\\Item'], 'tax' => 0],
            'address' => ['distance' => 0, 'delivery_fee' => 0],
        ])->post('admin/pos/order', ['user_id' => $customer->id, 'type' => 'cash_on_delivery', 'store_id' => $store->id]);

        // Which 403 depends on how the item resolves under the admin's current module; both go through the same reply.
        $res->assertStatus(403);
        $this->assertNotEmpty($res->json('errors.0.code'));
        $this->assertSame($level, DB::transactionLevel(), 'the reply must not close a transaction it did not open');
        $this->assertSame($orders, DB::table('orders')->count());
    }

    // ---- section 142: Admin/Promotion/BogoOfferController -> BogoOfferAdminService -----------------------

    /** An offer and an orderable item. The image is a name that is not on disk, so the freeze copies no file. */
    private function bogoFixture(): array
    {
        $item = \App\Models\Item::withoutGlobalScope(\App\Scopes\ZoneScope::class)->active()->with(['module', 'store'])->first();
        if (! $item || ! $item->store) {
            $this->markTestSkipped('dataset has no listable item with a store');
        }
        $item->forceFill([
            'status' => 1, 'is_approved' => 1, 'maximum_cart_quantity' => null, 'available_time_starts' => null, 'available_time_ends' => null,
            'stock' => 999, 'variations' => json_encode([]), 'food_variations' => json_encode([]), 'price' => 100, 'discount' => 0,
            'image' => 'probe-not-on-disk-'.uniqid().'.png',
        ])->saveQuietly();
        \App\Models\Store::whereKey($item->store_id)->update(['status' => 1]);
        $offer = \App\Models\BogoOffer::create([
            'module_id' => $item->module_id, 'title' => 'move probe', 'buy_qty' => 1, 'get_qty' => 1,
            'start_date' => now()->subDay(), 'end_date' => now()->addWeek(), 'status' => 1,
        ]);

        return [$offer, $item->fresh(['module', 'store'])];
    }

    private function bogoLines(\App\Models\Item $item, int $quantity = 1): array
    {
        return [['item_id' => $item->id, 'quantity' => $quantity]];
    }

    public function test_enroll_store_writes_the_admin_request_and_its_frozen_lines_together(): void
    {
        [$offer, $item] = $this->bogoFixture();
        $this->travelTo(now()->startOfSecond());

        app(\App\Services\Promotion\BogoOfferAdminService::class)->enrollStore($offer, (int) $item->store_id, 'sig-1', $this->bogoLines($item), $this->bogoLines($item));

        $enrollment = \App\Models\BogoOfferStore::where('bogo_offer_id', $offer->id)->sole();
        $this->assertSame([(int) $item->store_id, 'pending', 'admin', 'sig-1', 0], [(int) $enrollment->store_id, $enrollment->status, $enrollment->requested_by, $enrollment->combination_signature, (int) $enrollment->checked]);
        $this->assertTrue(now()->equalTo($enrollment->joined_at), 'joined_at is now');
        $this->assertEqualsCanonicalizing(['buy', 'get'], $enrollment->items()->pluck('type')->all());
        $this->assertSame(100.0, (float) $enrollment->bundle_price, 'only the buy line is charged');
    }

    public function test_enroll_store_leaves_nothing_behind_when_the_freeze_fails(): void
    {
        [$offer, $item] = $this->bogoFixture();
        $level = DB::transactionLevel();

        try {
            app(\App\Services\Promotion\BogoOfferAdminService::class)->enrollStore($offer, (int) $item->store_id, 'sig-x', null, null);
            $this->fail('a null selection must fail');
        } catch (\TypeError) {
        }

        $this->assertSame(0, \App\Models\BogoOfferStore::where('bogo_offer_id', $offer->id)->count(), 'the enrolment is rolled back');
        $this->assertSame($level, DB::transactionLevel());
    }

    public function test_rework_moves_a_pending_enrollment_to_approved_and_a_rejected_one_back_out_as_an_admin_request(): void
    {
        [$offer, $item] = $this->bogoFixture();
        $svc = app(\App\Services\Promotion\BogoOfferAdminService::class);
        $make = fn (string $status, string $by) => \App\Models\BogoOfferStore::create([
            'bogo_offer_id' => $offer->id, 'store_id' => $item->store_id, 'status' => $status, 'requested_by' => $by, 'checked' => 1,
            'rejection_reason' => 'no', 'rejected_by' => 'admin',
        ]);

        $pending = $make('pending', 'store');
        $svc->reworkEnrollment($pending, 'sig-a', false, $this->bogoLines($item, 1), $this->bogoLines($item, 1));
        $pending = $pending->fresh();
        $this->assertSame(['approved', 'store', 1, null, null, 'sig-a'], [$pending->status, $pending->requested_by, (int) $pending->checked, $pending->rejection_reason, $pending->rejected_by, $pending->combination_signature]);
        $this->assertSame(2, $pending->items()->count());
        $this->assertSame(100.0, (float) $pending->bundle_price);

        $pending->items()->delete();
        $rejected = \App\Models\BogoOfferStore::whereKey($pending->id)->first();
        $rejected->forceFill(['status' => 'rejected', 'requested_by' => 'store', 'checked' => 1, 'rejection_reason' => 'no', 'rejected_by' => 'admin'])->save();
        $svc->reworkEnrollment($rejected, 'sig-b', true, $this->bogoLines($item, 1), $this->bogoLines($item, 1));
        $rejected = $rejected->fresh();
        $this->assertSame(['pending', 'admin', 0, null, null, 'sig-b'], [$rejected->status, $rejected->requested_by, (int) $rejected->checked, $rejected->rejection_reason, $rejected->rejected_by, $rejected->combination_signature]);
    }

    public function test_rework_rolls_the_items_back_when_the_save_fails(): void
    {
        [$offer, $item] = $this->bogoFixture();
        $enrollment = \App\Models\BogoOfferStore::create(['bogo_offer_id' => $offer->id, 'store_id' => $item->store_id, 'status' => 'pending', 'requested_by' => 'store', 'checked' => 1]);
        app(\App\Services\Promotion\BogoOfferAdminService::class)->reworkEnrollment($enrollment, 'sig-1', false, $this->bogoLines($item), $this->bogoLines($item));
        $enrollment = \App\Models\BogoOfferStore::find($enrollment->id);
        $before = $enrollment->items()->count();
        $level = DB::transactionLevel();
        // A save that fails after the lines were replaced (this server truncates over-long values rather than refusing them).
        $failing = new FailingSaveBogoEnrollment();
        $failing->setRawAttributes($enrollment->getAttributes(), true);
        $failing->exists = true;

        try {
            app(\App\Services\Promotion\BogoOfferAdminService::class)->reworkEnrollment($failing, 'sig-2', false, [], []);
            $this->fail('the failing save must surface');
        } catch (\RuntimeException $e) {
            // PHPUnit's own failure is a RuntimeException too, so the message is what tells them apart.
            $this->assertSame('save failed', $e->getMessage());
        }

        $this->assertSame($before, \App\Models\BogoOfferStore::find($enrollment->id)->items()->count(), 'the old items come back');
        $this->assertSame($level, DB::transactionLevel());
    }

    public function test_remove_enrollment_deletes_the_enrollment_and_its_lines_and_rolls_back_as_one(): void
    {
        [$offer, $item] = $this->bogoFixture();
        $svc = app(\App\Services\Promotion\BogoOfferAdminService::class);
        $enrollment = \App\Models\BogoOfferStore::create(['bogo_offer_id' => $offer->id, 'store_id' => $item->store_id, 'status' => 'pending', 'requested_by' => 'admin', 'checked' => 0]);
        $svc->reworkEnrollment($enrollment, 's', false, $this->bogoLines($item), $this->bogoLines($item));
        $enrollment = \App\Models\BogoOfferStore::find($enrollment->id);
        $this->assertSame(2, $enrollment->items()->count());

        // a delete that fails after the lines went: the lines must come back
        $failing = new FailingDeleteBogoEnrollment();
        $failing->setRawAttributes($enrollment->getAttributes(), true);
        $failing->exists = true;
        $level = DB::transactionLevel();
        try {
            $svc->removeEnrollment($failing);
            $this->fail('the failing delete must surface');
        } catch (\RuntimeException $e) {
            // PHPUnit's own failure is a RuntimeException too, so the message is what tells them apart.
            $this->assertSame('delete failed', $e->getMessage());
        }
        $this->assertSame(2, \App\Models\BogoOfferItem::where('bogo_offer_store_id', $enrollment->id)->count(), 'lines restored');
        $this->assertSame($level, DB::transactionLevel());

        $svc->removeEnrollment($enrollment);
        $this->assertNull(\App\Models\BogoOfferStore::find($enrollment->id));
        $this->assertSame(0, \App\Models\BogoOfferItem::where('bogo_offer_store_id', $enrollment->id)->count());
    }

    /** The three routes still answer what they did, now through the service: invite, rework and remove. */
    public function test_the_bogo_enrollment_routes_still_invite_rework_and_remove(): void
    {
        Event::fake([PromotionInvitationSent::class, \App\Events\Promotion\PromotionStoreRemoved::class]);
        [$offer, $item] = $this->bogoFixture();
        $admin = Admin::where('role_id', 1)->first();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => $offer->module_id]);
        $lines = [['item_id' => $item->id, 'quantity' => 1]];

        $res = $this->postJson("admin/bogo-offer/add-store/{$offer->id}", ['store_id' => $item->store_id, 'buy_items' => $lines, 'get_items' => $lines]);
        if ($res->status() !== 200) {
            $this->markTestSkipped('the dataset item cannot be enrolled here: '.$res->getContent());
        }
        $enrollment = \App\Models\BogoOfferStore::where('bogo_offer_id', $offer->id)->sole();
        $this->assertSame(['pending', 'admin'], [$enrollment->status, $enrollment->requested_by]);
        $this->assertSame(2, $enrollment->items()->count());
        Event::assertDispatched(PromotionInvitationSent::class);

        // an admin request waits on the store: it is not editable here, so nothing is written
        $this->postJson("admin/bogo-offer/enrollment/{$offer->id}/{$enrollment->id}", ['buy_items' => $lines, 'get_items' => $lines])->assertStatus(403)->assertJsonPath('errors.0.code', 'status');

        // the store's own pending request is the one the admin reworks and approves
        $enrollment->forceFill(['requested_by' => 'store'])->save();
        $this->postJson("admin/bogo-offer/enrollment/{$offer->id}/{$enrollment->id}", ['buy_items' => $lines, 'get_items' => $lines])->assertOk();
        $this->assertSame(['approved', 'store'], [$enrollment->fresh()->status, $enrollment->fresh()->requested_by]);

        $enrollment->forceFill(['status' => 'rejected', 'requested_by' => 'store'])->save();
        $this->postJson("admin/bogo-offer/enrollment/{$offer->id}/{$enrollment->id}", ['buy_items' => $lines, 'get_items' => $lines])->assertOk();
        $this->assertSame(['pending', 'admin'], [$enrollment->fresh()->status, $enrollment->fresh()->requested_by]);

        $this->delete("admin/bogo-offer/remove-store/{$offer->id}/{$enrollment->id}")->assertRedirect();
        $this->assertNull(\App\Models\BogoOfferStore::find($enrollment->id));
        $this->assertSame(0, \App\Models\BogoOfferItem::where('bogo_offer_store_id', $enrollment->id)->count());
    }

    // ---- section 143: Admin/AccountTransactionController -> AccountTransactionService --------------------

    private function cashFixture(): array
    {
        $dm = \App\Models\DeliveryMan::whereHas('wallet')->with('wallet')->first();
        $admin = Admin::where('role_id', 1)->first();
        if (! $dm || ! $admin) {
            $this->markTestSkipped('needs a delivery man with a wallet and a master admin');
        }
        $dm->wallet->forceFill(['collected_cash' => 500])->save();
        $adminWallet = \App\Models\AdminWallet::firstOrCreate(['admin_id' => $admin->id]);
        $adminWallet->forceFill(['manual_received' => 10])->save();

        return [$dm->fresh('wallet'), $admin, $adminWallet->fresh()];
    }

    private function collectionEntry(\App\Models\DeliveryMan $dm): \App\Models\AccountTransaction
    {
        $entry = new \App\Models\AccountTransaction();
        $entry->from_type = 'deliveryman';
        $entry->from_id = $dm->id;
        $entry->method = 'cash';
        $entry->ref = 'move-probe-'.uniqid();
        $entry->amount = 120;
        $entry->current_balance = 500;

        return $entry;
    }

    public function test_record_collection_saves_the_entry_and_moves_the_money_in_one_transaction(): void
    {
        [$dm, , $adminWallet] = $this->cashFixture();
        $entry = $this->collectionEntry($dm);

        app(\App\Services\Payment\AccountTransactionService::class)->recordCollection($entry, $dm, ['amount' => 120]);

        $this->assertTrue(\App\Models\AccountTransaction::where('ref', $entry->ref)->exists());
        $this->assertEquals(380, $dm->wallet->fresh()->collected_cash);
        $this->assertEquals(130, $adminWallet->fresh()->manual_received);
    }

    public function test_record_collection_rolls_the_entry_back_when_a_later_step_fails(): void
    {
        [$dm] = $this->cashFixture();
        $entry = $this->collectionEntry($dm);
        $payee = new class($dm) {
            public $wallet;
            public function __construct(public $dm)
            {
                $this->wallet = new class {
                    public function decrement(): void
                    {
                        throw new \RuntimeException('wallet failed');
                    }
                };
            }
        };
        $level = DB::transactionLevel();

        try {
            app(\App\Services\Payment\AccountTransactionService::class)->recordCollection($entry, $payee, ['amount' => 120]);
            $this->fail('the failure must surface');
        } catch (\RuntimeException $e) {
            // PHPUnit's own failure is a RuntimeException too, so the message is what tells them apart.
            $this->assertSame('wallet failed', $e->getMessage());
        }

        $this->assertFalse(\App\Models\AccountTransaction::where('ref', $entry->ref)->exists(), 'the saved entry is rolled back');
        $this->assertSame($level, DB::transactionLevel());
    }

    /** The route collects cash from a delivery man, and a service failure is still answered with the exception itself (pinned, odd). */
    public function test_the_collect_cash_route_collects_and_still_answers_a_failure_with_the_exception(): void
    {
        Event::fake([\App\Events\Account\DeliveryManCashCollected::class]);
        [$dm, $admin, $adminWallet] = $this->cashFixture();
        $this->actingAs($admin, 'admin')->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token, 'current_module' => 4]);
        $payload = ['type' => 'deliveryman', 'method' => 'cash', 'ref' => 'route-probe', 'deliveryman_id' => $dm->id, 'amount' => 120];

        $this->postJson('admin/transactions/account-transaction/store', $payload)->assertOk();
        $this->assertTrue(\App\Models\AccountTransaction::where('ref', 'route-probe')->exists());
        $this->assertEquals(380, $dm->wallet->fresh()->collected_cash);
        $this->assertEquals(130, $adminWallet->fresh()->manual_received);
        Event::assertDispatched(\App\Events\Account\DeliveryManCashCollected::class);

        $this->mock(\App\Services\Payment\AccountTransactionService::class, function ($m) {
            $m->makePartial();
            $m->shouldReceive('recordCollection')->once()->andThrow(new \Exception('boom from the service'));
        });
        $res = $this->postJson('admin/transactions/account-transaction/store', ['ref' => 'route-probe-2'] + $payload);
        $this->assertStringContainsString('boom from the service', $res->getContent());
        $this->assertFalse(\App\Models\AccountTransaction::where('ref', 'route-probe-2')->exists());
    }

    // ---- section 144: model queries out of three controllers --------------------------------------------

    public function test_zone_service_names_the_modules_a_zone_is_short_of(): void
    {
        $zone = \App\Models\Zone::first();
        if (! $zone) {
            $this->markTestSkipped('needs a zone');
        }

        $this->assertSame(
            \App\Models\Zone::missingByModule($zone->connectedModuleIds(), $zone->ruledModuleIds(), $zone->timedModuleIds()),
            app(\App\Services\Zone\ZoneService::class)->missingModulesFor($zone)
        );
        $this->assertSame(['delivery_rule', 'eta'], array_keys(app(\App\Services\Zone\ZoneService::class)->missingModulesFor($zone)));

        // The data zone may have equal rule and ETA sets, which would hide a swapped pair: use ids that differ.
        $fake = Mockery::mock(\App\Models\Zone::class)->makePartial();
        $fake->shouldReceive('connectedModuleIds')->andReturn([1, 2, 3, 4]);
        $fake->shouldReceive('ruledModuleIds')->andReturn([1]);
        $fake->shouldReceive('timedModuleIds')->andReturn([1, 2]);
        $expected = \App\Models\Zone::missingByModule([1, 2, 3, 4], [1], [1, 2]);
        if ($expected === \App\Models\Zone::missingByModule([1, 2, 3, 4], [1, 2], [1])) {
            $this->markTestSkipped('this server has no module that needs both rule and ETA');
        }
        $this->assertSame($expected, app(\App\Services\Zone\ZoneService::class)->missingModulesFor($fake));
    }

    /** Active vendors with an active store and a DEFAULT payout method, id only, with the method loaded. */
    public function test_payable_store_vendors_are_exactly_the_active_vendors_with_a_store_and_a_method(): void
    {
        $oracle = DB::table('vendors')->where('status', 1)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('stores')->whereColumn('stores.vendor_id', 'vendors.id')->where('stores.status', 1))
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('disbursement_withdrawal_methods')->whereColumn('disbursement_withdrawal_methods.vendor_id', 'vendors.id')->where('disbursement_withdrawal_methods.is_default', 1))
            ->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();

        $vendors = app(DisbursementBatchService::class)->payableStoreVendors();

        $this->assertSame($oracle, $vendors->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all());
        foreach ($vendors as $vendor) {
            $this->assertSame(['id'], array_keys($vendor->getAttributes()), 'id only');
            $this->assertTrue($vendor->relationLoaded('disbursement_method'));
        }
        // a vendor whose stores are all switched off is left out even with a default method
        if ($vendors->isNotEmpty()) {
            DB::table('stores')->where('vendor_id', $vendors->first()->id)->update(['status' => 0]);
            $this->assertNotContains($vendors->first()->id, app(DisbursementBatchService::class)->payableStoreVendors()->pluck('id')->all(), 'no active store');
        }
        $vendors = app(DisbursementBatchService::class)->payableStoreVendors();
        // a vendor that is switched off is left out even with a store and a method
        if ($vendors->isNotEmpty()) {
            DB::table('vendors')->where('id', $vendors->first()->id)->update(['status' => 0]);
            $this->assertNotContains($vendors->first()->id, app(DisbursementBatchService::class)->payableStoreVendors()->pluck('id')->all());
        }
    }

    public function test_the_store_batch_is_generated_for_the_vendors_the_service_names(): void
    {
        $sentinel = collect(['vendors-from-the-service']);
        $this->mock(DisbursementBatchService::class, function ($m) use ($sentinel) {
            $m->shouldReceive('payableStoreVendors')->once()->andReturn($sentinel);
            $m->shouldReceive('generateStoreBatch')->once()->with($sentinel, Mockery::any())->andReturn('batch-done');
        });

        $this->assertSame('batch-done', app(\App\Http\Controllers\Admin\StoreDisbursementController::class)->generate_disbursement());
    }

    public function test_common_condition_service_finds_a_condition_and_lists_only_its_items(): void
    {
        $item = DB::table('items')->first();
        $conditions = DB::table('common_conditions')->limit(2)->get();
        if (! $item || $conditions->count() < 2) {
            $this->markTestSkipped('needs an item and two conditions');
        }
        $other = DB::table('items')->where('id', '!=', $item->id)->first();
        DB::table('pharmacy_item_details')->where('item_id', $item->id)->delete();
        DB::table('pharmacy_item_details')->insert(['item_id' => $item->id, 'common_condition_id' => $conditions[0]->id]);
        if ($other) {
            DB::table('pharmacy_item_details')->where('item_id', $other->id)->delete();
            DB::table('pharmacy_item_details')->insert(['item_id' => $other->id, 'common_condition_id' => $conditions[1]->id]);
        }
        $svc = app(\App\Services\Item\CommonConditionService::class);

        $this->assertSame((int) $conditions[0]->id, (int) $svc->findById($conditions[0]->id)->id);
        $this->assertNull($svc->findById(999999999));

        $items = $svc->itemsOf($svc->findById($conditions[0]->id));
        $this->assertContains((int) $item->id, $items->pluck('id')->map(fn ($v) => (int) $v)->all());
        if ($other) {
            $this->assertNotContains((int) $other->id, $items->pluck('id')->map(fn ($v) => (int) $v)->all(), 'only this condition');
        }
        $this->assertSame(['id', 'name', 'price', 'image'], array_slice(array_keys($items->first()->getAttributes()), 0, 4));
    }

    public function test_the_common_condition_details_route_still_renders_the_condition_and_its_items(): void
    {
        $item = DB::table('items')->whereNotNull('name')->first();
        $condition = DB::table('common_conditions')->orderByDesc('id')->first();
        if (! $item || ! $condition || (int) $condition->id === 1) {
            $this->markTestSkipped('needs an item and a condition that is not id 1');
        }
        DB::table('pharmacy_item_details')->where('item_id', $item->id)->delete();
        DB::table('pharmacy_item_details')->insert(['item_id' => $item->id, 'common_condition_id' => $condition->id]);
        $this->posAdmin();

        $view = html_entity_decode($this->getJson("admin/common-condition/view/{$condition->id}")->assertOk()->json('view'));

        $this->assertStringContainsString($condition->name, $view, 'the condition asked for');
        $this->assertStringContainsString($item->name, $view, 'and its item');
    }
}

/** An enrolment whose save fails, for proving a service rolls its earlier writes back. Named, so its foreign key is the real one. */
class FailingSaveBogoEnrollment extends \App\Models\BogoOfferStore
{
    protected $table = 'bogo_offer_store';

    public function getForeignKey()
    {
        return 'bogo_offer_store_id';
    }

    public function save(array $options = [])
    {
        throw new \RuntimeException('save failed');
    }
}

/** The same, failing at delete. */
class FailingDeleteBogoEnrollment extends \App\Models\BogoOfferStore
{
    protected $table = 'bogo_offer_store';

    public function getForeignKey()
    {
        return 'bogo_offer_store_id';
    }

    public function delete()
    {
        throw new \RuntimeException('delete failed');
    }
}
