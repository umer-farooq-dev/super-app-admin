<?php

namespace App\Services\Item;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\ItemCampaign;
use App\Services\Marketing\ItemCampaignService;

/**
 * Turning the product form's variation widgets into the structures the item columns hold.
 *
 * Three different shapes come out of that form and all three used to be built inline in the
 * 2,374-line Vendor/ItemController: the food-module `food_variations` list, the generic
 * `choice_options` + `variations` pair, and the price/stock grid the form previews. They are pure
 * transformations of submitted fields, which is why they live together here rather than in
 * ItemService -- that one is 3,233 lines across 14 consumers and owns items, not form shapes.
 *
 * The validation *rules* are here; building the panel's legacy `{errors:[{code,message}]}` envelope
 * stays in the controller, which is the surface that speaks that dialect (D2).
 */
class VariationService
{
    /**
     * Every combination of the submitted choice options, with the price and stock typed against
     * each.
     *
     * The cartesian product is {@see combinations()}, which is the same loop this method used to
     * inline -- a fourth copy of it.
     *
     * @return array{combinations: array, rows: array}
     */
    public function combinationGrid(array $input): array
    {
        $options = [];

        foreach ($input['choice_no'] ?? [] as $no) {
            // '' here, not '|' as in choiceVariations() -- this grid is built from the raw field
            // values and the generator from the pipe-joined ones. Preserved as found.
            $options[] = explode(',', implode('', (array) ($input['choice_options_'.$no] ?? [])));
        }

        $combinations = $this->combinations($options);
        $rows = [];

        foreach ($combinations as $combination) {
            $key = $this->combinationKey($combination);

            $rows[] = [
                'name' => $key,
                'price' => $input['price_'.$key] ?? ($input['price'] ?? null),
                'stock' => $input['stock_'.$key] ?? 1,
            ];
        }

        return ['combinations' => $combinations, 'rows' => $rows];
    }

    /**
     * The food module's variation list.
     *
     * @return array{variations: array, error: string|null}
     */
    public function foodVariations(array $options): array
    {
        $variations = [];

        foreach (array_values($options) as $option) {
            if (($option['min'] ?? 0) > 0 && ($option['min'] ?? 0) > ($option['max'] ?? 0)) {
                return ['variations' => [], 'error' => translate('messages.Minimum value can not be greater then maximum value')];
            }

            if (! isset($option['values'])) {
                return ['variations' => [], 'error' => translate('messages.Please add options for').$option['name']];
            }

            if (($option['max'] ?? 0) > count($option['values'])) {
                return ['variations' => [], 'error' => translate('messages.Please add more options or change the max value for').$option['name']];
            }

            $values = [];

            foreach (array_values($option['values']) as $value) {
                $row = [];

                if (isset($value['label'])) {
                    $row['label'] = $value['label'];
                }

                $row['optionPrice'] = $value['optionPrice'];
                $values[] = $row;
            }

            $variations[] = [
                'name' => $option['name'],
                'type' => $option['type'],
                'min' => $option['min'] ?? 0,
                'max' => $option['max'] ?? 0,
                'required' => $option['required'] ?? 'off',
                'values' => $values,
            ];
        }

        return ['variations' => $variations, 'error' => null];
    }

    /**
     * The generic modules' `choice_options` and the priced `variations` that go with them.
     *
     * @return array{choice_options: array, variations: array, error: string|null}
     */
    public function choiceVariations(array $input): array
    {
        $choiceOptions = [];
        $options = [];

        foreach ($input['choice_no'] ?? [] as $key => $no) {
            $values = (array) ($input['choice_options_'.$no] ?? []);

            if (($values[0] ?? null) === null) {
                return ['choice_options' => [], 'variations' => [], 'error' => translate('messages.Attribute choice option value can not be null')];
            }

            $choiceOptions[] = [
                'name' => 'choice_'.$no,
                'title' => $input['choice'][$key] ?? null,
                'options' => explode(',', implode('|', preg_replace('/\s+/', ' ', $values))),
            ];

            $options[] = explode(',', implode('|', $values));
        }

        $combinations = $this->combinations($options);
        $variations = [];

        if (count($combinations[0]) > 0) {
            foreach ($combinations as $combination) {
                $key = $this->combinationKey($combination);
                $field = str_replace('.', '_', $key);

                $variations[] = [
                    'type' => $key,
                    'price' => abs($input['price_'.$field] ?? 0),
                    'stock' => abs($input['stock_'.$field] ?? 0),
                ];
            }
        }

        return ['choice_options' => $choiceOptions, 'variations' => $variations, 'error' => null];
    }

    /** The item or campaign a variant price is being asked about. */
    public function findPriceable(?string $itemType, mixed $id): Item|ItemCampaign|null
    {
        return $itemType === 'item'
            ? app(ItemService::class)->findAnyStore($id)
            : app(ItemCampaignService::class)->find($id);
    }

    /**
     * What one configured variant costs, discount applied, add-ons and quantity included.
     *
     * Food modules price through `food_variations`; everything else matches the submitted choices
     * against the `variations` column by its dash-joined key.
     */
    public function priceFor(Item|ItemCampaign $product, array $input): float
    {
        $addOnPrice = $this->addOnPrice($input);
        $isFood = isset($product->module_id) && $product->module->module_type === 'food' && $product->food_variations;

        $price = $isFood
            ? $this->foodPrice($product, $input)
            : $this->choicePrice($product, $input);

        return ($price * ($input['quantity'] ?? 0)) + $addOnPrice;
    }

    /**
     * What the selected food variations add to the base price.
     *
     * A thin reading of {@see selectedVariations()}, which answers `['price' => ..., 'variations' => ...]`;
     * the POS cart only ever wants the price half. It is here so the panel controller does not have
     * to import CentralLogics for one value -- the same reason formattedPriceFor() is here.
     */
    public function selectedFoodVariationPrice(array $productVariations, mixed $variations): float
    {
        return (float) $this->selectedVariations($productVariations, $variations)['price'];
    }

    /**
     * The same price, formatted for display.
     *
     * The POS counter prints the answer straight into the DOM, so the currency formatting has to
     * happen before the value leaves the service -- the panel controller does not resolve it.
     */
    public function formattedPriceFor(Item|ItemCampaign $product, array $input): string
    {
        return Helpers::format_currency($this->priceFor($product, $input));
    }

    private function foodPrice(Item|ItemCampaign $product, array $input): float
    {
        $productVariations = json_decode($product->food_variations, true);

        if (($input['variations'] ?? null) && $productVariations && count($productVariations)) {
            $price = $product->price + $this->foodVariationPrice($productVariations, $input['variations']);

            return $price - Helpers::product_discount_calculate($product, $price, $product->store)['discount_amount'];
        }

        return $product->price - Helpers::product_discount_calculate($product, $product->price, $product->store)['discount_amount'];
    }

    private function choicePrice(Item|ItemCampaign $product, array $input): float
    {
        $key = '';

        foreach (json_decode($product->choice_options) ?? [] as $choice) {
            $part = str_replace(' ', '', $input[$choice->name] ?? '');
            $key = $key !== '' ? $key.'-'.$part : $part;
        }

        if ($key === '') {
            return $product->price - Helpers::product_discount_calculate($product, $product->price, $product->store)['discount_amount'];
        }

        $price = 0;

        foreach (json_decode($product->variations) ?? [] as $variation) {
            if ($variation->type === $key) {
                $price = $variation->price - Helpers::product_discount_calculate($product, $variation->price, $product->store)['discount_amount'];
            }
        }

        return $price;
    }

    private function addOnPrice(array $input): float
    {
        $total = 0;

        foreach ($input['addon_id'] ?? [] as $id) {
            $total += ($input['addon-price'.$id] ?? 0) * ($input['addon-quantity'.$id] ?? 0);
        }

        return $total;
    }

    /** `red-xl`, the key the price and stock fields are suffixed with. */
    private function combinationKey(array $combination): string
    {
        $key = '';

        foreach ($combination as $index => $value) {
            $part = str_replace(' ', '', $value);
            $key = $index > 0 ? $key.'-'.$part : $part;
        }

        return $key;
    }

    /**
     * Every combination of the given option lists, one value from each, keyed by the list's position.
     *
     * Moved here verbatim from `Helpers::combinations()` (doc section 125), which now delegates to it.
     * 5 calls in 3 other files (`PharmacyItemRequest`, `ItemService`, `ItemCampaignService`) still go through the helper.
     * An empty input answers `[[]]`: one empty combination, which callers test with `count($c[0]) > 0`.
     */
    public function combinations($arrays)
    {
        $result = [[]];
        foreach ($arrays as $property => $property_values) {
            $tmp = [];
            foreach ($result as $result_item) {
                foreach ($property_values as $property_value) {
                    $tmp[] = array_merge($result_item, [$property => $property_value]);
                }
            }
            $result = $tmp;
        }

        return $result;
    }

    /**
     * The options of each product variation that a cart line selected, with what they add to the price.
     *
     * Moved here verbatim from `Helpers::get_varient()` (doc section 124), which now delegates to it.
     * Answers `['price' => , 'variations' => ]`. A selected variation is matched to the product's by `name`, an
     * option by `label`; a variation with no `values` on either side is skipped, and an option without an
     * `optionPrice` adds 0. Four calls in three files still go through the helper (`PlaceNewOrderTrait` twice,
     * `OrderFromCartTrait`, `BogoCartService`).
     */
    public function selectedVariations(array $product_variations, $variations)
    {
        $result = [];
        $variation_price = 0;

        foreach ($variations as $k => $variation) {
            foreach ($product_variations as $product_variation) {
                if (isset($variation['values']) && isset($product_variation['values']) && $product_variation['name'] == $variation['name']) {
                    $result[$k] = $product_variation;
                    $result[$k]['values'] = [];
                    $selected_labels = data_get($variation, 'values.label', []);
                    foreach ($product_variation['values'] as $key => $option) {
                        $label = data_get($option, 'label');
                        if ($label !== null && in_array($label, $selected_labels)) {
                            $result[$k]['values'][] = $option;
                            $variation_price += data_get($option, 'optionPrice', 0);
                        }
                    }
                }
            }
        }

        $result = array_values(array_filter($result, fn ($group) => ! empty($group['values'])));

        return ['price' => $variation_price, 'variations' => $result];
    }

    /**
     * What the selected options of a food item's variations add to its price. Same matching as
     * {@see selectedVariations()} (name, then label), but it only sums.
     *
     * Moved here verbatim from `Helpers::food_variation_price()` (doc section 124), which now delegates to it.
     * Two calls still go through the helper (`Admin/ItemController`, `HandlesFrozenLines`).
     */
    public function foodVariationPrice($product, $variations)
    {
        $match = $variations;
        $result = 0;
        foreach ($product as $product_variation) {
            foreach ($product_variation['values'] as $option) {
                foreach ($match as $variation) {
                    $label = data_get($option, 'label');
                    if ($product_variation['name'] == $variation['name'] && $label !== null && in_array($label, data_get($variation, 'values.label', []))) {
                        $result += data_get($option, 'optionPrice', 0);
                    }
                }
            }
        }

        return $result;
    }

    /**
     * The price and stock of the variation a cart line chose, from the item's stored variations.
     *
     * Moved here verbatim from `Helpers::variation_price()` (doc section 123), with the three
     * functions it depends on: `posVariationPrice()`, `variationType()` and the private
     * `matchedVariation()`. They had to move together, since both price lookups end in the same
     * matcher. `$variation` is the JSON the cart stores, and only its first entry is read here;
     * `posVariationPrice()` reads the whole decoded value.
     *
     * Always answers `['price' => , 'stock' => ]`, zeros when nothing matches, never null.
     */
    public function variationPrice($product, $variation)
    {
        $decoded = json_decode($variation ?? '', true);

        return $this->matchedVariation($product, is_array($decoded) ? ($decoded[0] ?? []) : []);
    }

    /** The point-of-sale reading of the same lookup: the decoded value as a whole, not its first entry. */
    public function posVariationPrice($product, $variation)
    {
        $decoded = json_decode($variation ?? '', true);

        return $this->matchedVariation($product, is_array($decoded) ? $decoded : []);
    }

    /**
     * The combination `type` a cart/order line's chosen variation resolves to, or null when none
     * was chosen.
     *
     * BOGO lines can freeze a variation in the food-shape {"name":"variation","values":{"label":
     * [...]}} even for non-food items (see HandlesBogoPricing::bogoCartRows()), so this falls back
     * to that shape's label when the flat {"type":...} key isn't present. Shared by every reader
     * of a stored variation match -- price/stock lookup here and the order-placement stock
     * decrement in PlaceNewOrderTrait -- so a line freezing the food-shape resolves to the same
     * type everywhere instead of only where each caller remembered to unwrap it.
     *
     * **The `?string` return type is part of today's behaviour and must not be "tidied".** A `type`
     * stored as an array (`['type' => ['200gm']]`) makes this throw a TypeError, and
     * `VariationLabelFlatteningTest` fails on exactly that today: it documents flattening that the
     * code does not do. Dropping or widening the return type would make that test pass and change
     * what the cart does with such a line.
     */
    public function variationType($match): ?string
    {
        $match = is_array($match) ? $match : [];
        $type = $match['type'] ?? implode('-', (array) data_get($match, 'values.label', []));

        return $type === '' ? null : $type;
    }

    private function matchedVariation($product, $match)
    {
        $result = ['price' => 0, 'stock' => 0];

        $type = $this->variationType($match);

        if ($type === null) {
            return $result;
        }

        $variations = json_decode($product['variations'] ?? '', true);

        foreach (is_array($variations) ? $variations : [] as $value) {
            if (isset($value['type']) && $value['type'] == $type) {
                $result = ['price' => $value['price'] ?? 0, 'stock' => $value['stock'] ?? 0];
            }
        }

        return $result;
    }
}
