<?php

namespace App\Http\Controllers\Vendor\Pos;

use App\Http\Controllers\Controller;
use App\Services\Item\ItemService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Item\VariationService;
use App\Services\Promotion\StoreDiscountResolver;
use App\Support\Vendor\StoreContext;
use App\Traits\Order\PlaceNewOrderTrait;
use App\Traits\Order\PosLookupTrait;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The POS cart: what is in it, and the session it lives in.
 *
 * Split out of the 1,278-line Vendor/POSController (Phase 3, doc section 41). Every effect of these
 * endpoints is a session write -- most of them answer a bare `[]` -- which is why the slice was
 * verified with a 55-step probe that snapshots the session cart after each call, not just the
 * response body.
 *
 * The bodies are the originals. In particular `addToCart`'s two branches repeat the same twenty
 * lines of line-building; that duplication is HEAD's and is left alone here, because converging
 * them is a behaviour decision rather than a split (doc section 35 records the same stance for the
 * 23 POS methods that differ between the vendor and admin panels).
 */
class CartController extends Controller
{
    use PlaceNewOrderTrait;
    use PosLookupTrait;

    public function addToCart(Request $request): JsonResponse
    {
        $product = $this->storeItem($request->id);

        if ($request->session()->has('cart') && $this->cartHasOtherStoreItems($request->session()->get('cart'))) {
            return response()->json([
                'data' => -1
            ]);
        }

        if($product->module->module_type == 'food' && $product->food_variations){
        $data = array();
        $data['id'] = $product->id;
        $str = '';
        $variations = [];
        $price = 0;
        $addon_price = 0;
        $variation_price=0;

        $product_variations = json_decode($product->food_variations, true);
        if ($request->variations && $product_variations && count($product_variations)) {
            foreach($request->variations  as $key=> $value ){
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
            $variation_price = app(VariationService::class)->selectedFoodVariationPrice($product_variations, $request->variations);
            $variations = $request->variations;
        }

        $data['variations'] = $variations;
        $data['variant'] = $str;

        $price = $product->price + $variation_price;
        $data['variation_price'] = $variation_price;

        $data['quantity'] = $request['quantity'];
        $data['price'] = $price;
        $data['name'] = $product->name;
        $data['discount'] = app(StoreDiscountResolver::class)->discountAmountFor($product, $price, StoreContext::store());
        $data['image'] = $product->image;
        $data['image_full_url'] = $product->image_full_url;
        $data['storage'] = $product->storage?->toArray();
        $data['add_ons'] = [];
        $data['add_on_qtys'] = [];
        $data['maximum_cart_quantity'] = $product->maximum_cart_quantity;

        if($request['addon_id'])
        {
            foreach($request['addon_id'] as $id)
            {
                $addon_price+= $request['addon-price'.$id]*$request['addon-quantity'.$id];
                $data['add_on_qtys'][]=$request['addon-quantity'.$id];
            }
            $data['add_ons'] = $request['addon_id'];
        }

        $data['addon_price'] = $addon_price;

        if ($request->session()->has('cart')) {
            $cart = $request->session()->get('cart', collect([]));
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
            $request->session()->put('cart', $cart);
        }
    }else{

        $data = array();
        $data['id'] = $product->id;
        $str = '';
        $variations = [];
        $price = 0;
        $addon_price = 0;


            $selected_item = $request->all();
            $stock= $this->get_stocks($product,$selected_item);
            if($product?->maximum_cart_quantity > 0){
            if(((isset($stock) && min($stock, $product?->maximum_cart_quantity) < $request->quantity )||  $product?->maximum_cart_quantity <  $request->quantity  ) ){
                    return response()->json([
                        'data' => 0
                    ]);
                }
            }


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
        if ($request->session()->has('cart') && !isset($request->cart_item_key)) {
            if (count($request->session()->get('cart')) > 0) {
                foreach ($request->session()->get('cart') as $key => $cartItem) {
                    if (is_array($cartItem) && $cartItem['id'] == $request['id'] && $cartItem['variant'] == $str) {
                        return response()->json([
                            'data' => 1
                        ]);
                    }
                }

            }
        }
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

        $data['quantity'] = $request['quantity'];
        $data['price'] = $price;
        $data['name'] = $product->name;
        $data['discount'] = app(StoreDiscountResolver::class)->discountAmountFor($product, $price, StoreContext::store());
        $data['image'] = $product->image;
        $data['image_full_url'] = $product->image_full_url;
        $data['storage'] = $product->storage?->toArray();
        $data['add_ons'] = [];
        $data['add_on_qtys'] = [];
        $data['maximum_cart_quantity'] = $product->maximum_cart_quantity;

        if($request['addon_id'])
        {
            foreach($request['addon_id'] as $id)
            {
                $addon_price+= $request['addon-price'.$id]*$request['addon-quantity'.$id];
                $data['add_on_qtys'][]=$request['addon-quantity'.$id];
            }
            $data['add_ons'] = $request['addon_id'];
        }

        $data['addon_price'] = $addon_price;

        if ($request->session()->has('cart')) {
            $cart = $request->session()->get('cart', collect([]));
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
            $request->session()->put('cart', $cart);
        }
    }

        $this->setPosCalculatedTax($product->store);
        return response()->json([
            'data' => $data
        ]);
    }

    /**
     * The cart partial on its own, for the ajax refresh.
     *
     * It is passed no data: PosCartSummary is wired through a view composer precisely because this
     * path and pos/index.blade.php both render the partial and must agree.
     */
    public function cartItems(): View
    {
        return view('vendor-views.pos._cart');
    }

    public function removeFromCart(Request $request): JsonResponse
    {
        if ($request->session()->has('cart')) {
            $cart = $request->session()->get('cart', collect([]));
            $item_id = $cart[$request->key]['id'];
            $cart->forget($request->key);
            $request->session()->put('cart', $cart);
        }

        $product = app(PharmacyStoreItemService::class)->withStoreListing(app(ItemService::class)->findAnyStore($item_id, ['store']), StoreContext::id());
        if ($product && $product->store) {
            $this->setPosCalculatedTax($product->store);
        }

        return response()->json([],200);
    }

    public function updateQuantity(Request $request): JsonResponse
    {
        $cart = $request->session()->get('cart', collect([]));
        $cart = $cart->map(function ($object, $key) use ($request) {
            if ($key == $request->key) {
                $object['quantity'] = $request->quantity;
            }
            return $object;
        });

        $request->session()->put('cart', $cart);

        try {
            $product_id = $cart[$request->key]['id'];
            $product = app(PharmacyStoreItemService::class)->withStoreListing(app(ItemService::class)->findAnyStore($product_id, ['store']), StoreContext::id());
            if ($product && $product->store) {
                $this->setPosCalculatedTax($product->store);
            }
        } catch (\Exception $e) {
            \Log::error('Failed to recalculate tax after quantity update: ' . $e->getMessage());
        }

        return response()->json([],200);
    }

    public function emptyCart(Request $request): JsonResponse
    {
        session()->forget([
            'cart',
            'tax_amount',
            'tax_included',
            'tax_include',
            'extra_discount_amount',
            'extra_discount_type',
            'extra_discount',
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
        return response()->json([],200);
    }

    public function updateDiscount(Request $request): RedirectResponse
    {
        $subtotal = 0;
        $addon_price = 0;
        $discount_on_product = 0;

        $cart = session()->get('cart', []);

        foreach ($cart as $cartItem) {

            if (is_array($cartItem)) {

                $subtotal += $cartItem['price'] * $cartItem['quantity'];
                $addon_price += $cartItem['addon_price'] ?? 0;
                $discount_on_product += ($cartItem['discount'] ?? 0) * $cartItem['quantity'];
            }
        }

        $total = ($subtotal + $addon_price) - $discount_on_product;

        $delivery_fee = session()->get('address')['delivery_fee'] ?? 0;
        $total += $delivery_fee;

        $tax_amount = session()->get('tax_amount') ?? 0;
        $tax_included = session()->get('tax_included') ?? 0;

        if ($tax_included != 1) {
            $total += $tax_amount;
        }

        if($total < $request->discount){
            Toastr::error(translate('The extra discount cannot exceed the total payable amount'));
            return back();
        }
        $this->updateExtraDiscount($request->type,$request->discount);
        $this->setPosCalculatedTax(StoreContext::store());
        return back();
    }

    public function updatePaid(Request $request): RedirectResponse
    {
        $cart = $request->session()->get('cart', collect([]));
        $cart['paid'] = $request->paid;
        $request->session()->put('cart', $cart);
        return back();
    }
}
