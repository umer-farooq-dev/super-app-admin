<?php

namespace App\Http\Controllers\Admin;

use App\Events\Account\CustomerRegisteredAtPos;
use App\Rules\EmailAddress;
use App\Rules\PhoneNumber;
use App\Traits\Item\ItemStockTrait;
use App\Services\Payment\WalletTransactionService;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\User;
use App\Models\Order;
use App\Traits\Order\PlaceNewOrderTrait;
use App\Traits\Order\POSDeliveryTypeTrait;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Services\Item\VariationService;
use App\Services\Order\OrderFinalTaxService;
use App\Services\Promotion\ItemDiscountService;
use App\Services\System\BusinessSettingService;
use App\Services\System\CurrencyService;
use App\Models\Store;
use Illuminate\Database\Query\Expression;
use App\Http\Requests\Panel\Admin\Pos\DeliveryAddressRequest;
use Carbon\Carbon;
use App\Services\Item\PharmacyStoreItemService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Session;
use App\Events\Order\OrderPlaced;
use App\Events\Order\PosOrderPaidFromWallet;
use Illuminate\Support\Facades\Log;
use App\Services\Zone\DeliveryRuleService;
use App\Services\Item\ItemService;
use App\Services\Store\StoreService;
use App\Services\Item\CategoryService;
use App\Services\Customer\UserService;
use App\Services\DeliveryMan\DmVehicleService;
use App\Services\Order\OrderDetailService;
use App\Services\Order\OrderService;

class POSController extends Controller
{
    use ItemStockTrait;

    use PlaceNewOrderTrait;
    use POSDeliveryTypeTrait;

    /**
     * Relations every POS product detail partial touches (quick view, cart item,
     * stock view). Lazy loading is disabled outside production, so these have to
     * be eager loaded up front.
     */
    private const ITEM_DETAIL_RELATIONS = [
        'store.module',
        'store.discount',
        'module',
        'nutritions',
        'allergies',
        'generic',
        'storage',
    ];

    /**
     * Merged in wherever store.discount feeds Helpers::product_discount_calculate()'s default
     * check_store_discount=true path (which resolves the store's running happy hour via
     * HappyHourCatalog::runningHappyHour() -> HappyHour::isRunningNow()): without .dates eager
     * loaded, isRunningNow() queries dates() itself, once per approved enrolment -- the N+1
     * Debugbar flags as "HappyHour => HappyHourDate".
     */
    private function itemHappyHourRelation(): array
    {
        return ['store.happyHourEnrollments' => fn ($query) => $query->approved()->with('happyHour.dates')];
    }

    private function posItem(?Item $item): ?Item
    {
        return app(PharmacyStoreItemService::class)->withStoreListing($item, session('pos_store_id'));
    }

    private function posItemQuery(?Store $store, mixed $storeId, mixed $moduleId): Builder
    {
        return $store?->module?->module_type === 'pharmacy'
            ? app(PharmacyStoreItemService::class)->posItemQuery($store->id)
            : app(ItemService::class)->posItemQueryFor($storeId, $moduleId);
    }

    public function index(Request $request)
    {
        $time = Carbon::now()->toTimeString();
        $category = $request->query('category_id', 0);
        $module_id = Config::get('module.current_module_id');
        $store_id = $request->query('store_id', null);

        // `discount` and `happyHourEnrollments` are both read by Helpers::get_store_discount()
        // (via StoreDiscountResolver -> HappyHourCatalog::runningHappyHour()) while pricing EACH
        // product card below. HappyHourCatalog::runningHappyHour()'s own docblock says the
        // enrolments are "expected to be eager loaded by the caller" -- without this, every
        // product card re-queries happy_hour_store from scratch, one identical query per item.
        // `happyHour.dates` is eager loaded too: HappyHour::isRunningNow() (called for every
        // approved enrolment while resolving which window is live) queries $this->dates() itself,
        // so a store enrolled in more than one happy hour re-triggers that query once per
        // enrolment -- the N+1 Debugbar flags as "HappyHour => HappyHourDate".
        // `storage` backs the logo_full_url accessor shown in the page header.
        $store = app(StoreService::class)->findActiveForPos($store_id);
        if(!$store && $request->has('store_id')){
            Toastr::error(translate('messages.Store is not available'));
            return back();
        }
        session(['pos_store_id' => $store?->id]);
        $search = $request->query('search', false);
        $key = explode(' ', $search ?? '');

        $this->clearStalePosCart($request, $store_id);

        [$products, $categories] = $this->posCatalog($store, $store_id, $module_id, $category, $search, $key, $time);
        $customer = null;
        if (Session::get('customer_id')) {
            $customer = app(UserService::class)->findWithStorage(Session::get('customer_id'));
        }

        $address_view = $this->pos_address_view_data(Session::get('address'));

        return view('admin-views.pos.index', compact('categories', 'products','category', 'search', 'store', 'module_id', 'customer', 'address_view'));
    }


    /** Drops the POS cart (and what hangs off it) when it belongs to another store, or is empty on a fresh visit. */
    private function clearStalePosCart(Request $request, $store_id): void
    {
        if ($request->session()->has('cart')) {
            $cart = $request->session()->get('cart', collect([]));
            if(!isset($cart['store_id']) || $cart['store_id'] != $store_id) {
                session()->forget('cart');
                session()->forget('tax_amount');
                session()->forget('tax_included');
                session()->forget('cart');
                session()->forget('address');
                session()->forget('cart_product_ids');
                session()->forget('customer_id');
            }
        }

        $hasNavParams = $request->filled('search')
            || $request->filled('category_id')
            || $request->filled('page');

        if (!$hasNavParams && (empty(session('cart')) || count(session('cart')) === 0)) {
            session()->forget([
                'tax_amount',
                'tax_included',
                'customer_id',
                'address',
                'delivery_type',
                'delivery_type_charge',
                'cart_product_ids',
                'pos_pro_discount',
                'pos_pro_benefit_type',
                'pos_pro_delivery_offer_type',
                'pos_pro_delivery_percentage',
                'pos_pro_min_order_amount',
                'pos_pro_min_order_status',
            ]);
        }
    }

    /** One page of POS items for the store, plus the categories those items belong to. */
    private function posCatalog($store, $store_id, $module_id, $category, $search, array $key, string $time): array
    {
        $productQuery = $this->posItemQuery($store, $store_id, $module_id);

        $categoryIds = (clone $productQuery)
            ->pluck('category_ids')
            ->flatMap(function ($item) {
                return collect(json_decode($item, true))->pluck('id');
            })->unique()->values();


        $productQuery->when($category, function($query)use($category){
            $query->whereHas('category',function($q)use($category){
                return $q->whereId($category)->orWhere('parent_id', $category);
            });
        })
        ->when($search, function($query)use($key){
            return $query->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('name', 'like', "%{$value}%");
                }
            });
        });


        if(Config::get('module.current_module_type') == 'food'){
            $productQuery=  $productQuery->available($time);
        }

        // withStorage() is applied here rather than on $productQuery so the
        // category_ids pluck above stays a plain column read.
        $products=  $productQuery->withStorage()->latest()->paginate(10);
        $store && app(PharmacyStoreItemService::class)->withStoreListings($products->getCollection(), $store->id);


        $categories = app(CategoryService::class)->activeInCurrentModuleByIds($categoryIds);

        return [$products, $categories];
    }

    public function quick_view(Request $request)
    {
        $product = $this->posItem(app(ItemService::class)->findWithRelationsOrFail(array_merge(self::ITEM_DETAIL_RELATIONS, $this->itemHappyHourRelation()), $request->product_id));

        return response()->json([
            'success' => 1,
            'view' => view('admin-views.pos._quick-view-data', compact('product'))->render(),
        ]);
    }

    public function quick_view_card_item(Request $request)
    {
        $product = $this->posItem(app(ItemService::class)->findWithRelationsOrFail(array_merge(self::ITEM_DETAIL_RELATIONS, $this->itemHappyHourRelation()), $request->product_id));
        $item_key = $request->item_key;
        $cart_item = $this->cartLine($item_key);

        // A stale card in the grid can still point at a line that has since
        // been removed. Reading it straight off the collection raised an
        // undefined-key warning, which Laravel escalates into a 500.
        if (!$cart_item) {
            return response()->json([
                'success' => 0,
                'message' => translate('messages.This item is no longer in the cart'),
            ]);
        }

        return response()->json([
            'success' => 1,
            'view' => view('admin-views.pos._quick-view-cart-item', compact('product', 'cart_item', 'item_key'))->render(),
        ]);
    }

    public function variant_price(Request $request)
    {
        $product = $this->posItem(app(ItemService::class)->findWithRelations(array_merge(['store.discount', 'module'], $this->itemHappyHourRelation()), $request->id));
        if($product->module->module_type == 'food'){
            $price = $product->price;
            $addon_price = 0;
            if ($request['addon_id']) {
                foreach ($request['addon_id'] as $id) {
                    $addon_price += $request['addon-price' . $id] * $request['addon-quantity' . $id];
                }
            }
            $product_variations = json_decode($product->food_variations ?? '', true);
            if ($request->variations && $product_variations && count($product_variations)) {

                $price_total =  $price + app(VariationService::class)->foodVariationPrice($product_variations, $request->variations);
                $price= $price_total - app(ItemDiscountService::class)->productDiscount($product, $price_total, $product->store)['discount_amount'];
            } else {
                $price = $product->price - app(ItemDiscountService::class)->productDiscount($product, $product->price, $product->store)['discount_amount'];
            }
        }else{

            $str = '';
            $quantity = 0;
            $price = 0;
            $addon_price = 0;

            foreach (json_decode($product->choice_options) as $key => $choice) {
                if ($str != null) {
                    $str .= '-' . str_replace(' ', '', $request[$choice->name]);
                } else {
                    $str .= str_replace(' ', '', $request[$choice->name]);
                }
            }

            if($request['addon_id'])
            {
                foreach($request['addon_id'] as $id)
                {
                    $addon_price+= $request['addon-price'.$id]*$request['addon-quantity'.$id];
                }
            }

            if ($str != null) {
                $count = count(json_decode($product->variations));
                for ($i = 0; $i < $count; $i++) {
                    if (json_decode($product->variations)[$i]->type == $str) {
                        $price = json_decode($product->variations)[$i]->price - app(ItemDiscountService::class)->productDiscount($product, json_decode($product->variations)[$i]->price,$product->store)['discount_amount'];
                    }
                }
            } else {
                $price = $product->price - app(ItemDiscountService::class)->productDiscount($product, $product->price,$product->store)['discount_amount'];
            }
        }

        return array('price' => app(CurrencyService::class)->format(($price * $request->quantity)+$addon_price));
    }

    public function addDeliveryInfo(DeliveryAddressRequest $request)
    {
        // Re-price server-side against the store's zone/module, and — the one thing the map
        // cannot price — refuse the save outright when the zone's active delivery rule prices by
        // area or zip code and neither was posted. A client that skipped the picker (or bypassed
        // it entirely) must not be able to save an address the engine can only price at the
        // rule's bare floor.
        $cartForAddress = Session::get('cart');
        $cartStoreId    = is_array($cartForAddress) || $cartForAddress instanceof \Illuminate\Support\Collection
            ? ($cartForAddress['store_id'] ?? null)
            : null;
        $storeForAddress = $cartStoreId ? app(StoreService::class)->findWithZoneRelation($cartStoreId) : null;

        if ($storeForAddress && !$request->area_id && !$request->zip_code_id) {
            $coverage = app(DeliveryRuleService::class)->coverageForZone($storeForAddress->zone_id, $storeForAddress->module_id);
            if (!empty($coverage['coverage'])) {
                return response()->json(['errors' => [[
                    'code' => $coverage['type'] === 'zip_code_wise' ? 'zip_code_id' : 'area_id',
                    'message' => $coverage['type'] === 'zip_code_wise'
                        ? translate('messages.Please select a zip code to calculate the delivery fee')
                        : translate('messages.Please select an area to calculate the delivery fee'),
                ]]]);
            }
        }

        $address = [
            'contact_person_name' => $request->contact_person_name,
            'contact_person_number' => $request->contact_person_number,
            'address_type' => 'delivery',
            'address' => $request->address,
            'floor' => $request->floor,
            'road' => $request->road,
            'house' => $request->house,
            'distance' => $request->distance??0,
            'delivery_fee' => $request->delivery_fee?:0,
            'longitude' => (string)$request->longitude,
            'latitude' => (string)$request->latitude,
            // Only meaningful for a zone whose active delivery rule prices by area or zip code;
            // DeliveryChargeService ignores whichever one doesn't match the active rule.
            'area_id' => $request->area_id ?: null,
            'zip_code_id' => $request->zip_code_id ?: null,
        ];

        $request->session()->put('address', $address);

        // Re-price server-side against the store's zone/module now that a delivery address
        // exists, so a surge active on this zone is reflected in the fee and its tooltip note
        // rather than only appearing after the next customer-change recompute.
        if ($storeForAddress) {
            $this->refreshPosAddressDeliveryFee($storeForAddress, $request->user_id ?: Session::get('customer_id'));
            $address = Session::get('address');
        }

        return response()->json([
            'data' => $address,
            'view' => view('admin-views.pos._address', $this->pos_address_view_data($address))->render(),
        ]);
    }

    private function pos_address_view_data($address): array
    {
        $address = is_array($address) ? $address : null;

        return [
            'address' => $address,
            'address_extra' => collect([
                translate('messages.House') => $address['house'] ?? null,
                translate('messages.Road') => $address['road'] ?? null,
                translate('messages.Floor') => $address['floor'] ?? null,
            ])->filter(fn ($value) => filled($value))->all(),
        ];
    }

    public function item_stock_view(Request $request)
    {
        $product = $this->posItem(app(ItemService::class)->findWithRelationsOrFail(array_merge(self::ITEM_DETAIL_RELATIONS, $this->itemHappyHourRelation()), $request->id));
        $selected_item = $request->all();
        $stock= $this->get_stocks($product,$selected_item);
            return response()->json([
                'view' => view('admin-views.pos._item-stock-view', compact('product','selected_item','stock' ))->render(),
            ]);
    }

    public function item_stock_view_update(Request $request)
    {
        $product = $this->posItem(app(ItemService::class)->findWithRelationsOrFail(array_merge(self::ITEM_DETAIL_RELATIONS, $this->itemHappyHourRelation()), $request->id));
        $selected_item = $request->all();
        $item_key = $request->cart_item_key;
        $cart_item = $this->cartLine($item_key);
        $stock= $this->get_stocks($product,$selected_item);

        if (!$cart_item) {
            return response()->json([
                'success' => 0,
                'message' => translate('messages.This item is no longer in the cart'),
            ]);
        }

        return response()->json([
            'success' => 1,
            'view' => view('admin-views.pos._quick-view-cart-item', compact('product', 'cart_item', 'item_key' ,'stock','selected_item'))->render(),
        ]);
    }

    /**
     * Fetch one line off the session cart without tripping an undefined-key
     * warning when the key has gone (removeFromCart leaves the keys sparse).
     */
    private function cartLine($item_key): ?array
    {
        if ($item_key === null || $item_key === '') {
            return null;
        }

        $cart = session()->get('cart');
        $line = $cart instanceof \Illuminate\Support\Collection
            ? $cart->get($item_key)
            : ($cart[$item_key] ?? null);

        return is_array($line) ? $line : null;
    }


    private function get_stocks($product,$selected_item){
        try {
            if($product->module->module_type == 'food'){
                return null;
            }
            $choice_options=   json_decode($product?->choice_options, true);
            $variation=  json_decode($product?->variations, true);

            if(is_array($choice_options) && is_array($variation)  &&  count($choice_options) == 0 && count($variation) == 0 ){
                return $product->stock ?? null ;
            }

            $choiceNames = array_column($choice_options, 'name');
            $variations = array_map(function ($choiceName) use ($selected_item) {
                return str_replace(' ', '', $selected_item[$choiceName]);
            }, $choiceNames);
            $resultString = implode('-', $variations);
            $stockVariations = json_decode($product->variations, true);
            foreach ($stockVariations as $variation) {
                if ($variation['type'] == $resultString) {
                    $stock = $variation['stock'];
                    break;
                }
            }
        } catch (\Throwable $th) {
            Log::error('admin.pos_controller.get_stocks_failed', [
                'error' => $th->getMessage(),
                'file' => $th->getFile().':'.$th->getLine(),
            ]);
        }

        return $stock ?? null ;
    }

    public function addToCart(Request $request)
    {
        $product = $this->posItem(app(ItemService::class)->findWithRelations(array_merge(['store.discount', 'module', 'storage'], $this->itemHappyHourRelation()), $request->id));
        $product_ids = $request->session()->has('cart_product_ids') ? $request->session()->get('cart_product_ids') : [];
        $data = $product->module->module_type == 'food'
            ? $this->addFoodLine($request, $product)
            : $this->addItemLine($request, $product);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $product_ids[$product->id] = $request['quantity'];
        $request->session()->put('cart_product_ids', $product_ids);

        $this->setPosCalculatedTax($product->store);
        return response()->json([
            'data' => $data
        ]);
    }

    /** Food item: returns the JSON reply to stop with, or what to answer (the new line, or 2 for an edited line). */
    private function addFoodLine(Request $request, $product): array|int|JsonResponse
    {
        $data = array();
        $data['id'] = $product->id;
        $str = '';
        $variations = [];
        $price = 0;
        $addon_price = 0;
        $variation_price=0;

        $product_variations = json_decode($product->food_variations ?? '', true);
        if ($request->variations && $product_variations && count($product_variations)) {
            if ($error = $this->foodVariationError($request->variations)) {
                return $error;
            }
            $variation_data = app(VariationService::class)->selectedVariations($product_variations, $request->variations);
            $variation_price = $variation_data['price'];
            $variations = $request->variations;
        }
        $data['variations'] = $variations;
        $data['variant'] = $str;

        $price = $product->price + $variation_price;
        $data['variation_price'] = $variation_price;
        $data['quantity'] = $request['quantity'];
        $data['price'] = $price;
        $data['name'] = $product->name;
        $data['discount'] = app(ItemDiscountService::class)->productDiscount($product, $price, $product->store)['discount_amount'];
        $data['image'] = $product->image;
        $data['image_full_url'] = $product->image_full_url;
        $data['storage'] = $product->storage?->toArray();
        $data['add_ons'] = [];
        $data['add_on_qtys'] = [];
        $data['maximum_cart_quantity'] = $product->maximum_cart_quantity;
        $data['stock_quantity'] = null;
        $data = $this->withAddons($request, $data);

        if ($request->session()->has('cart')) {
            $cart = $request->session()->get('cart', collect([]));
            if (isset($request->cart_item_key)) {
                $cart[$request->cart_item_key] = $data;
                $data = 2;
            } else {
                $cart->push($data);
            }
        } else {
            $cart = collect([$data,'store_id'=>$product->store_id]);
            $request->session()->put('cart', $cart);
        }

        return $data;
    }

    /** The reply for a food line whose variation choices break the item's min/max/required rules; null when they are fine. */
    private function foodVariationError($variations): ?JsonResponse
    {
        foreach($variations  as $key=> $value ){

            if($value['required'] == 'on' &&  isset($value['values']) == false){
                return response()->json([
                    'data' => 'variation_error',
                    'message' => translate('Selection required') . ': ' . $value['name'],
                ]);
            }
            if(isset($value['values'])  && $value['min'] != 0 && $value['min'] > count($value['values']['label'])){
                return response()->json([
                    'data' => 'variation_error',
                    'message' => translate('Please select minimum').' '.$value['min'].' '.translate('For').' '.$value['name'].'.',
                ]);
            }
            if(isset($value['values']) && $value['max'] != 0 && $value['max'] < count($value['values']['label'])){
                return response()->json([
                    'data' => 'variation_error',
                    'message' => translate('Please select maximum').' '.$value['max'].' '.translate('For').' '.$value['name'].'.',
                ]);
            }
        }

        return null;
    }

    /** Adds the chosen add-ons (ids, quantities and their total price) to a cart line. */
    private function withAddons(Request $request, array $data): array
    {
        $addon_price = 0;
        if ($request['addon_id']) {
            foreach ($request['addon_id'] as $id) {
                $addon_price += $request['addon-price' . $id] * $request['addon-quantity' . $id];
                $data['add_on_qtys'][] = $request['addon-quantity' . $id];
            }
            $data['add_ons'] = $request['addon_id'];
        }

        $data['addon_price'] = $addon_price;

        return $data;
    }

    /** Non-food item: same contract as addFoodLine (0, 1 and -1 are the refusals: over limit, already in cart, other store). */
    private function addItemLine(Request $request, $product): array|int|JsonResponse
    {
        $data = array();
        $data['id'] = $product->id;

        $selected_item = $request->all();
        $stock= $this->get_stocks($product,$selected_item);
        if($product?->maximum_cart_quantity > 0){
            if(((isset($stock) && min($stock, $product?->maximum_cart_quantity) < $request->quantity )||  $product?->maximum_cart_quantity <  $request->quantity  ) ){
                return response()->json([
                    'data' => 0
                ]);
            }
        }

        [$data, $str] = $this->applyChoices($request, $product, $data);
        if ($this->isVariantInCart($request, $str)) {
            return response()->json([
                'data' => 1
            ]);
        }
        [$price, $data] = $this->variantPrice($product, $str, $data);

        $data['stock_quantity'] = $stock;
        $data['quantity'] = $request['quantity'];
        $data['price'] = $price;
        $data['name'] = $product->name;
        $data['discount'] = app(ItemDiscountService::class)->productDiscount($product, $price,$product->store)['discount_amount'];
        $data['image'] = $product->image;
        $data['image_full_url'] = $product->image_full_url;
        $data['storage'] = $product->storage?->toArray();
        $data['add_ons'] = [];
        $data['add_on_qtys'] = [];
        $data['maximum_cart_quantity'] = $product->maximum_cart_quantity;
        $data = $this->withAddons($request, $data);

        return $this->storeItemLine($request, $product, $data);
    }

    /** Copies the chosen options onto the line; returns the line and its variant string (e.g. "12oz-Vegan"). */
    private function applyChoices(Request $request, $product, array $data): array
    {
        $str = '';
        $variations = [];
        foreach (json_decode($product->choice_options) as $key => $choice) {
            $data[$choice->name] = $request[$choice->name];
            $variations[$choice->title] = $request[$choice->name];
            if ($str != null) {
                $str .= '-' . str_replace(' ', '', $request[$choice->name]);
            } else {
                $str .= str_replace(' ', '', $request[$choice->name]);
            }
        }
        $data['variations'] = $variations;
        $data['variant'] = $str;

        return [$data, $str];
    }

    /** The price of the chosen variant (the item price when it has no options); returns it with the line. */
    private function variantPrice($product, string $str, array $data): array
    {
        $price = 0;
        if ($str != null) {
            $count = count(json_decode($product->variations));
            for ($i = 0; $i < $count; $i++) {
                if (json_decode($product->variations)[$i]->type == $str) {
                    $price = json_decode($product->variations)[$i]->price;
                    $data['variations'] = json_decode($product->variations, true)[$i];
                }
            }
        } else {
            $price = $product->price;
        }

        return [$price, $data];
    }

    /** Puts the line in the POS cart (new, or replaced when editing); returns what to answer, or the refusal for another store's cart. */
    private function storeItemLine(Request $request, $product, array $data): array|int|JsonResponse
    {
        if ($request->session()->has('cart')) {
            $cart = $request->session()->get('cart', collect([]));

            if(!isset($cart['store_id']) || $cart['store_id'] != $product->store_id) {
                return response()->json([
                    'data' => -1
                ]);
            }
            if(isset($request->cart_item_key))
            {
                $cart[$request->cart_item_key] = $data;
                $data = 2;
            }
            else
            {
                $cart->push($data);
            }


        } else {
            $cart = collect([$data]);
            $cart->put('store_id', $product->store_id);
            $request->session()->put('cart', $cart);
        }

        return $data;
    }

    /** True when a new (not edited) line for this item and variant is already in the cart. */
    private function isVariantInCart(Request $request, string $str): bool
    {
        if ($request->session()->has('cart') && !isset($request->cart_item_key)) {
            if (count($request->session()->get('cart')) > 0) {
                foreach ($request->session()->get('cart') as $key => $cartItem) {
                    if (is_array($cartItem) && $cartItem['id'] == $request['id'] && $cartItem['variant'] == $str) {
                        return true;
                    }
                }

            }
        }

        return false;
    }

    public function single_items(Request $request)
    {
        $time = Carbon::now()->toTimeString();
        $category = $request->category_id??0;
        $module_id = Config::get('module.current_module_id');
        $store_id = $request->store_id;
        $store = app(StoreService::class)->findActiveWithDiscount($store_id);
        $keyword = $request->input('search', $request->input('keyword')) ?: false;
        $key = explode(' ', (string) $keyword);
        $per_page = min(max((int) $request->input('per_page', 10), 10), 200);
        $products = $this->posItemQuery($store, $store_id, $module_id)
            ->when($category, function($query)use($category){
                $query->whereHas('category',function($q)use($category){
                    return $q->whereId($category)->orWhere('parent_id', $category);
                });
            })
            ->when($keyword, function($query)use($key){
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            });

            if(Config::get('module.current_module_type') == 'food'){
                $products=  $products->available($time);
            }
            $products=  $products->withStorage()->latest()->paginate($per_page);
            $store && app(PharmacyStoreItemService::class)->withStoreListings($products->getCollection(), $store->id);

        return view('admin-views.pos._single_product_list', compact('products','store'));
    }

    public function cart_items(Request $request)
    {
        $store = app(StoreService::class)->findStoreById($request->store_id);

        $customer = null;
        if (Session::get('customer_id')) {
            $customer = app(UserService::class)->findCustomerById(Session::get('customer_id'));
        }
        return view('admin-views.pos._cart', compact('store', 'customer'));
    }


    public function removeFromCart(Request $request)
    {
        if ($request->session()->has('cart')) {
            $cart = $request->session()->get('cart', collect([]));
            if($request->session()->has('cart_product_ids')) {
                $item_id = $cart[$request->key]['id'];
                $product_ids = $request->session()->get('cart_product_ids');
                if (isset($product_ids[$item_id])) {
                    unset($product_ids[$item_id]);
                    $request->session()->put('cart_product_ids', $product_ids);
                }
            }

            $cart->forget($request->key);
            $request->session()->put('cart', $cart);

            $product = $this->posItem(app(ItemService::class)->findWithRelations('store.discount', $item_id));
            if ($product && $product->store) {
                $this->setPosCalculatedTax($product->store);
            }

        }

        return response()->json([],200);
    }

    public function updateQuantity(Request $request)
    {
        $cart = $request->session()->get('cart', collect([]));
        $cart = $cart->map(function ($object, $key) use ($request) {
            if ($key == $request->key) {
                $object['quantity'] = $request->quantity;
            }
            return $object;
        });
        $request->session()->put('cart', $cart);
        if($request->session()->has('cart_product_ids')) {
            $item_id = $cart[$request->key]['id'];
            $product_ids = $request->session()->get('cart_product_ids');
            if (isset($product_ids[$item_id])) {
                $product_ids[$item_id] = $request['quantity'];
                $request->session()->put('cart_product_ids', $product_ids);
            }
        }

        try {
            $product_id = $cart[$request->key]['id'];
            $product = $this->posItem(app(ItemService::class)->findWithRelations('store.discount', $product_id));
            if ($product && $product->store) {
                $this->setPosCalculatedTax($product->store);
            }
        } catch (\Exception $e) {
            \Log::error('Failed to recalculate tax after quantity update: ' . $e->getMessage());
        }

        return response()->json([],200);
    }

    public function emptyCart(Request $request)
    {
        session()->forget([
            'cart',
            'tax_amount',
            'tax_included',
            'address',
            'cart_product_ids',
            'customer_id',
            'delivery_type',
            'delivery_type_charge',
            'pos_pro_discount',
            'pos_pro_benefit_type',
            'pos_pro_delivery_offer_type',
            'pos_pro_delivery_percentage',
            'pos_pro_min_order_amount',
            'pos_pro_min_order_status',
        ]);
        return response()->json([], 200);
    }

    public function update_tax(Request $request)
    {
        $cart = $request->session()->get('cart', collect([]));
        $cart['tax'] = $request->tax;
        $request->session()->put('cart', $cart);
        return back();
    }

    public function update_discount(Request $request)
    {
        $cart = $request->session()->get('cart', collect([]));
        $cart['discount'] = $request->discount;
        $cart['discount_type'] = $request->type;
        $request->session()->put('cart', $cart);
        return back();
    }

    public function update_paid(Request $request)
    {
        $cart = $request->session()->get('cart', collect([]));
        $cart['paid'] = $request->paid;
        $request->session()->put('cart', $cart);
        return back();
    }

    public function get_customers(Request $request){
        $key = explode(' ', $request['q'] ?? '');
        $data = app(UserService::class)->searchForPicker($key);

        return response()->json($data);
    }

    public function place_order(Request $request)
    {
        if(!$request->user_id){
            Toastr::error(translate('messages.No customer selected'));
            return back();
        }
        $customer = app(UserService::class)->findCustomerById($request->user_id);

        if ($refusal = $this->posOrderInputRefusal($request, $customer)) {
            return $refusal;
        }
        $address = $request->session()->get('address');

        $distance_data = isset($address) ? $address['distance'] : 0;

        $store = app(StoreService::class)->findWithSubscription($request->store_id);


        if(!$store){
            Toastr::error(translate('messages.Sorry the store is not available'));
            return back()->withInput()->with('customer', $customer);
        }

        [$self_delivery_status, $refusal] = $this->posStoreRefusal($store, $customer);
        if ($refusal) {
            return $refusal;
        }

        $vehicle_id = $this->posVehicleForDistance($self_delivery_status, $distance_data);



        $cart = $request->session()->get('cart');

        $order = $this->newPosOrder($address, $request, $store, $vehicle_id);


        [$additionalCharges, $additional_charge, $extra_packaging_amount] = $this->posOrderCharges($store);

        $totals = $this->posOrderTotals($cart, $store, $customer, $order, $address, $additionalCharges);
        if ($totals instanceof JsonResponse) {
            return $totals;
        }

        try {
            return $this->commitPosOrder($request, $order, $customer, $store, $totals, $additional_charge, $extra_packaging_amount, $self_delivery_status);
        } catch (\Exception $e) {
            info(['Admin pos order error_____',$e]);
        }
        Toastr::warning(translate('messages.Failed to place order'));
        return back()->withInput()->with('customer', $customer);
    }

    /** The checks on what the admin sent (payment method, cart, address, wallet switch); the redirect to stop with, or null. */
    private function posOrderInputRefusal(Request $request, $customer): ?RedirectResponse
    {
        if(!$request->type){
            Toastr::error(translate('No payment method selected'));
            return back();
        }
        if ($request->session()->has('cart')) {
            if (count($request->session()->get('cart')) < 2) {
                Toastr::error(translate('messages.Cart empty warning'));
                return back();
            }
        } else {
            Toastr::error(translate('messages.Cart empty warning'));
            return back();
        }
        if ($request->session()->has('address')) {
            $address = $request->session()->get('address');
        }else {
            if(!isset($address['delivery_fee'])){
                Toastr::error(translate('messages.Please select a valid delivery location on the map'));
                return back();
            }
            Toastr::error(translate('messages.delivery_information_warning'));
            return back();
        }
        if($request->type == 'wallet' && app(BusinessSettingService::class)->value('wallet_status', false) != 1)
        {
            Toastr::error(translate('messages.Customer wallet disable warning'));
            return back()->withInput()->with('customer', $customer);
        }

        return null;
    }

    /** Subscription and order-limit checks on the store; returns [who delivers (self delivery on or off), the redirect to stop with or null]. */
    private function posStoreRefusal($store, $customer): array
    {
        $self_delivery_status = $store->self_delivery_system;
        $store_sub=$store?->store_sub;
        if ($store->is_valid_subscription) {

            $self_delivery_status = $store_sub->self_delivery;

            if($store_sub->max_order != "unlimited" && $store_sub->max_order <= 0){
                Toastr::error(translate('messages.The store has reached the maximum number of orders'));
                return [$self_delivery_status, back()->withInput()->with('customer', $customer)];
            }
        } elseif($store->store_business_model == 'unsubscribed'){
            Toastr::error(translate('messages.The store is not subscribed or subscription has expired'));
            return [$self_delivery_status, back()->withInput()->with('customer', $customer)];
        }

        return [$self_delivery_status, null];
    }

    /** Prices the cart (items, discounts, pro-customer discount, tax); the figures the order needs, or the 403 reply for an item that cannot be sold. */
    private function posOrderTotals($cart, $store, $customer, $order, $address, $additionalCharges): array|JsonResponse
    {
        $order_details = $this->makePosOrderDetails($cart, null, $store);

        if (data_get($order_details, 'status_code') === 403) {
            return response()->json([
                'errors' => [
                    ['code' => data_get($order_details, 'code'), 'message' => data_get($order_details, 'message')]
                ]
            ], data_get($order_details, 'status_code'));
        }

        $total_addon_price = $order_details['total_addon_price'];
        $product_price = $order_details['product_price'];
        $store_discount_amount = $order_details['store_discount_amount'];
        $flash_sale_admin_discount_amount = $order_details['flash_sale_admin_discount_amount'];
        $flash_sale_vendor_discount_amount = $order_details['flash_sale_vendor_discount_amount'];
        $product_data = $order_details['product_data'];
        $order_details = $order_details['order_details'];

        $total_price = $product_price + $total_addon_price - $store_discount_amount - $flash_sale_admin_discount_amount - $flash_sale_vendor_discount_amount;
        $totalDiscount = $store_discount_amount + $flash_sale_admin_discount_amount + $flash_sale_vendor_discount_amount;

        [$isProCustomer, $pro_discount_amount, $pro_offer, $total_price, $totalDiscount] = $this->applyPosProDiscount($customer, $product_price, $total_addon_price, $total_price, $store, $totalDiscount);

        [$pro_delivery_savings, $tax_amount, $taxMap, $orderTaxIds] = $this->calculatePosDeliveryAndTax($store, $order, $address, $flash_sale_admin_discount_amount, $flash_sale_vendor_discount_amount, $order_details, $additionalCharges, $totalDiscount, $total_price);

        return compact('store_discount_amount', 'product_price', 'total_addon_price', 'flash_sale_admin_discount_amount', 'flash_sale_vendor_discount_amount',
            'order_details', 'product_data', 'isProCustomer', 'pro_discount_amount', 'pro_offer', 'total_price', 'pro_delivery_savings', 'tax_amount', 'taxMap', 'orderTaxIds');
    }

    /** Saves the order and what hangs off it (wallet payment, pro saving, lines, session); returns the redirect to answer with. */
    private function commitPosOrder(Request $request, $order, $customer, $store, array $totals, $additional_charge, $extra_packaging_amount, $self_delivery_status)
    {
        [
            'store_discount_amount' => $store_discount_amount, 'product_price' => $product_price, 'total_addon_price' => $total_addon_price,
            'flash_sale_admin_discount_amount' => $flash_sale_admin_discount_amount, 'flash_sale_vendor_discount_amount' => $flash_sale_vendor_discount_amount,
            'order_details' => $order_details, 'product_data' => $product_data, 'isProCustomer' => $isProCustomer, 'pro_discount_amount' => $pro_discount_amount,
            'pro_offer' => $pro_offer, 'total_price' => $total_price, 'pro_delivery_savings' => $pro_delivery_savings, 'tax_amount' => $tax_amount,
            'taxMap' => $taxMap, 'orderTaxIds' => $orderTaxIds,
        ] = $totals;
        $order->store_discount_amount= $store_discount_amount;
        $order->tax_percentage = 0;
        $order->total_tax_amount = $tax_amount;
        $order->additional_charge = $additional_charge;
        $order->extra_packaging_amount = $extra_packaging_amount;
        $pro_delivery_savings = $this->applyPosDeliveryFeeAndSaver($product_price, $total_addon_price, $store_discount_amount, $flash_sale_admin_discount_amount, $flash_sale_vendor_discount_amount, $order, $store, $pro_delivery_savings, $total_price, $tax_amount, $self_delivery_status);

        // Pro customer's delivery-fee benefit, applied last: against the delivery fee as the
        // admin actually set it up -- Express premium or Slightly Delay reduction already
        // folded in, not the pre-saver base -- so a Slightly Delay order isn't discounted as
        // if the customer were still being charged the undiscounted fee, matching what the
        // address modal and delivery-type picker showed the admin. applyProCustomerDeliveryFee()
        // itself no-ops when the benefit type isn't 'delivery_fee' or the charge is already 0.
        if ($isProCustomer) {
            $pro_delivery_savings = $this->applyPosProDeliveryBenefit($order, $pro_offer, $total_price, $store, $pro_delivery_savings);
        }

        $order->adjusment = $request->amount - ($total_price + $tax_amount + $order->delivery_charge + $order->additional_charge + $order->extra_packaging_amount);
        $order->payment_method = $request->type == 'wallet'?'wallet':'cash_on_delivery';


        if ($refusal = $this->posPaymentRefusal($request, $order, $customer)) {
            return $refusal;
        }
        $order->save();

        if ($request->type == 'wallet') {
            app(WalletTransactionService::class)->recordWalletTransaction($order->user_id, $order->order_amount, 'order_place', $order->id);

            rescue(fn () => PosOrderPaidFromWallet::dispatch($order, $customer));
        }

        $this->recordPosProSaving($isProCustomer, $pro_offer, $pro_discount_amount, $pro_delivery_savings, $order, $customer, $store);

        $this->savePosOrderLines($request, $taxMap, $order_details, $order, $orderTaxIds, $product_data, $store);

        $this->forgetPosOrderSession();
        session(['last_order' => $order->id]);
        try {
            OrderPlaced::dispatch($order);
            $store?->consumeSubscriptionOrder();
        } catch (\Throwable $e) {
            report($e);
        }
        Toastr::success(translate('messages.Order placed successfully'));
        return back();
    }

    /** COD amount limit and wallet balance checks; the redirect to stop with, or null. */
    private function posPaymentRefusal(Request $request, $order, $customer): ?RedirectResponse
    {
        $max_cod_order_amount = app(BusinessSettingService::class)->findRowByKey('max_cod_order_amount');
        $max_cod_order_amount_value=  $max_cod_order_amount ? $max_cod_order_amount->value : 0;
        if( $max_cod_order_amount_value > 0 && $order->payment_method == 'cash_on_delivery' && $order->order_amount > $max_cod_order_amount_value){
        Toastr::error(translate('messages.You can not Order more then').' '.$max_cod_order_amount_value .app(CurrencyService::class)->symbol().' '. translate('messages.on COD order.')  );
        return back()->withInput()->with('customer', $customer);
        }

        if($request->type == 'wallet'){
            if($request->user_id){

                if($customer->wallet_balance < $order->order_amount){
                    Toastr::error(translate('messages.insufficient_wallet_balance'));
                    return back()->withInput()->with('customer', $customer);
                }
            }else{
                Toastr::error(translate('messages.No customer selected'));
                return back()->withInput()->with('customer', $customer);
            }
        };

        return null;
    }

    public function generate_invoice($id)
    {
        $order = app(OrderService::class)->findForInvoice($id);

        return response()->json([
            'success' => 1,
            'view' => view('admin-views.pos.invoice', compact('order'))->render(),
        ]);
    }

    public function customer_store(Request $request)
    {
        $request->validate([
            'f_name' => 'required',
            'l_name' => 'required',
            'email' => EmailAddress::rules('required', 'users'),
            'phone' => PhoneNumber::rules('nullable', 'users'),
        ]);


        $customer = new User();
        $customer->f_name = $request['f_name'];
        $customer->l_name = $request['l_name'];
        $customer->email = $request['email'];
        $customer->phone = $request['phone'];
        $customer->password = bcrypt('password');
        $customer->is_from_pos = 1;
        $customer->save();


        try {
            CustomerRegisteredAtPos::dispatch($customer, 'password');
        } catch (\Exception $ex) {
            Log::error('admin.pos_controller.customer_store_failed', [
                'error' => $ex->getMessage(),
                'file' => $ex->getFile().':'.$ex->getLine(),
            ]);
        }
        Toastr::success(translate('Added successfully'));
      return back()->with('customer', $customer);
    }

    public function extra_charge(Request $request)
    {
        $distance_data = $request->distancMileResult ?? 1;
        $storeId       = $request->store_id;

        $delivery_calc = $this->calculatePosDeliveryFee(
            $storeId,
            $distance_data,
            $request->area_id,
            $request->zip_code_id,
        );

        // The plain base+surge quote — a Pro customer's discount is applied once, as the last
        // step, only in the cart summary and at order placement (see
        // PlaceNewOrderTrait::calculatePosDeliveryFee()'s own docblock).
        return response()->json($delivery_calc['original_delivery_charge'], 200);
    }

    public function getUserData(Request $request){
        if($request->customer_id){
            $user= app(UserService::class)->findWithStorageByCustomerId($request->customer_id);
            if ($user) {
                $previousCustomerId = (int) (Session::get('customer_id') ?? 0);
                $newCustomerId      = (int) $request->customer_id;

                if ($previousCustomerId !== $newCustomerId) {
                    Session::forget([
                        'address',
                        'delivery_type',
                        'delivery_type_charge',
                        'pos_pro_discount',
                        'pos_pro_benefit_type',
                        'pos_pro_delivery_offer_type',
                        'pos_pro_delivery_percentage',
                        'pos_pro_min_order_amount',
                        'pos_pro_min_order_status',
                    ]);
                }

                Session::put('customer_id', $newCustomerId);

                $cartForRecompute  = Session::get('cart');
                $cartStoreId       = is_array($cartForRecompute) || $cartForRecompute instanceof \Illuminate\Support\Collection
                    ? ($cartForRecompute['store_id'] ?? null)
                    : null;
                $storeForRecompute = $cartStoreId
                    ? app(StoreService::class)->findForRecompute($cartStoreId)
                    : null;
                if ($storeForRecompute) {
                    $this->setPosCalculatedTax($storeForRecompute);
                    $this->refreshPosAddressDeliveryFee($storeForRecompute, $newCustomerId);
                }

                $user = [
                    'id' => $user->id,
                    'customer_name' => $user->f_name . ' ' . $user->l_name,
                    'customer_phone' => $user->phone,
                    'customer_wallet' => app(CurrencyService::class)->format($user->wallet_balance),
                    'customer_image' => $user->image_full_url,
                ];
                }
            return response()->json($user,200);
        }
        return response()->json([],200);
    }
    public function getDeliveryTypes(Request $request)
    {
        $moduleId = (int) ($request->query('module_id') ?? Config::get('module.current_module_id'));
        $zoneId   = (int) $request->query('zone_id');

        // sub_self_delivery reads $this->store_sub.
        $store = $request->filled('store_id') ? app(StoreService::class)->findWithSubscriptionViaQuery($request->query('store_id')) : null;
        if ($zoneId <= 0 && $store) {
            $zoneId = (int) ($store->zone_id ?? 0);
        }
        $selfDelivery = $store ? (bool) $store->sub_self_delivery : null;

        $deliveryFee = $request->filled('delivery_fee')
            ? (float) $request->query('delivery_fee')
            : (float) (session('address.delivery_fee') ?? 0);

        return response()->json($this->loadDeliveryTypes($moduleId, $zoneId, $deliveryFee, $selfDelivery, $store?->delivery_time));
    }

    /**
     * The area/zip picker for a store's zone, when its active delivery rule prices by one of
     * them. `type` is null and `coverage` empty for a distance/flat-priced zone — the same shape
     * the Builder storefront's coverage picker reads, so the front end just hides the picker
     * when `coverage` comes back empty rather than branching on `type` itself.
     */
    public function getDeliveryCoverage(Request $request)
    {
        $store = $request->filled('store_id') ? app(StoreService::class)->findStoreById($request->query('store_id')) : null;

        if (!$store) {
            return response()->json(['type' => null, 'coverage' => []]);
        }

        return response()->json(app(DeliveryRuleService::class)->coverageForZone($store->zone_id, $store->module_id));
    }

    public function setDeliveryType(Request $request)
    {
        $this->storeDeliveryType($request);
        return response()->json(['success' => true]);
    }

    private function forgetPosOrderSession()
    {
        session()->forget([
                'cart',
                'tax_amount',
                'tax_included',
                'tax_include',
                'address',
                'cart_product_ids',
                'customer_id',
                'delivery_type',
                'delivery_type_charge',
                'pos_pro_discount',
                'pos_pro_benefit_type',
                'pos_pro_delivery_offer_type',
                'pos_pro_delivery_percentage',
                'pos_pro_min_order_amount',
                'pos_pro_min_order_status',
            ]);
    }

    private function savePosOrderLines(Request $request, $taxMap, $order_details, $order, $orderTaxIds, $product_data, $store)
    {
        if ($request->order_type !== 'parcel') {
                $taxMapCollection = collect($taxMap);
                foreach ($order_details as $key => $item) {
                    $order_details[$key]['order_id'] = $order->id;

                    if ($item['item_id']) {
                        $item_id = $item['item_id'];
                    } else {
                        $item_id = $item['item_campaign_id'];
                    }
                    $index = $taxMapCollection->search(function ($tax) use ($item_id) {
                        return $tax['product_id'] == $item_id;
                    });
                    if ($index !== false) {
                        $matchedTax = $taxMapCollection->pull($index);
                        $order_details[$key]['tax_status'] = $matchedTax['include'] == 1 ? 'included' : 'excluded';
                        $order_details[$key]['tax_amount'] = $matchedTax['totalTaxamount'];
                    }
                }

                app(OrderDetailService::class)->insertRows($order_details);
                if (count($orderTaxIds)) {
                    \Modules\TaxModule\Services\CalculateTaxService::updateOrderTaxData(
                        orderId: $order->id,
                        orderTaxIds: $orderTaxIds,
                    );
                }
                if (count($product_data) > 0) {
                    foreach ($product_data as $item) {
                        self::updateItemStock($item['item'], $item['quantity'], $item['variant'])->save();
                        if ($item['item'] instanceof Item) {
                            self::updateFlashSaleStock($item['item'], $item['quantity'])?->save();
                        }
                    }
                }
                $store->increment('total_order');
            }
    }

    private function recordPosProSaving($isProCustomer, $pro_offer, $pro_discount_amount, $pro_delivery_savings, $order, $customer, $store)
    {
        if ($isProCustomer && ($pro_offer['status'] ?? false)) {
                $amountSaved = $pro_discount_amount > 0 ? $pro_discount_amount : $pro_delivery_savings;
                if ($amountSaved > 0) {
                    $this->recordOrderProDiscount(
                        orderId: (int) $order->id,
                        userId: (int) $customer->id,
                        proOffer: $pro_offer,
                        amountSaved: (float) $amountSaved,
                        originalDeliveryCharge: $order->original_delivery_charge ?? null,
                        moduleType: $store?->module?->module_type,
                    );
                }
            }
    }

    private function applyPosProDeliveryBenefit($order, $pro_offer, $total_price, $store, $pro_delivery_savings)
    {
        $netDeliveryFee = (float) $order->delivery_charge + match ($order->delivery_type) {
                    \App\Models\ModuleZoneDeliveryOption::TYPE_EXPRESS => (float) $order->delivery_type_charge,
                    \App\Models\ModuleZoneDeliveryOption::TYPE_SLIGHTLY_DELAY => -(float) $order->delivery_type_charge,
                    default => 0.0,
                };
                $proDeliveryApply = $this->applyProCustomerDeliveryFee(
                    $pro_offer,
                    $netDeliveryFee,
                    $total_price,
                    $order->free_delivery_by,
                    $store?->module?->module_type,
                );
                $pro_delivery_savings = (float) ($proDeliveryApply['savings'] ?? 0);
                if ($pro_delivery_savings > 0) {
                    // Savings taken off the pre-saver base, NOT off $netDeliveryFee's own
                    // returned figure -- delivery_type_charge stays a separate, untouched amount
                    // that applySaverToOrder() has already folded into order_amount above, so
                    // subtracting the discount from the net fee here would double-count it.
                    $order->delivery_charge  = (float) $order->delivery_charge - $pro_delivery_savings;
                    $order->free_delivery_by = $proDeliveryApply['free_delivery_by'] ?? $order->free_delivery_by;
                    $order->order_amount    -= $pro_delivery_savings;
                }
        return $pro_delivery_savings;
    }

    private function applyPosDeliveryFeeAndSaver($product_price, $total_addon_price, $store_discount_amount, $flash_sale_admin_discount_amount, $flash_sale_vendor_discount_amount, $order, $store, $pro_delivery_savings, $total_price, $tax_amount, $self_delivery_status)
    {
        $pos_eligible_amount = max(0, $product_price + $total_addon_price - $store_discount_amount - ($flash_sale_admin_discount_amount ?? 0) - ($flash_sale_vendor_discount_amount ?? 0));
            $pos_effective_delivery = $this->effectiveFee(
                (float) $order->delivery_charge,
                $store,
                $pos_eligible_amount,
                $this->resolveCouponCodeFromSession(),
            );
            if ($pos_effective_delivery['is_free']) {

                $order->delivery_charge  = 0;
                $order->surge_amount     = 0;
                $order->free_delivery_by = $pos_effective_delivery['free_by'];
                $pro_delivery_savings    = 0.0;
            }

            $order->order_amount = $total_price + $tax_amount + $order->delivery_charge + $order->additional_charge + $order->extra_packaging_amount;
            $this->applySaverToOrder($order, (int) $order->module_id, (int) $order->zone_id, (float) $order->delivery_charge, (bool) $self_delivery_status);
        return $pro_delivery_savings;
    }

    private function applyPosProDiscount($customer, $product_price, $total_addon_price, $total_price, $store, $totalDiscount)
    {
        $isProCustomer       = $customer && (int) $customer->pro_status === 1;
        $pro_discount_amount = 0.0;
        $pro_offer           = ['status' => false, 'benefit' => null];
        if ($isProCustomer) {
            $proApply            = $this->applyProCustomerDiscount(
                $customer->id,
                $product_price + $total_addon_price,
                $total_price,
                $store?->module?->module_type,
            );
            $pro_offer           = $proApply['offer'];
            $pro_discount_amount = (float) $proApply['discount'];
            $total_price         = (float) $proApply['total_price'];
            $totalDiscount      += $pro_discount_amount;
        }
        return [$isProCustomer, $pro_discount_amount, $pro_offer, $total_price, $totalDiscount];
    }

    private function posOrderCharges($store)
    {
        $additionalCharges = [];
        $settings = app(BusinessSettingService::class)->valuesFor([
            'additional_charge_status',
            'additional_charge',
            'extra_packaging_data',
        ]);

        $additional_charge_status  = $settings['additional_charge_status'] ?? null;
        $additional_charge         = $additional_charge_status == 1 ? (float) ($settings['additional_charge'] ?? 0) : 0.0;

        // Same gating PlaceNewOrderTrait::makeOrderDetails() applies (app/Traits/Order/PlaceNewOrderTrait.php:386-389),
        // minus the customer app's extra_packaging_amount > 0 opt-in step: POS has no such toggle,
        // so it applies automatically whenever the store has packaging active, matching the preview
        // in _cart.blade.php and stackfood's own unconditional-when-enabled behaviour.
        $extra_packaging_data   = json_decode($settings['extra_packaging_data'] ?? '', true) ?: [];
        $extra_packaging_amount = (
            !empty($extra_packaging_data)
            && ($extra_packaging_data[$store->module->module_type ?? ''] ?? null) == '1'
            && ($store->storeConfig?->extra_packaging_status == '1')
        ) ? (float) ($store->storeConfig?->extra_packaging_amount ?? 0) : 0.0;

        if ($extra_packaging_amount > 0) {
            $additionalCharges['tax_on_packaging_charge'] = $extra_packaging_amount;
        }
        return [$additionalCharges, $additional_charge, $extra_packaging_amount];
    }

    private function posVehicleForDistance($self_delivery_status, $distance_data)
    {
        $extra_charges = 0;
        $vehicle_id = null;

        if($self_delivery_status != 1){

            $data =  app(DmVehicleService::class)->vehicleForDistance($distance_data);

            $extra_charges = (float) (isset($data) ? $data->extra_charges  : 0);
            $vehicle_id = (isset($data) ? $data->id  : null);
        }
        return $vehicle_id;
    }

    private function newPosOrder($address, Request $request, $store, $vehicle_id)
    {
        $order = new Order();
        $order->distance = isset($address) ? $address['distance'] : 0;
        $order->payment_status = $request->type == 'wallet'?'paid':'unpaid';
        $order->order_status = $request->type == 'wallet'?'confirmed':'pending';
        $order->order_type = 'delivery';
        $order->is_pos = 1;
        $order->payment_method = $request->type;
        $order->store_id = $store->id;
        $order->module_id = $store->module_id;
        $order->user_id = $request->user_id;
        $order->dm_vehicle_id = $vehicle_id;
        $order->delivery_charge          = 0;
        $order->original_delivery_charge = 0;
        $order->delivery_address = isset($address)?json_encode($address):null;
        $order->checked = 1;
        $order->zone_id = $store->zone_id;
        $order->schedule_at = now();
        $order->created_at = now();
        $order->updated_at = now();
        $order->otp = rand(1000, 9999);
        return $order;
    }

    private function calculatePosDeliveryAndTax($store, $order, $address, $flash_sale_admin_discount_amount, $flash_sale_vendor_discount_amount, $order_details, $additionalCharges, $totalDiscount, $total_price)
    {
        // Undiscounted base+surge — a Pro customer's delivery-fee benefit is applied later,
        // after applySaverToOrder(), as the last step against whatever the charge has become by
        // then. See calculatePosDeliveryFee()'s own docblock for why: applying it here, before
        // Express/Slightly Delay's own adjustment, composed the two in the wrong order.
        $pos_delivery_calc = $this->calculatePosDeliveryFee(
            $store->id,
            $order->distance,
            $address['area_id'] ?? null,
            $address['zip_code_id'] ?? null,
        );
        $order->delivery_charge          = $pos_delivery_calc['original_delivery_charge'];
        $order->original_delivery_charge = $pos_delivery_calc['original_delivery_charge'];
        $order->surge_amount             = round((float) $pos_delivery_calc['surge_amount'], config('round_up_to_digit'));
        $pro_delivery_savings            = 0.0;

        $order->flash_admin_discount_amount = round($flash_sale_admin_discount_amount, config('round_up_to_digit'));
        $order->flash_store_discount_amount = round($flash_sale_vendor_discount_amount, config('round_up_to_digit'));
        $finalCalculatedTax =  app(OrderFinalTaxService::class)->calculate($order_details, $additionalCharges, $totalDiscount, $total_price, $store->id);

        $tax_amount = $finalCalculatedTax['tax_amount'];
        $tax_status = $finalCalculatedTax['tax_status'];
        $taxMap = $finalCalculatedTax['taxMap'];
        $orderTaxIds = data_get($finalCalculatedTax ,'taxData.orderTaxIds',[] );
        $taxType=  data_get($finalCalculatedTax ,'taxType');
        $order->tax_type = $taxType;

        $order->tax_status = $tax_status;
        return [$pro_delivery_savings, $tax_amount, $taxMap, $orderTaxIds];
    }
}
