<?php

namespace App\Http\Controllers\Vendor\Pos;

use App\Http\Controllers\Controller;
use App\Services\Customer\UserService;
use App\Services\Item\AddonService;
use App\Services\Item\CategoryService;
use App\Services\Item\ItemService;
use App\Services\Item\VariationService;
use App\Services\Order\OrderService;
use App\Services\Promotion\StoreDiscountResolver;
use App\Support\Vendor\StoreContext;
use App\Traits\Order\PosLookupTrait;
use App\Traits\Order\POSDeliveryTypeTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;

/**
 * The POS counter screen: the catalogue, and the panels that open on top of it.
 *
 * Split out of Vendor/POSController (Phase 3, doc section 40). The item and cart lookups it shares
 * with the cart controller live in `PosLookupTrait` (section 39.1) — including `storeItem()`, the
 * ownership guard that makes another store's product id answer 404 rather than be priced onto this
 * cart.
 *
 * `Admin/POSController` keeps its own near-twin of all seven methods (`index` is 98 lines there
 * against 63 here); section 37.1 records why the two are not converged.
 */
class CatalogController extends Controller
{
    use PosLookupTrait;
    use POSDeliveryTypeTrait;

    /** Loaded for every product panel; the views read all five. */
    private const ITEM_DETAIL_RELATIONS = ['module', 'nutritions', 'allergies', 'generic', 'storage'];

    /** Session state that belongs to a cart and must not outlive one. */
    private const CART_SESSION_KEYS = [
        'cart', 'tax_amount', 'tax_included', 'address', 'cart_product_ids', 'customer_id',
    ];

    /** Session state that belongs to whoever the cart was for. */
    private const CUSTOMER_SESSION_KEYS = [
        'tax_amount', 'tax_included', 'customer_id', 'address', 'delivery_type',
        'delivery_type_charge', 'pos_pro_discount', 'pos_pro_benefit_type',
        'pos_pro_delivery_offer_type', 'pos_pro_delivery_percentage',
        'pos_pro_min_order_amount', 'pos_pro_min_order_status',
    ];

    public function __construct(
        protected ItemService $itemService,
        protected CategoryService $categoryService,
        protected AddonService $addonService,
        protected UserService $userService,
        protected OrderService $orderService,
    ) {
    }

    public function index(Request $request): View
    {
        $store = StoreContext::store();

        if ($store?->module_type === 'service') {
            abort(404);
        }

        $category = $request->query('category_id', 0);
        $search = $request->query('search', false);

        $products = $this->itemService->getPosList([
            'store_id' => StoreContext::id(),
            'module_type' => StoreContext::store()?->module_type,
            'category_id' => $category,
            'search' => $search,
        ], 10);

        // A cart holding another store's items cannot be served by this one, so it is dropped
        // rather than silently re-priced.
        if ($request->session()->has('cart') && $this->cartHasOtherStoreItems($request->session()->get('cart'))) {
            session()->forget(self::CART_SESSION_KEYS);
        }

        // Arriving at the screen with an empty cart ends the previous customer's session; paging,
        // searching or filtering is navigation and leaves it alone.
        $isNavigating = $request->filled('search') || $request->filled('category_id') || $request->filled('page');

        if (! $isNavigating && (empty(session('cart')) || count(session('cart')) === 0)) {
            session()->forget(self::CUSTOMER_SESSION_KEYS);
        }

        // Seed the picker's default so the delivery-speed selector, which reads the session,
        // agrees with the cart on first paint.
        if ($orderType = $this->posOrderType($store)) {
            Session::put('order_type', $orderType);
        }

        $customer = Session::get('customer_id')
            ? $this->userService->findWithStorage(Session::get('customer_id'))
            : null;

        $last_order = session('last_order') ? $this->orderService->find(session('last_order')) : null;

        if ($last_order) {
            session(['last_order' => false]);
        }

        return view('vendor-views.pos.index', [
            'categories' => $this->categoryService->getActiveForModule($store->module_id),
            'products' => $products,
            'category' => $category,
            'search' => $search,
            'customer' => $customer,
            'last_order' => $last_order,
            'address_view' => $this->posAddressViewData(Session::get('address')),
        ]);
    }

    /** The product grid on its own, for the screen's ajax repaint. */
    public function items(Request $request): View
    {
        return view('vendor-views.pos._single_product_list', [
            'products' => $this->itemService->getPosList([
                'store_id' => StoreContext::id(),
                'module_type' => StoreContext::store()?->module_type,
                'category_id' => $request->category_id ?? 0,
                'search' => $request->input('search', $request->input('keyword')) ?: false,
            ], min(max((int) $request->input('per_page', 10), 10), 200)),
        ]);
    }

    /** One product's panel, with the first choice of each option pre-selected. */
    public function quickView(Request $request): JsonResponse
    {
        $product = $this->storeItem($request->product_id, self::ITEM_DETAIL_RELATIONS);
        $selected_item = ['id' => $product->id];

        if ($product->module->module_type != 'food') {
            foreach (json_decode($product->choice_options) ?: [] as $choice) {
                $selected_item[$choice->name] = $choice->options[0] ?? null;
            }
        }

        $stock = $this->get_stocks($product, $selected_item);
        $addons = $this->addonService->getActiveByIds(json_decode($product->add_ons) ?: []);
        $store_discount = app(StoreDiscountResolver::class)->resolve($product->store);

        return response()->json([
            'success' => 1,
            'view' => view('vendor-views.pos._item-stock-view',
                compact('product', 'selected_item', 'stock', 'addons', 'store_discount'))->render(),
        ]);
    }

    /** The panel for a line already in the cart, so its selections can be seen. */
    public function quickViewCartItem(Request $request): JsonResponse
    {
        $product = $this->storeItem($request->product_id, self::ITEM_DETAIL_RELATIONS);
        $item_key = $request->item_key;
        $cart_item = $this->cartLine($item_key);

        if (! $cart_item) {
            return response()->json([
                'success' => 0,
                'message' => translate('messages.This item is no longer in the cart'),
            ]);
        }

        $addons = $this->addonService->getActiveByIds(json_decode($product->add_ons) ?: []);
        $store_discount = app(StoreDiscountResolver::class)->resolve($product->store);

        return response()->json([
            'success' => 1,
            'view' => view('vendor-views.pos._quick-view-cart-item',
                compact('product', 'cart_item', 'item_key', 'addons', 'store_discount'))->render(),
        ]);
    }

    public function itemStockView(Request $request): JsonResponse
    {
        $product = $this->storeItem($request->id, self::ITEM_DETAIL_RELATIONS);
        $selected_item = $request->all();
        $stock = $this->get_stocks($product, $selected_item);
        $addons = $this->addonService->getActiveByIds(json_decode($product->add_ons) ?: []);
        $store_discount = app(StoreDiscountResolver::class)->resolve($product->store);

        return response()->json([
            'view' => view('vendor-views.pos._item-stock-view',
                compact('product', 'selected_item', 'stock', 'addons', 'store_discount'))->render(),
        ]);
    }

    /**
     * The cart line's panel, re-rendered after its selections changed.
     *
     * Reads `cart_item_key`, not `item_key` — the edit form posts that name, and the two endpoints
     * genuinely differ on it.
     */
    public function itemStockViewUpdate(Request $request): JsonResponse
    {
        $product = $this->storeItem($request->id, self::ITEM_DETAIL_RELATIONS);
        $selected_item = $request->all();
        $item_key = $request->cart_item_key;
        $cart_item = $this->cartLine($item_key);

        if (! $cart_item) {
            return response()->json([
                'success' => 0,
                'message' => translate('messages.This item is no longer in the cart'),
            ]);
        }

        $stock = $this->get_stocks($product, $selected_item);
        $addons = $this->addonService->getActiveByIds(json_decode($product->add_ons) ?: []);
        $store_discount = app(StoreDiscountResolver::class)->resolve($product->store);

        return response()->json([
            'success' => 1,
            'view' => view('vendor-views.pos._quick-view-cart-item',
                compact('product', 'cart_item', 'item_key', 'stock', 'selected_item', 'addons', 'store_discount'))->render(),
        ]);
    }

    /**
     * What the configured variant costs, as the counter displays it.
     *
     * The computation lives in VariationService, which the API already prices through. The old
     * inline copy passed `$product->store` in the food branch and the acting store in the choice
     * branch; those are the same object here, because PosLookupTrait::storeItem() sets the item's
     * `store` relation to StoreContext::store() before handing it back.
     *
     * Answers a bare array rather than a JsonResponse -- ported as-is.
     */
    public function variantPrice(Request $request): array
    {
        $product = $this->storeItem($request->id);

        return [
            'price' => app(VariationService::class)->formattedPriceFor(
                $product,
                ['addon_id' => $request['addon_id'] ?: []] + $request->all(),
            ),
        ];
    }
}
