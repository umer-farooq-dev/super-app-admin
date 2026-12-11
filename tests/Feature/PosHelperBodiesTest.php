<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Services\Item\VariationService;
use App\Services\Order\OrderFinalTaxService;
use ErrorException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use TypeError;

/**
 * The three bodies lifted out of `Helpers` for `Admin/POSController` (doc section 124):
 *
 *  - `VariationService::selectedVariations()`  (was `Helpers::get_varient`)
 *  - `VariationService::foodVariationPrice()`  (was `Helpers::food_variation_price`)
 *  - `OrderFinalTaxService::calculate()`       (was `Helpers::getFinalCalculatedTax`)
 *
 * Each `Helpers::` function is a one-line delegate now and still has callers elsewhere (the order traits,
 * `OrderService`, `BogoCartService`, `Admin/ItemController`), so the delegate is tested too: it must answer
 * exactly what the service answers.
 *
 * SEVERAL TESTS PIN ODD BEHAVIOUR, NOT DESIRED BEHAVIOUR. They say so. Nothing about the lift changed any of it;
 * it was measured identical before and after (234-line route and direct-call probe).
 */
class PosHelperBodiesTest extends TestCase
{
    use DatabaseTransactions;

    private function product(): array
    {
        return [
            ['name' => 'Size', 'values' => [['label' => 'Half', 'optionPrice' => 40], ['label' => 'Full', 'optionPrice' => 70]]],
            ['name' => 'Extra', 'values' => [['label' => 'Cheese', 'optionPrice' => 15], ['label' => 'Plain']]],
        ];
    }

    private function selection(array $size = ['Full'], array $extra = ['Cheese', 'Plain']): array
    {
        return [
            ['name' => 'Size', 'values' => ['label' => $size]],
            ['name' => 'Extra', 'values' => ['label' => $extra]],
        ];
    }

    private function svc(): VariationService
    {
        return app(VariationService::class);
    }

    // ---- selectedVariations / get_varient

    public function test_it_sums_the_selected_options_and_returns_only_those_options(): void
    {
        $r = $this->svc()->selectedVariations($this->product(), $this->selection());

        $this->assertEquals(85, $r['price']);   // 70 + 15 + (Plain has no price: 0)
        $this->assertSame(['Full'], array_column($r['variations'][0]['values'], 'label'));
        $this->assertSame(['Cheese', 'Plain'], array_column($r['variations'][1]['values'], 'label'));
        $this->assertSame('Size', $r['variations'][0]['name']);
    }

    public function test_the_result_is_keyed_by_the_selection_and_drops_what_was_not_selected(): void
    {
        $r = $this->svc()->selectedVariations($this->product(), [1 => ['name' => 'Extra', 'values' => ['label' => ['Plain']]]]);

        $this->assertSame([1], array_keys($r['variations']));
        $this->assertEquals(0, $r['price']);
    }

    public function test_a_selection_for_a_variation_the_product_does_not_have_adds_nothing(): void
    {
        $r = $this->svc()->selectedVariations($this->product(), [['name' => 'Nope', 'values' => ['label' => ['Full']]]]);

        $this->assertSame(['price' => 0, 'variations' => []], $r);
    }

    public function test_a_selection_without_values_is_skipped(): void
    {
        $r = $this->svc()->selectedVariations($this->product(), [['name' => 'Size']]);

        $this->assertSame(['price' => 0, 'variations' => []], $r);
    }

    /** KNOWN ODDITY: a selected `label` that is a string, not a list, throws (`in_array` on a string). Pinned. */
    public function test_ODDITY_a_label_that_is_not_a_list_throws_a_type_error(): void
    {
        $this->expectException(TypeError::class);

        $this->svc()->selectedVariations($this->product(), [['name' => 'Size', 'values' => ['label' => 'Full']]]);
    }

    // ---- foodVariationPrice / food_variation_price

    public function test_it_sums_what_the_selected_options_add(): void
    {
        $this->assertEquals(85, $this->svc()->foodVariationPrice($this->product(), $this->selection()));
        $this->assertEquals(40, $this->svc()->foodVariationPrice($this->product(), $this->selection(['Half'], [])));
        $this->assertEquals(0, $this->svc()->foodVariationPrice($this->product(), []));
    }

    public function test_it_agrees_with_the_price_half_of_selectedVariations_for_ordinary_input(): void
    {
        foreach ([$this->selection(), $this->selection(['Half'], ['Plain']), $this->selection([], ['Cheese'])] as $sel) {
            $this->assertEquals(
                $this->svc()->selectedVariations($this->product(), $sel)['price'],
                $this->svc()->foodVariationPrice($this->product(), $sel),
            );
        }
    }

    /** The same label under two variations is told apart by the variation's NAME, not by the label alone. */
    public function test_a_label_shared_by_two_variations_counts_only_under_the_selected_one(): void
    {
        $product = [
            ['name' => 'Size', 'values' => [['label' => 'Half', 'optionPrice' => 40]]],
            ['name' => 'Extra', 'values' => [['label' => 'Half', 'optionPrice' => 5]]],
        ];
        $sel = [['name' => 'Size', 'values' => ['label' => ['Half']]]];

        $this->assertEquals(40, $this->svc()->foodVariationPrice($product, $sel));
        $this->assertEquals(40, $this->svc()->selectedVariations($product, $sel)['price']);
    }

    /**
     * KNOWN ODDITY: unlike `selectedVariations()`, this one throws when a PRODUCT variation has no `values`
     * (`$product_variation['values']` is read without a guard), so the POS price preview 500s for such an item
     * while adding it to the cart works. Pinned as it is.
     */
    public function test_ODDITY_a_product_variation_without_values_throws_here_but_not_in_selectedVariations(): void
    {
        $product = [['name' => 'A']];
        $sel = [['name' => 'A', 'values' => ['label' => ['x']]]];

        $this->assertSame(['price' => 0, 'variations' => []], $this->svc()->selectedVariations($product, $sel));

        $this->expectException(ErrorException::class);
        $this->svc()->foodVariationPrice($product, $sel);
    }

    // ---- the Helpers delegates answer exactly what the services answer

    public function test_the_helper_delegates_return_what_the_services_return(): void
    {
        foreach ([$this->selection(), $this->selection(['Half'], []), []] as $sel) {
            $this->assertSame($this->svc()->selectedVariations($this->product(), $sel), Helpers::get_varient($this->product(), $sel));
            $this->assertSame($this->svc()->foodVariationPrice($this->product(), $sel), Helpers::food_variation_price($this->product(), $sel));
        }
    }

    // ---- OrderFinalTaxService / getFinalCalculatedTax

    private function taxFixture(): array
    {
        $item = DB::table('items')->where('status', 1)->first();
        if (! $item) {
            $this->markTestSkipped('no active item');
        }
        if (! addon_published_status('TaxModule')) {
            $this->markTestSkipped('TaxModule is not published here');
        }
        $line = fn (array $o = []) => $o + ['item_id' => $item->id, 'item_campaign_id' => null, 'price' => 100, 'quantity' => 2, 'category_id' => $item->category_id,
            'discount_on_item' => 10, 'discount_type' => 'discount_on_product', 'add_ons' => '[]', 'addon_discount' => 0, 'total_add_on_price' => 0];

        return [$item, $line];
    }

    private function maskIds(array $r): string
    {
        return preg_replace('/"orderTaxIds":\[[0-9,]+\]/', '"orderTaxIds":[ids]', json_encode($r));
    }

    public function test_the_tax_answer_has_the_documented_shape_and_is_consistent_with_itself(): void
    {
        [$item, $line] = $this->taxFixture();

        $r = app(OrderFinalTaxService::class)->calculate([$line(), $line(['quantity' => 1])], [], 20, 180, $item->store_id);

        $this->assertSame(['tax_amount', 'tax_included', 'tax_status', 'taxMap', 'taxType', 'taxData'], array_keys($r));
        $this->assertSame($r['tax_included'] ? 'included' : 'excluded', $r['tax_status']);
        $this->assertEquals($r['taxData']['totalTaxamount'], $r['tax_amount']);
        $this->assertCount(2, $r['taxMap'], 'one entry per product line');
    }

    public function test_with_no_lines_there_is_no_tax_and_no_map(): void
    {
        [$item] = $this->taxFixture();

        $r = app(OrderFinalTaxService::class)->calculate([], [], 0, 0, $item->store_id);

        $this->assertEquals(0, $r['tax_amount']);
        $this->assertSame([], $r['taxMap']);
        $this->assertSame('excluded', $r['tax_status']);
    }

    /** A line without the `item_campaign_id` key throws. Pinned: callers always send the key (null for a plain item). */
    public function test_ODDITY_a_line_without_item_campaign_id_throws(): void
    {
        [$item] = $this->taxFixture();

        $this->expectException(ErrorException::class);
        app(OrderFinalTaxService::class)->calculate([['price' => 1]], [], 0, 1, $item->store_id);
    }

    /**
     * Discounts that are not a line's own are shared out over the lines pro rata, so a bigger order-level
     * discount must not RAISE the tax. Only checkable when the dev data taxes these lines at all.
     */
    public function test_a_bigger_order_level_discount_does_not_raise_the_tax(): void
    {
        [$item, $line] = $this->taxFixture();
        $addons = json_encode([['id' => 1, 'price' => 5, 'quantity' => 2, 'category_id' => null], ['id' => 2, 'price' => 20, 'quantity' => 1]]);
        $lines = [$line(), $line(['price' => 50, 'quantity' => 1, 'add_ons' => $addons, 'addon_discount' => 3, 'total_add_on_price' => 30])];
        $svc = app(OrderFinalTaxService::class);

        $small = $svc->calculate($lines, [], 60, 300, $item->store_id)['tax_amount'];
        $big = $svc->calculate($lines, [], 150, 300, $item->store_id)['tax_amount'];

        if ($small <= 0) {
            $this->markTestSkipped('these dev lines carry no tax');
        }
        $this->assertLessThan($small, $big, 'a bigger shared discount must lower the taxable base');
    }

    public function test_the_helper_delegate_returns_what_the_service_returns(): void
    {
        [$item, $line] = $this->taxFixture();
        // add-ons and an order-level discount, so the tax is not zero and every argument matters
        $addons = json_encode([['id' => 1, 'price' => 5, 'quantity' => 2, 'category_id' => null], ['id' => 2, 'price' => 20, 'quantity' => 1]]);
        $lines = [$line(), $line(['price' => 50, 'quantity' => 1, 'add_ons' => $addons, 'addon_discount' => 3, 'total_add_on_price' => 30])];

        foreach ([true, false] as $storeData) {
            $this->assertSame(
                $this->maskIds(app(OrderFinalTaxService::class)->calculate($lines, ['x' => 1], 90, 250, $item->store_id, $storeData)),
                $this->maskIds(Helpers::getFinalCalculatedTax($lines, ['x' => 1], 90, 250, $item->store_id, $storeData)),
            );
        }
    }
}
