<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Services\Marketing\FlashSaleItemService;
use App\Services\Promotion\ItemDiscountService;
use App\Services\Promotion\StoreDiscountResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `product_discount_calculate()` and `service_discount_calculate()` moved out of CentralLogics into
 * `ItemDiscountService` (doc section 122), and the helpers became one-line delegates.
 *
 * A probe over the vendor order screens could see the discounted *price* move, but not the flash-sale
 * `admin_discount_amount` / `vendor_discount_amount` split: those never reach that route's output, and
 * accounting reads them from the other sixteen callers. So the split is asserted here, with the
 * expected numbers computed independently from the flash-sale rows rather than from the code under
 * test.
 *
 * The flash-sale cases use whatever sale is running in the dataset and skip if none is, because the
 * service memoises the running set in a function-level `static` for the whole process: a sale built
 * inside a test would be invisible to it whenever any earlier test had already filled the memo.
 */
class ItemDiscountServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function service(): ItemDiscountService
    {
        return app(ItemDiscountService::class);
    }

    /** @return array{item: Item, row: object, sale: object}|null */
    private function runningFlashItem(): ?array
    {
        $running = app(FlashSaleItemService::class)->runningQuery()->get()->first();
        if (! $running) {
            return null;
        }
        $item = Item::withoutGlobalScopes()->with('store')->find($running->item_id);

        return $item ? ['item' => $item, 'row' => $running, 'sale' => $running->flashSale] : null;
    }

    private function fakeStoreDiscount(?array $answer): void
    {
        $this->app->instance(StoreDiscountResolver::class, new class($answer) extends StoreDiscountResolver
        {
            public function __construct(private ?array $answer)
            {
            }

            public function resolve(?\App\Models\Store $store): ?array
            {
                return $this->answer;
            }
        });
    }

    public function test_a_running_flash_sale_replaces_the_item_discount_and_splits_between_admin_and_vendor(): void
    {
        $fixture = $this->runningFlashItem();
        if (! $fixture) {
            $this->markTestSkipped('no flash sale is running in this dataset');
        }
        ['item' => $item, 'row' => $row, 'sale' => $sale] = $fixture;

        $price = 200.0;
        $result = $this->service()->productDiscount($item, $price, $item->store);

        // expected values come from the rows, not from the service
        $expectedDiscount = $row->discount_type === 'percent' ? ($price / 100) * $row->discount : (float) $row->discount;

        $this->assertSame('flash_sale', $result['discount_type']);
        $this->assertEqualsWithDelta($expectedDiscount, $result['discount_amount'], 0.0001);
        $this->assertEqualsWithDelta($expectedDiscount * $sale->admin_discount_percentage / 100, $result['admin_discount_amount'], 0.0001,
            'accounting reads this; no screen shows it');
        $this->assertEqualsWithDelta($expectedDiscount * $sale->vendor_discount_percentage / 100, $result['vendor_discount_amount'], 0.0001);
        $this->assertEquals($row->discount, $result['discount_percentage']);
        $this->assertSame($row->discount_type, $result['original_discount_type']);
    }

    /**
     * The admin and vendor shares of a flash sale, with shares that differ.
     *
     * Every sale in the dataset is split 50/50, so swapping the two shares changes nothing the first
     * test can see (found by mutation: both swaps survived it). This one rewrites the running sale's
     * split to 30/70 inside the test transaction.
     *
     * It runs in a **separate process** for a reason that is the whole story of this class: the
     * running set is memoised in a function-level `static`, so a sale edited after any earlier test has
     * touched the service would never be seen. A fresh process guarantees the memo is first filled
     * after the edit.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_an_uneven_flash_sale_split_gives_each_side_its_own_share(): void
    {
        $fixture = $this->runningFlashItem();
        if (! $fixture) {
            $this->markTestSkipped('no flash sale is running in this dataset');
        }
        ['item' => $item, 'row' => $row, 'sale' => $sale] = $fixture;

        DB::table('flash_sales')->where('id', $sale->id)->update([
            'admin_discount_percentage' => 30,
            'vendor_discount_percentage' => 70,
        ]);

        $price = 200.0;
        $result = $this->service()->productDiscount($item, $price, $item->store);
        $total = $row->discount_type === 'percent' ? ($price / 100) * $row->discount : (float) $row->discount;

        $this->assertEqualsWithDelta($total * 0.30, $result['admin_discount_amount'], 0.0001, 'admin carries 30%');
        $this->assertEqualsWithDelta($total * 0.70, $result['vendor_discount_amount'], 0.0001, 'vendor carries 70%');
        $this->assertNotEquals($result['admin_discount_amount'], $result['vendor_discount_amount']);
    }

    public function test_the_flash_sale_branch_is_taken_before_any_store_discount_is_consulted(): void
    {
        $fixture = $this->runningFlashItem();
        if (! $fixture) {
            $this->markTestSkipped('no flash sale is running in this dataset');
        }

        // a store discount that would beat the flash sale if it were looked at
        $this->fakeStoreDiscount(['discount' => 99, 'source' => 'store_discount']);

        $result = $this->service()->productDiscount($fixture['item'], 200.0, $fixture['item']->store);

        $this->assertSame('flash_sale', $result['discount_type'],
            'a running flash sale returns early; the store-wide rate must not override it');
    }

    /** The larger of the item's own discount and the store-wide rate wins, and the label says which. */
    public function test_the_store_rate_wins_only_when_it_is_larger(): void
    {
        $item = new Item(['discount' => 10, 'discount_type' => 'percent']);
        $item->id = 987654321;   // not in any flash sale

        $this->fakeStoreDiscount(['discount' => 25, 'source' => 'store_discount']);
        $store = $this->service()->productDiscount($item, 100, null);
        $this->assertSame('store_discount', $store['discount_type']);
        $this->assertEqualsWithDelta(25.0, $store['discount_amount'], 0.0001);
        $this->assertEquals(25, $store['discount_percentage']);
        $this->assertSame('percent', $store['original_discount_type'], 'a store rate is always a percent');

        $this->fakeStoreDiscount(['discount' => 5, 'source' => 'store_discount']);
        $own = $this->service()->productDiscount($item, 100, null);
        $this->assertSame('product_discount', $own['discount_type']);
        $this->assertEqualsWithDelta(10.0, $own['discount_amount'], 0.0001);
        $this->assertEquals(10, $own['discount_percentage']);
    }

    /**
     * When the store rate wins over an *amount* item discount, the reported type is the store's
     * `percent`, not the item's `amount`. The first version of the test above used a percent item, so
     * the two were indistinguishable and the label could be wrong without failing it (found by mutation).
     */
    public function test_a_store_rate_beating_an_amount_discount_reports_percent(): void
    {
        $item = new Item(['discount' => 3, 'discount_type' => 'amount']);
        $item->id = 987654321;

        $this->fakeStoreDiscount(['discount' => 25, 'source' => 'store_discount']);
        $result = $this->service()->productDiscount($item, 100, null);

        $this->assertSame('store_discount', $result['discount_type']);
        $this->assertEqualsWithDelta(25.0, $result['discount_amount'], 0.0001);
        $this->assertSame('percent', $result['original_discount_type'],
            'a store rate is always a percent, whatever type the item\'s own discount had');
    }

    public function test_a_service_uses_the_same_fold_with_its_own_label(): void
    {
        $service = new Item(['discount' => 10, 'discount_type' => 'percent']);

        $this->fakeStoreDiscount(['discount' => 5, 'source' => 'store_discount']);
        $this->assertSame('service_discount', $this->service()->serviceDiscount($service, 100, null)['discount_type'],
            'the label is the only thing that differs from the product path');

        $this->fakeStoreDiscount(['discount' => 40, 'source' => 'store_discount']);
        $this->assertSame('store_discount', $this->service()->serviceDiscount($service, 100, null)['discount_type']);
    }

    public function test_an_item_discount_can_be_a_fixed_amount_not_only_a_percent(): void
    {
        $item = new Item(['discount' => 7, 'discount_type' => 'amount']);
        $item->id = 987654321;

        $this->fakeStoreDiscount(null);
        $result = $this->service()->productDiscount($item, 100, null);

        $this->assertEqualsWithDelta(7.0, $result['discount_amount'], 0.0001, 'an amount is subtracted as is, not scaled by price');
        $this->assertSame('amount', $result['original_discount_type']);
    }

    /** `$check_store_discount = false` is how callers ask for the item's own discount alone. */
    public function test_the_store_rate_is_ignored_when_the_caller_opts_out(): void
    {
        $item = new Item(['discount' => 10, 'discount_type' => 'percent']);
        $item->id = 987654321;

        $this->fakeStoreDiscount(['discount' => 90, 'source' => 'store_discount']);
        $result = $this->service()->productDiscount($item, 100, null, false);

        $this->assertSame('product_discount', $result['discount_type']);
        $this->assertEqualsWithDelta(10.0, $result['discount_amount'], 0.0001);
    }

    public function test_the_helpers_remain_pure_delegates(): void
    {
        $this->fakeStoreDiscount(['discount' => 15, 'source' => 'store_discount']);
        $item = new Item(['discount' => 10, 'discount_type' => 'percent']);
        $item->id = 987654321;

        $this->assertSame($this->service()->productDiscount($item, 120, null),
            Helpers::product_discount_calculate($item, 120, null));
        $this->assertSame($this->service()->serviceDiscount($item, 120, null),
            Helpers::service_discount_calculate($item, 120, null));

        $fixture = $this->runningFlashItem();
        if ($fixture) {
            $this->assertSame($this->service()->productDiscount($fixture['item'], 80, $fixture['item']->store),
                Helpers::product_discount_calculate($fixture['item'], 80, $fixture['item']->store));
        }
    }

    /**
     * Why the memo exists: called per item on a listing, an unmemoised lookup is one query per row.
     *
     * Asserted as "at most one flash-sale query for many calls" rather than "exactly one", because the
     * memo is process-wide and an earlier test may already have filled it.
     */
    public function test_many_calls_cost_at_most_one_flash_sale_query_and_the_helper_shares_the_memo(): void
    {
        $item = new Item(['discount' => 10, 'discount_type' => 'percent']);
        $item->id = 987654321;
        $this->fakeStoreDiscount(null);

        DB::enableQueryLog();
        DB::flushQueryLog();
        for ($i = 0; $i < 5; $i++) {
            $this->service()->productDiscount($item, 100, null);
        }
        // the same memo through the helper's delegate: a second copy would run its own query
        Helpers::product_discount_calculate($item, 100, null);
        $flashQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'flash_sale'))->count();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(1, $flashQueries,
            'six calls through two entry points must share one memoised lookup');
    }

    /**
     * The `get_store_id` trap at the controller call sites.
     *
     * Every `get_store_id()` in `Vendor\OrderController` has always run `get_store_data()` and with
     * it the subscription-package copy. The mechanical swap for a one-line helper is
     * `StoreContext::id()`, which returns the same number and silently skips the copy -- and no
     * behavioural test can see it, because the vendor nav copies the relation on every request
     * anyway. `PanelStoreServiceTest` catches the bypass inside the service; this catches it here.
     *
     * A source test, with a source test's weakness: it breaks if the code moves. Section 119 hit
     * exactly that with `BundleOrderTest`. It is narrow on purpose (one file, one string), and the
     * alternative was nothing at all.
     */
    public function test_the_vendor_order_controller_reaches_the_store_through_the_side_effecting_path(): void
    {
        $source = file_get_contents(base_path('app/Http/Controllers/Vendor/OrderController.php'));

        $this->assertStringNotContainsString('StoreContext::id()', $source,
            'use PanelStoreService::storeId(): StoreContext::id() skips the subscription-package copy');
        $this->assertStringContainsString('PanelStoreService::class)->storeId()', $source);
    }
}
