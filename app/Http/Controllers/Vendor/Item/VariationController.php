<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Item\FoodVariationGenerateRequest;
use App\Http\Requests\Panel\Vendor\Item\VariationGenerateRequest;
use App\Services\Item\ItemService;
use App\Services\Item\VariationService;
use App\Services\System\CurrencyService;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The product form's variation widgets: build the combinations, preview a variant's price, and
 * generate the stored structures.
 *
 * Split out of Vendor/ItemController (Phase 3, doc section 26.2). Every endpoint here answers the
 * form over ajax, so none of them is a listing -- which is why this extends `Controller` and not
 * `BaseController` (D1: no `index()` to mandate).
 *
 * The rules live in VariationService and the two generators' failure replies in their FormRequests,
 * which carry the panel's legacy `{errors: [{code, message}]}` envelope at HTTP 200 (D2).
 */
class VariationController extends Controller
{
    public function __construct(
        protected VariationService $variationService,
        protected ItemService $itemService,
        protected CurrencyService $currencyService,
    ) {
    }

    /** The price/stock grid the form previews once the attributes are chosen. */
    public function combination(Request $request): JsonResponse
    {
        $grid = $this->variationService->combinationGrid($request->all());

        return response()->json([
            'view' => view('vendor-views.product.partials._variant-combinations', [
                'combinations' => $grid['combinations'],
                'data' => $grid['rows'],
                'price' => $request->price,
                'product_name' => $request->name,
                'stock' => (bool) $request->stock,
            ])->render(),
            'length' => count($grid['combinations']),
        ]);
    }

    /** What the configured variant costs, as the form displays it. */
    public function price(Request $request): array
    {
        $product = $this->variationService->findPriceable($request->input('item_type'), $request->input('id'));

        return [
            'price' => $this->currencyService->format(
                $this->variationService->priceFor($product, $request->all())
            ),
        ];
    }

    /** The stock rows for one item, opened from the form. */
    public function getVariations(Request $request): JsonResponse
    {
        $product = $this->itemService->findForStore($request['id'], StoreContext::id()) ?? abort(404);

        return response()->json([
            'view' => view('vendor-views.product.partials._get_stock_data', ['product' => $product])->render(),
        ]);
    }

    public function foodVariationGenerator(FoodVariationGenerateRequest $request): JsonResponse
    {
        return response()->json(['variation' => json_encode($request->result()['variations'])]);
    }

    public function variationGenerator(VariationGenerateRequest $request): JsonResponse
    {
        $result = $request->result();

        return response()->json([
            'choice_options' => json_encode($result['choice_options']),
            'variation' => json_encode($result['variations']),
            'attributes' => json_encode($request->has('attribute_id') ? $request->attribute_id : []),
        ]);
    }
}
