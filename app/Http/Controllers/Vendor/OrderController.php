<?php

namespace App\Http\Controllers\Vendor;

use App\Services\Promotion\ItemDiscountService;
use App\Services\Store\StoreService;
use App\Services\System\BusinessSettingService;
use App\Services\System\CurrencyService;
use App\Services\Vendor\PanelStoreService;
use App\Services\Zone\ZoneService;
use App\Support\Storage\FileStorage;
use App\Support\Settings\BusinessRules;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Order\EtaService;
use App\Traits\Item\ItemStockTrait;
use App\Models\Order;
use App\Services\Order\RepeatOrderService;
use App\Http\Requests\Panel\Vendor\Order\RepeatRescheduleRequest;
use App\Models\OrderDetail;
use App\Models\Store;
use App\Exports\OrderExport;
use App\Scopes\StoreScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Traits\Order\PlaceNewOrderTrait;
use App\Services\Promotion\BogoOrderService;
use App\Services\Promotion\BundleOrderService;
use Brian2694\Toastr\Facades\Toastr;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Order\OrderService;
use App\Services\Vendor\VendorLayoutService;


class OrderController extends Controller
{
    use ItemStockTrait;

    use PlaceNewOrderTrait;
    use \App\Traits\Order\OrderFromCartTrait;

    /** Orders materialised at a time while streaming an export. */
    private const EXPORT_CHUNK = 250;
    public function list($status)
    {
        $orders = app(OrderService::class);
        $orders->markVendorPanelOrdersChecked();

        $paged = $orders->vendorPanelList($status, request()?->search, [
            'per_page' => config('default_pagination'),
            'page' => request()->input('page', 1),
        ]);

        // The list reaches $order->store (Order::getIsEditableAttribute() does
        // isset($this->store)) and $order->store->storeConfig. Share the instance the auth
        // user already holds so both resolve without a second hydration.
        if ($auth_store = app(PanelStoreService::class)->storeData()) {
            $auth_store->loadMissing('storeConfig');
            $paged->getCollection()->each(function ($order) use ($auth_store) {
                $order->setRelation('store', $auth_store);
            });
        }

        $can_vendor_edit_order = app(BusinessSettingService::class)->value('can_vendor_edit_order', false) ?? 0;
        $canEditOrder = (bool) $can_vendor_edit_order && (app(PanelStoreService::class)->storeData()?->storeConfig?->can_edit_order ?? false);

        return view('vendor-views.order.list', [
            'orders' => $paged,
            'status' => $status,
            'canEditOrder' => $canEditOrder,
        ]);
    }


    public function export_orders($file_type, $status, $type, Request $request)
    {
        $orders = app(OrderService::class);
        $orders->markVendorPanelOrdersChecked();

        $query = $orders->vendorPanelExportQuery($status, request()?->search);
        $auth_store = app(PanelStoreService::class)->storeData();

        $data = [
            'orders' => $orders->vendorPanelExportRows($query, $auth_store, self::EXPORT_CHUNK),
            'orders_count' => (clone $query)->count(),
            'type' => $type,
            'status' => $status,
            'order_status' => isset($request->orderStatus) ? implode(', ', $request->orderStatus) : null,
            'search' => $request->search ?? null,
            'from' => $request->from_date ?? null,
            'to' => $request->to_date ?? null,
            'zones' => isset($request->zone) ? app(ZoneService::class)->getNamesByIds($request->zone) : null,
            'stores' => isset($request->vendor) ? app(StoreService::class)->getNamesByIds(app(PanelStoreService::class)->storeId()) : null,
        ];

        if ($file_type == 'excel') {
            return Excel::download(new OrderExport($data), 'Orders.xlsx');
        } elseif ($file_type == 'csv') {
            return Excel::download(new OrderExport($data), 'Orders.csv');
        }
    }



    public function repeatInvoice($id)
    {
        $order = app(RepeatOrderService::class)->findRepeatForStore($id, app(PanelStoreService::class)->storeId());

        if (! $order) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        return view('repeat-order.invoice', app(RepeatOrderService::class)->viewData($order) + [
            'layout' => 'layouts.vendor.app',
            'routes' => ['repeat' => 'vendor.order.repeat'],
        ]);
    }

    public function repeatDetails(Request $request, $id)
    {
        $order = app(RepeatOrderService::class)->findRepeatForStore($id, app(PanelStoreService::class)->storeId());

        if (! $order) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        return view('repeat-order.view', app(RepeatOrderService::class)->viewData($order, BusinessRules::canceledByStore() ? RepeatOrderService::STORE_CANCELABLE : []) + [
            'layout' => 'layouts.vendor.app',
            'tab' => $request->query('tab') === 'log' ? 'log' : 'details',
            'routes' => [
                'repeat' => 'vendor.order.repeat',
                'cancel' => 'vendor.order.repeat-cancel',
                'reschedule' => 'vendor.order.repeat-reschedule',
                'details' => 'vendor.order.details',
                'invoice' => 'vendor.order.generate-invoice',
                'status' => 'vendor.order.status',
                'list' => 'vendor.order.list',
                'repeatInvoice' => 'vendor.order.repeat-invoice',
            ],
        ]);
    }

    public function cancelRepeat(Request $request, $id)
    {
        $request->validate(['reason' => 'required|string|max:255']);
        $order = app(RepeatOrderService::class)->findRepeatForStore($id, app(PanelStoreService::class)->storeId());

        if (! $order) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        if (! BusinessRules::canceledByStore()) {
            Toastr::warning(translate('messages.You can not cancel a order'));

            return back();
        }

        $repeatOrderService = app(RepeatOrderService::class);
        $series = $repeatOrderService->series($order->repeatRootId());

        if ($reason = $repeatOrderService->cancelBlockReason($series, RepeatOrderService::STORE_CANCELABLE)) {
            Toastr::warning($reason);

            return back();
        }

        $repeatOrderService->cancelSeries($series, canceledBy: 'store', reason: $request->input('reason'), statuses: RepeatOrderService::STORE_CANCELABLE);
        Toastr::success(translate('messages.Repeat order canceled'));

        return back();
    }

    public function rescheduleRepeat(RepeatRescheduleRequest $request, $id)
    {
        $order = app(RepeatOrderService::class)->findRepeatForStore($id, app(PanelStoreService::class)->storeId());

        if (! $order?->parent_order_id) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $error = app(RepeatOrderService::class)->reschedule($order, RepeatOrderService::parseScheduleInput($request->input('schedule_at')), 'store');
        $error ? Toastr::warning($error) : Toastr::success(translate('messages.Order rescheduled'));

        return back();
    }

    public function details(Request $request,$id)
    {
        if (app(OrderService::class)->isRepeatContainer($id)) {
            return redirect()->route('vendor.order.repeat', ['id' => $id]);
        }

        $orders = app(OrderService::class);
        $order = $orders->findForVendorPanelDetails($id);

        // 'store' => with('storeConfig') was removed from the eager loads above: the row is
        // already constrained to store_id = get_store_id(), so it only produced a second
        // Store instance for a row this request holds. That cost the translate/storage
        // scopes twice, and — because the view reaches $order->store->module while the
        // layout reads get_store_data()->module_type — the Module hydration twice as well.
        if ($order && $auth_store = app(PanelStoreService::class)->storeData()) {
            $auth_store->loadMissing('storeConfig');
            $order->setRelation('store', $auth_store);
        }

        if (isset($order)) {
            $reasons = $orders->vendorPanelCancelReasons();

            [$editing, $cart] = $this->editCartInSession($request, $order);

            $can_vendor_edit_order = app(BusinessSettingService::class)->value('can_vendor_edit_order', false) ?? 0;
            $canEditOrder = (bool) $can_vendor_edit_order
                && ($order->store?->storeConfig?->can_edit_order ?? false);

            // order-view.blade.php ran three ->payments()->where(...) builder calls of its
            // own — exists(), get() and sum() — on top of the eager-loaded relation.
            // pull() mutates the session; the blade was doing that mid-render.
            $open_edit_offcanvas = $editing && $request->session()->pull('open_edit_offcanvas') ? 1 : 0;

            $tax_included = app(BusinessSettingService::class)->value('tax_included', false) ?? 0;
            $order_delivery_verification = (bool) app(BusinessSettingService::class)->value('order_delivery_verification', false);

            $has_unpaid_payment = $order->payments->where('payment_status', 'unpaid')->isNotEmpty();
            $paid_payments = $order->payments->where('payment_status', 'paid');
            $paid_payments_amount = $paid_payments->sum('amount');

            // Null for a take-away or parcel order, a finished one, or a (zone, module) with no
            // live ETA configuration — the view then omits the row (§11.2).
            $eta = app(EtaService::class)->forOrder($order);
            $etaWindow = app(EtaService::class)->panelWindow($eta);

            app(PrescriptionOfferService::class)->labelOrderLines($order->details);
            $prescriptionFiles = app(OrderService::class)->attachmentFiles($order);

            return view('vendor-views.order.order-view', compact('order' ,'reasons', 'editing', 'cart', 'canEditOrder', 'has_unpaid_payment', 'paid_payments', 'paid_payments_amount', 'tax_included', 'order_delivery_verification', 'open_edit_offcanvas', 'eta', 'etaWindow', 'prescriptionFiles') + ['repeatLocked' => $order->hasOpenEarlierRepeat()]);
        } else {
            Toastr::info('No more orders!');
            return back();
        }
    }

    /** The edit cart held in the session for this order; returns [is editing, the cart]. A cart left over from another order is dropped. */
    private function editCartInSession(Request $request, $order): array
    {
        $editing = false;
        $cart = collect([]);
        if ($request->session()->has('order_cart')) {
            $sessionCart = session()->get('order_cart');
            if (count($sessionCart) > 0 && $sessionCart[0]->order_id == $order->id) {
                $editing = true;
                $cart = $this->primeEditCartRelations($sessionCart);
            } else {
                session()->forget('order_cart');
            }
        }

        return [$editing, $cart];
    }

    public function status(Request $request)
    {
        $request->validate([
            'id' => 'required',
            'order_status' => 'required|in:confirmed,processing,handover,delivered,canceled',
            'reason' =>'required_if:order_status,canceled',
        ],[
            'id.required' => 'Order id is required!'
        ]);

        if (app(OrderService::class)->isRepeatContainer($request->id)) {
            $error = match (true) {
                ! app(RepeatOrderService::class)->findRepeatForStore($request->id, app(PanelStoreService::class)->storeId()) => translate('No data found'),
                $request->order_status === 'canceled' && ! BusinessRules::canceledByStore() => translate('messages.You can not cancel a order'),
                default => app(RepeatOrderService::class)->updateParentStatus((int) $request->id, $request->order_status, 'store', $request->reason, RepeatOrderService::STORE_CANCELABLE),
            };
            $error ? Toastr::warning($error) : Toastr::success(translate('messages.Status updated successfully'));

            return back();
        }

        $result = app(OrderService::class)->vendorPanelUpdateStatus($request);

        // The service answers with the type the original Toastr call used; only these two occur.
        match ($result['type']) {
            'success' => Toastr::success($result['message']),
            default => Toastr::warning($result['message']),
        };

        return back();
    }


    public function generate_invoice($id)
    {
        $order = app(OrderService::class)->findForVendorPanelOrFail($id);

        // The invoice view reaches $order->store; the row is constrained to this store, so
        // share the hydrated instance rather than lazy-load a second one.
        if ($order && $auth_store = app(PanelStoreService::class)->storeData()) {
            $order->setRelation('store', $auth_store);
        }

        return view('vendor-views.order.invoice', compact('order'));
    }

    public function invoice_sheet($id)
    {
        $order = app(OrderService::class)->findForVendorPanelOrFail($id);

        if ($auth_store = app(PanelStoreService::class)->storeData()) {
            $order->setRelation('store', $auth_store);
        }

        $site_direction = app(VendorLayoutService::class)->siteDirection();

        return view('admin-views.order.invoice-sheet', compact('order', 'site_direction'));
    }

    public function add_payment_ref_code(Request $request, $id)
    {
        app(OrderService::class)->setVendorPanelPaymentRef($id, $request['transaction_reference']);

        Toastr::success('Payment reference code is added!');
        return back();
    }


    public function add_order_proof(Request $request, $id)
    {
        $order = app(OrderService::class)->findForVendorPanelOrFail($id);
        $img_names = $order->order_proof?json_decode($order->order_proof):[];
        $images = [];
        // `count(null)` is a TypeError in PHP 8, and with no file posted that is what this was:
        // a 500 before the `required|array` rule below could refuse it, since that rule only runs
        // when the order has no proof yet. Casting keeps the count and lets validation answer.
        $total_file = count((array) $request->order_proof) + count($img_names);
        if(!$img_names){
            $request->validate([
                'order_proof' => 'required|array|max:5',
            ]);
        }

        if ($total_file>5) {
            Toastr::error(translate('messages.Maximum photos') . ': 5');
            return back();
        }

        if (!empty($request->file('order_proof'))) {
            foreach ($request->order_proof as $img) {
                $image_name = FileStorage::upload('order/', $img);
                array_push($img_names, ['img'=>$image_name, 'storage'=> FileStorage::getDisk()]);
            }
            $images = $img_names;
        }

        if(count($images)>0){
            $order->order_proof = json_encode($images);
        }
        $order->save();

        Toastr::success(translate('messages.Order proof added'));
        return back();
    }


    public function remove_proof_image(Request $request)
    {
        $orders = app(OrderService::class);
        $order = $orders->findForVendorPanelOrFail($request['id']);
        $array = [];
        $proof = isset($order->order_proof) ? json_decode($order->order_proof, true) : [];
        if (count($proof) < 2) {
            Toastr::warning(translate('You cannot delete all images!'));
            return back();
        }

        // The name comes from the query string: only one of this order's own proofs may be
        // deleted, or any file under order/ could be.
        $ownProofs = array_map(fn ($image) => is_array($image) ? ($image['img'] ?? null) : $image, $proof);
        abort_unless(in_array($request['name'], $ownProofs, true), 404);

        FileStorage::delete('order/' , $request['name']);

        foreach ($proof as $image) {
            if ((is_array($image) ? ($image['img'] ?? null) : $image) !== $request['name']) {
                array_push($array, $image);
            }
        }
        $orders->setVendorPanelOrderProof($order->id, $array);
        Toastr::success(translate('Deleted successfully'));
        return back();
    }

    /**
     * This vendor's own store listing only, for the vendor panel.
     *
     * The hook `OrderFromCartTrait::add_to_cart()` calls where its own `if/else` used to be
     * (doc section 119). Body unchanged, including the pharmacy listing wrapper and
     * `activeOnly: false` -- an order being edited may hold a line whose item is now inactive.
     */
    protected function resolveCartProduct(Request $request)
    {
        if ($request->item_type == 'item') {
            return app(PharmacyStoreItemService::class)->withStoreListing($this->editItemQuery(app(PanelStoreService::class)->storeId(), activeOnly: false)->find($request->id), app(PanelStoreService::class)->storeId());
        }

        return app(OrderService::class)->findVendorPanelCartCampaign($request->id);
    }


    public function update_cart_quantity(Request $request)
    {
        $cart = $request->session()->get('order_cart', collect([]));
        $key = $request->key;

        if (!isset($cart[$key])) {
            return $this->editCartError('not_found', translate('messages.Cart item not found'));
        }

        $newQty = max(1, (int) $request->quantity);
        $cartItem = $cart[$key];
        $itemId = $cartItem['item_id'] ?? null;
        $isPreexisting = isset($cartItem->id);

        // For a bundle line the posted figure is a number of BUNDLES, not of that one item: the
        // group's members move together or the offer stops being assemblable. What a bundle may
        // total is the offer's own rule, checked against the enrolment when the edit is saved.
        foreach (['bogo_group_id' => BogoOrderService::class, 'bundle_group_id' => BundleOrderService::class] as $field => $service) {
            if ($groupId = data_get($cartItem, $field)) {
                $cart = app($service)->scaleEditorBundle($cart, $groupId, $newQty);
                $request->session()->put('order_cart', $cart);

                $this->refreshEditTax($itemId, $cartItem);

                return response()->json(['data' => 0, 'quantity' => $newQty]);
            }
        }

        if ($isPreexisting) {
            $cart[$key]['quantity'] = $newQty;
            $request->session()->put('order_cart', $cart);
            $this->refreshEditTax($itemId, $cartItem);
            return response()->json(['data' => 0, 'quantity' => $newQty]);
        }

        if (!$itemId) {
            return $this->editCartError('not_found', translate('messages.Cart item not found'));
        }

        $product = $this->editItem(app(OrderService::class)->findVendorPanelCartItemWithModule($itemId), $cartItem['order_id'] ?? null);
        if (!$product || !$product->module) {
            return $this->editCartError('not_found', translate('No data found'));
        }

        if ($refusal = $this->editQuantityRefusal($product, $cartItem, $newQty)) {
            return $refusal;
        }

        $cart[$key]['quantity'] = $newQty;
        $request->session()->put('order_cart', $cart);

        if ($product->store) {
            $this->setOrderEditCalculatedTax(store: $product->store, order_id: $cartItem['order_id'] ?? null);
        }

        return response()->json(['data' => 0, 'quantity' => $newQty]);
    }

    private function editCartError(string $data, string $message): JsonResponse
    {
        return response()->json(['data' => $data, 'message' => $message]);
    }

    /** Reworks the edit tax for the item's store (nothing when the item or its store is gone). */
    private function refreshEditTax($itemId, $cartItem): void
    {
        $product = $this->editItem(app(OrderService::class)->findVendorPanelCartItemWithStore($itemId), $cartItem['order_id'] ?? null);
        if ($product && $product->store) {
            $this->setOrderEditCalculatedTax(store: $product->store, order_id: $cartItem['order_id'] ?? null);
        }
    }

    /** The stock and per-order limit checks for a new quantity; the JSON reply to stop with, or null. */
    private function editQuantityRefusal($product, $cartItem, int $newQty): ?JsonResponse
    {
        $moduleType = $product->module->module_type;
        $moduleHasStock = (bool) data_get(config('module.' . $moduleType), 'stock', false);

        if ($moduleHasStock) {
            $variation = is_string($cartItem['variation']) ? (json_decode($cartItem['variation'], true) ?: []) : (is_array($cartItem['variation'] ?? null) ? $cartItem['variation'] : []);
            $variantType = $variation[0]['type'] ?? null;
            $availableStock = (int) ($product->stock ?? 0);
            if ($variantType) {
                $matrix = $product->variations ? (json_decode($product->variations, true) ?: []) : [];
                foreach ($matrix as $v) {
                    if (isset($v['type']) && $v['type'] === $variantType) {
                        $availableStock = (int) ($v['stock'] ?? 0);
                        break;
                    }
                }
            }

            if ($newQty > $availableStock) {
                return $this->editCartError('stock_error', translate('messages.Requested quantity exceeds stock'));
            }
        }

        if ($product->maximum_cart_quantity && $newQty > $product->maximum_cart_quantity) {
            return $this->editCartError('stock_error', translate('messages.Maximum cart quantity limit over'));
        }

        return null;
    }

    public function remove_from_cart(Request $request)
    {
        $cart = $request->session()->get('order_cart', collect([]));

        // The same guard update_cart_quantity already carries. Without it, no session cart or a
        // key that is not in it dereferenced nothing and answered a 500 instead of this.
        if (! isset($cart[$request->key])) {
            return response()->json([
                'data' => 'not_found',
                'message' => translate('messages.Cart item not found'),
            ]);
        }

        $item_id = $cart[$request->key]['item_id'];

        // Half a bundle is not a thing the offer can express, so removing one member removes the
        // group. Marked rather than unset, which is how this editor has always dropped a line.
        $groupField = data_get($cart[$request->key], 'bogo_group_id') ? 'bogo_group_id' : 'bundle_group_id';
        $groupId = data_get($cart[$request->key], $groupField);

        if ($groupId) {
            foreach ($cart as $row) {
                if (data_get($row, $groupField) === $groupId) {
                    $row->status = false;
                }
            }
        } else {
            $cart[$request->key]->status = false;
        }

        $request->session()->put('order_cart', $cart);

        $product = $this->editItem(app(OrderService::class)->findVendorPanelCartItemWithStore($item_id), $request->order_id);
        if ($product && $product->store) {
            $this->setOrderEditCalculatedTax(store: $product->store, order_id: $request->order_id);
        }
        return response()->json([], 200);
    }

    public function edit(Request $request, Order $order)
    {
        // 'store' dropped from the eager loads — the row is constrained to
        // store_id = get_store_id() below, so it only re-hydrated a Store this request holds.
        $order = app(OrderService::class)->findForVendorPanelEdit($order->id);

        if (! $order) {
            Toastr::error(translate('No data found'));

            return back();
        }

        if ($order && $auth_store = app(PanelStoreService::class)->storeData()) {
            $order->setRelation('store', $auth_store);
        }

        if (!$order) {
            Toastr::error(translate('No data found'));
            return back();
        }

        if ($request->cancle) {
            if ($request->session()->has(['order_cart'])) {
                session()->forget(['order_cart']);
            }
            return back();
        }

        $cart = $this->editorCart($order);

        if ($cart->isEmpty()) {
            Toastr::error(translate('messages.Cart is empty'));
            return back();
        }

        $this->openEditSession($request, $order, $cart);

        return back();
    }

    /** The order's lines as an edit cart, with the bundle figures stamped once. */
    private function editorCart($order)
    {
        $cart = collect([]);
        foreach ($order->details as $details) {
            unset($details['item_details']);
            $details['status'] = true;
            $cart->push($details);
        }

        // Worked out once, here: how many bundles each group holds and what one bundle's worth of
        // each line is. The quantity control scales against these, and re-deriving them after the
        // first change would read line quantities that no longer match the enrolment.
        $cart = app(BogoOrderService::class)->stampEditorBundles($cart, (int) $order->store_id);
        $cart = app(BundleOrderService::class)->stampEditorBundles($cart);

        return $cart;
    }

    /** Puts the edit cart in the session and opens the edit panel, unless this order's cart is already there. */
    private function openEditSession(Request $request, $order, $cart): void
    {
        if ($request->session()->has('order_cart')) {
            $existing = session()->get('order_cart');
            if (count($existing) > 0 && $existing[0]->order_id == $order->id) {
                session()->put('open_edit_offcanvas', true);
            } else {
                session()->forget('order_cart');
                $request->session()->put('order_cart', $cart);
                $request->session()->put('open_edit_offcanvas', true);
                $this->setOrderEditCalculatedTax(store: $order->store, order_id: $order->id);
            }
        } else {
            $request->session()->put('order_cart', $cart);
            $request->session()->put('open_edit_offcanvas', true);
            $this->setOrderEditCalculatedTax(store: $order->store, order_id: $order->id);
        }
    }

    public function update(Request $request, Order $order)
    {
        $order = app(OrderService::class)->findForVendorPanelCommit($order->id);

        return $this->updateOrderFromCartRequest($request, $order, 'vendor');
    }

    public function quick_view(Request $request)
    {
        $product = app(PharmacyStoreItemService::class)->withStoreListing(
            $this->editItemQuery(app(PanelStoreService::class)->storeId(), activeOnly: false)->findOrFail($request->product_id),
            app(PanelStoreService::class)->storeId()
        );
        $item_type = 'item';
        $order_id = $request->order_id;
        $panel = 'vendor';

        return response()->json([
            'success' => 1,
            'view' => view('admin-views.order.partials._quick-view', compact('product', 'order_id', 'item_type', 'panel'))->render(),
        ]);
    }

    public function quick_view_cart_item(Request $request)
    {
        $cart_item = data_get(session('order_cart'), $request->key);

        if (!$cart_item) {
            abort(404);
        }

        $order_id = $request->order_id;
        $item_key = $request->key;
        $product = $cart_item->item ? $this->editItem(app(OrderService::class)->findVendorPanelCartItemWithStore($cart_item->item->id), $order_id) : $cart_item->campaign;
        $item_type = $cart_item->item ? 'item' : 'campaign';
        $panel = 'vendor';

        return response()->json([
            'success' => 1,
            'view' => view('admin-views.order.partials._quick-view-cart-item', compact('order_id', 'product', 'cart_item', 'item_key', 'item_type', 'panel'))->render(),
        ]);
    }

    public function cart_list(Request $request)
    {
        $order = app(OrderService::class)->findForVendorPanelCartList($request->order_id);
        if (!$order) {
            return response()->json(['view' => '', 'count' => 0]);
        }

        $editing = false;
        $cart = collect([]);
        if ($request->session()->has('order_cart')) {
            $sessionCart = session()->get('order_cart');
            if (count($sessionCart) > 0 && $sessionCart[0]->order_id == $order->id) {
                $editing = true;
                $cart = $this->primeEditCartRelations($sessionCart);
            }
        }

        return response()->json([
            'view' => view('admin-views.order.partials._edit_cart_list', compact('order', 'editing', 'cart'))->render(),
            'count' => $editing ? $cart->count() : $order->details->count(),
        ]);
    }

    public function search_items(Request $request)
    {
        $storeId = app(PanelStoreService::class)->storeId();
        if ($request->store_id && (int) $request->store_id !== (int) $storeId) {
            return response()->json(['items' => []]);
        }

        $products = app(OrderService::class)->searchVendorPanelEditorItems(
            $this->editItemQuery($storeId)->withStorage(),
            $request->keyword
        );
        app(PharmacyStoreItemService::class)->withStoreListings($products, (int) $storeId);

        if ($auth_store = app(PanelStoreService::class)->storeData()) {
            $auth_store->loadMissing(['storeConfig', 'module']);
            $products->each(function ($p) use ($auth_store) {
                $p->setRelation('store', $auth_store);
                $p->setRelation('module', $auth_store->module);
            });
        }

        $items = $products->map(function ($p) {
            $hasVariations = false;
            if ($p->module && $p->module->module_type == 'food') {
                $foodVars = $p->food_variations ? json_decode($p->food_variations, true) : [];
                $hasVariations = is_array($foodVars) && count($foodVars) > 0;
            } else {
                $choiceOpts = $p->choice_options ? json_decode($p->choice_options, true) : [];
                $hasVariations = is_array($choiceOpts) && count($choiceOpts) > 0;
            }
            $addons = $p->add_ons ? json_decode($p->add_ons, true) : [];
            $hasAddons = is_array($addons) && count($addons) > 0 && !empty($addons[0]);

            $isFood = $p->module && $p->module->module_type == 'food';
            $moduleType = $p->module?->module_type;
            $tracksStock = $moduleType ? (bool) data_get(config('module.' . $moduleType), 'stock', false) : false;
            $stock = $tracksStock ? (int) $p->stock : null;
            $availableTime = ($isFood && $p->available_time_starts && $p->available_time_ends)
                ? date(config('timeformat') ?? 'H:i', strtotime($p->available_time_starts)) . ' - ' . date(config('timeformat') ?? 'H:i', strtotime($p->available_time_ends))
                : null;
            $isAvailable = $isFood ? $p->is_available_now : true;
            if ($tracksStock && $stock <= 0) {
                $isAvailable = false;
            }
            $showVeg = $isFood && BusinessRules::vegNonVegEnabled() && (bool) data_get(config('module.' . $moduleType), 'veg_non_veg', false);
            $showHalal = $p->is_halal == 1
                && (bool) data_get(config('module.' . $moduleType), 'halal', false)
                && (bool) ($p->store?->storeConfig?->halal_tag_status ?? 0);

            return [
                'id'              => $p->id,
                'name'            => $p->name,
                'image'           => $p->image_full_url,
                'formatted_price' => app(CurrencyService::class)->format($p->price - app(ItemDiscountService::class)->productDiscount($p, $p->price, $p->store)['discount_amount']),
                'original_price'  => $p->discount > 0 ? app(CurrencyService::class)->format($p->price) : null,
                'has_variations'  => $hasVariations,
                'has_addons'      => $hasAddons,
                'is_available'    => $isAvailable,
                'available_time'  => $availableTime,
                'veg'             => $showVeg ? (int) $p->veg : null,
                'is_halal'        => $showHalal,
                'tracks_stock'    => $tracksStock,
                'stock'           => $stock,
            ];
        });

        return response()->json(['items' => $items]);
    }

}
