<?php

namespace App\Http\Controllers\Admin;

use App\Services\DeliveryMan\DeliverymanLoyaltyPointHistoryService;
use App\Services\Item\VariationService;
use App\Services\Order\DeliveryVerificationOtpService;
use App\Services\Promotion\ItemDiscountService;
use App\Services\Store\StoreOrderQuotaService;
use App\Services\System\CurrencyService;
use App\Services\System\TranslationService;
use App\Support\Storage\FileStorage;
use App\Support\Cache\ApiCache;
use App\Events\Order\OrderSwitchedToCashOnDelivery;
use App\Support\Settings\BusinessRules;
use App\Rules\PhoneNumber;
use App\Traits\Item\ItemStockTrait;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Payment\WalletTransactionService;
use App\Models\Order;
use App\Services\Order\RepeatOrderService;
use App\Http\Requests\Panel\Admin\Order\RepeatRescheduleRequest;
use App\Models\Refund;
use App\Scopes\ZoneScope;
use App\Scopes\StoreScope;
use App\Services\Item\PharmacyStoreItemService;
use App\Models\OrderDetail;
use App\Exports\OrderExport;
use App\Models\ItemCampaign;
use App\Models\RefundReason;
use App\Services\Order\EtaService;
use App\Traits\Order\PlaceNewOrderTrait;
use App\Services\Promotion\BogoOrderService;
use App\Services\Promotion\BundleOrderService;
use App\Traits\Report\ExportRowStreamTrait;
use App\Traits\Api\OrderListTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\Store\StoreService;
use App\Services\Zone\ZoneService;
use App\Services\System\BusinessSettingService;
use App\Services\Order\RefundService;
use App\Services\Parcel\ParcelCancellationReasonService;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\Item\CategoryService;
use App\Services\Item\ItemService;
use App\Services\Marketing\ItemCampaignService;
use App\Services\Order\RefundReasonService;
use Brian2694\Toastr\Facades\Toastr;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\StoreOrderlistExport;
use Illuminate\Support\Facades\Config;
use App\Services\Order\OrderPaymentService;
use App\Services\Order\AdminOrderStatusService;
use App\Services\Order\OrderTransactionService;
use App\Services\Parcel\ParcelCancellationService;
use App\Events\Order\DeliveryManAssignedToOrder;
use App\Events\Order\OrderOfflinePaymentReviewed;
use App\Events\Order\OrderRefundRequestReviewed;
use App\Events\Order\OrderStatusChanged;
use App\Events\Order\ParcelDeliveryChargeRefunded;
use App\Services\Order\OrderService;

class OrderController extends Controller
{
    use ItemStockTrait;

    use PlaceNewOrderTrait;
    use \App\Traits\Order\OrderFromCartTrait;
    use OrderListTrait;
    use ExportRowStreamTrait;

    private function resolveOrderFilters(Request $request): array
    {
        if (session()->has('zone_filter') == false) {
            session()->put('zone_filter', 0);
        }

        app(OrderService::class)->markAllSeen();

        return [
            explode(' ', $request['search'] ?? ''),
            $request->query('module_id', null),
            session()->has('order_filter') ? json_decode(session('order_filter')) : $request,
        ];
    }

    private function filteredOrderQuery($filters, array $key, $module_id, string $status, string $type = 'order')
    {
        return app(OrderService::class)->adminFilteredQuery($filters, $key, $module_id, $status, $type);

        return $this->applyOrderStatusFilters($query, $status)
            ->when(isset($filters->vendor), function ($query) use ($filters) {
                return $query->whereHas('store', function ($query) use ($filters) {
                    return $query->whereIn('id', (array) $filters->vendor);
                });
            })
            ->when(isset($filters->orderStatus) && $status == 'all', function ($query) use ($filters) {
                return $query->whereIn('order_status', $filters->orderStatus);
            })
            ->when(isset($filters->scheduled) && $status == 'all', function ($query) {
                return $query->scheduled();
            })
            ->when(isset($filters->order_type) && $type == 'order', function ($query) use ($filters) {
                return $query->where('order_type', $filters->order_type);
            })
            ->when(isset($filters->repeat_order) && $type == 'order' && Config::get('module.current_module_type') === 'pharmacy', fn ($query) => $query->whereNotNull('repeat_type'))
            ->when(isset($filters->from_date) && isset($filters->to_date) && $filters->from_date != null && $filters->to_date != null, function ($query) use ($filters) {
                return $query->whereBetween('created_at', [$filters->from_date . " 00:00:00", $filters->to_date . " 23:59:59"]);
            })
            ->when(array_filter($key), function ($query) use ($key) {
                return $this->applyOrderKeywordSearch($query, $key);
            })
            ->when($type == 'order', function ($query) {
                return $query->StoreOrder();
            })
            ->when($type == 'parcel', function ($query) {
                return $query->ParcelOrder();
            })
            ->module(Config::get('module.current_module_id'))
            ->orderBy('schedule_at', 'desc');
    }

    public function list($status, Request $request)
    {
        [$key, $module_id, $filters] = $this->resolveOrderFilters($request);

        $query = $this->filteredOrderQuery(filters: $filters, key: $key, module_id: $module_id, status: $status)
            ->when(! in_array($status, Order::REPEAT_REFUND_STATUSES, true), fn ($query) => $query->seriesCurrent());

        // The pager's total counts every matching order in the module -- a full-table pass
        // (3.6s on 2.5M orders) that no index can shortcut. The rows stay live; only the total
        // may be up to a minute old. Keyed on the exact SQL, so filters, status and zone scope
        // each get their own count.
        $total = ApiCache::remember('admin_order_list_total', ['sql' => $query->toRawSql()], fn (): int => $query->toBase()->getCountForPagination());

        $orders = $query
            ->with([
                'customer',
                'store',
                'delivery_man',
            ])
            ->withSum('details as items_count', 'quantity')
            ->paginate(config('default_pagination'), total: $total);
        app(OrderService::class)->withRepeatTotals(page: $orders, asParentRows: ! in_array($status, Order::REPEAT_REFUND_STATUSES, true));

        $orderstatus = isset($filters->orderStatus) ? $filters->orderStatus : [];
        $scheduled = isset($filters->scheduled) ? $filters->scheduled : 0;
        $vendor_ids = isset($filters->vendor) ? $filters->vendor : [];
        $zone_ids = isset($filters->zone) ? $filters->zone : [];
        $from_date = isset($filters->from_date) ? $filters->from_date : null;
        $to_date = isset($filters->to_date) ? $filters->to_date : null;
        $order_type = isset($filters->order_type) ? $filters->order_type : null;
        $total = $orders->total();

        $selected_stores = count((array) $vendor_ids) > 0
            ? app(StoreService::class)->adminSelectedNames((array) $vendor_ids)
            : collect();

        $selected_zones = count((array) $zone_ids) > 0
            ? app(ZoneService::class)->adminSelectedNames((array) $zone_ids)
            : collect();

        $repeat_order = Config::get('module.current_module_type') === 'pharmacy' ? ($filters->repeat_order ?? null) : null;

        return view('admin-views.order.list', compact('repeat_order', 'orders', 'status', 'orderstatus', 'scheduled', 'vendor_ids', 'zone_ids', 'from_date', 'to_date', 'total', 'order_type', 'selected_stores', 'selected_zones'));
    }

    public function dispatch_list($module,$status, Request $request)
    {
        $module_id = $request->query('module_id', null);
        $key = isset($request->search) ?explode(' ', $request->search): ($request['amp;search'] ? explode(' ', $request['amp;search']) : null) ;
        if (session()->has('order_filter')) {
            $request = json_decode(session('order_filter'));
            $zone_ids = isset($request->zone) ? $request->zone : 0;
        }

        app(OrderService::class)->markAllSeen();

        $orders = app(OrderService::class)->adminDispatchList($request, $key, $module, $module_id, $status);

        $orderstatus = isset($request->orderStatus) ? $request->orderStatus : [];
        $scheduled = isset($request->scheduled) ? $request->scheduled : 0;
        $vendor_ids = isset($request->vendor) ? $request->vendor : [];
        $zone_ids = isset($request->zone) ? $request->zone : [];
        $from_date = isset($request->from_date) ? $request->from_date : null;
        $to_date = isset($request->to_date) ? $request->to_date : null;
        $total = $orders->total();

        $selected_stores = count((array) $vendor_ids) > 0
            ? app(StoreService::class)->adminSelectedNames((array) $vendor_ids)
            : collect();

        return view('admin-views.order.distaptch_list', compact('orders','module', 'status', 'orderstatus', 'scheduled', 'vendor_ids', 'zone_ids', 'from_date', 'to_date', 'total', 'selected_stores'));
    }

    public function repeatInvoice($id)
    {
        $order = app(RepeatOrderService::class)->findRepeat($id);

        if (! $order) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        return view('repeat-order.invoice', app(RepeatOrderService::class)->viewData($order) + [
            'layout' => 'layouts.admin.app',
            'routes' => ['repeat' => 'admin.order.repeat'],
        ]);
    }

    public function repeatDetails(Request $request, $id)
    {
        $order = app(RepeatOrderService::class)->findRepeat($id);

        if (! $order) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        return view('repeat-order.view', app(RepeatOrderService::class)->viewData($order) + [
            'layout' => 'layouts.admin.app',
            'tab' => $request->query('tab') === 'log' ? 'log' : 'details',
            'routes' => [
                'repeat' => 'admin.order.repeat',
                'cancel' => 'admin.order.repeat-cancel',
                'reschedule' => 'admin.order.repeat-reschedule',
                'details' => 'admin.order.details',
                'invoice' => 'admin.order.generate-invoice',
                'status' => 'admin.order.status',
                'list' => 'admin.order.list',
                'repeatInvoice' => 'admin.order.repeat-invoice',
                'customer' => 'admin.users.customer.view',
                'store' => 'admin.store.view',
            ],
        ]);
    }

    public function cancelRepeat(Request $request, $id)
    {
        $request->validate(['reason' => 'required|string|max:255']);
        $order = app(RepeatOrderService::class)->findRepeat($id);

        if (! $order) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $repeatOrderService = app(RepeatOrderService::class);
        $series = $repeatOrderService->series($order->repeatRootId());

        if ($reason = $repeatOrderService->cancelBlockReason($series)) {
            Toastr::warning($reason);

            return back();
        }

        $repeatOrderService->cancelSeries($series, canceledBy: 'admin', reason: $request->input('reason'));
        Toastr::success(translate('messages.Repeat order canceled'));

        return back();
    }

    public function rescheduleRepeat(RepeatRescheduleRequest $request, $id)
    {
        $order = app(RepeatOrderService::class)->findRepeat($id);

        if (! $order?->parent_order_id) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $error = app(RepeatOrderService::class)->reschedule($order, RepeatOrderService::parseScheduleInput($request->input('schedule_at')), 'admin');
        $error ? Toastr::warning($error) : Toastr::success(translate('messages.Order rescheduled'));

        return back();
    }

    public function details(Request $request, $id)
    {
        if (app(OrderService::class)->isRepeatContainer($id)) {
            return redirect()->route('admin.order.repeat', ['id' => $id]);
        }

        $order = app(OrderService::class)->adminDetailQuery($id)->first();
        if (isset($order)) {
            app(OrderService::class)->linkDetailRelations($order);
            $order->is_unpaid_order = app(OrderService::class)->isAwaitingOnlinePayment($order);

            if($order->order_type == 'parcel'){
                return to_route('admin.parcel.order.details', $id);
            }
            $deliveryMen = app(DeliveryManService::class)->assignableForOrder($order);

            return view($order->order_type == 'parcel' ? 'admin-views.order.parcel-order-view' : 'admin-views.order.order-view', $this->orderViewData($request, $order, $deliveryMen, true));
        } else {
            Toastr::info(translate('messages.No more orders'));
            return back();
        }
    }
    public function switch_to_cod($id){
        $order = app(OrderService::class)->findWithDeliveryMan($id);
        if($order){
            if($order->payment_method == 'cash_on_delivery'){
                Toastr::error(translate('messages.Order already switched to cod'));
                return back();
            }

            $order?->offline_payments()->delete();

            if($order?->payment_method == 'partial_payment'){
                $order?->payments()->where('payment_status','unpaid')->update([
                    'payment_method'=> 'cash_on_delivery',
                ]);
            }

            $order?->store?->consumeSubscriptionOrder();

            if($order->order_status != 'pending'){
                $order->order_status = 'pending';
            }

            $order->payment_method = 'cash_on_delivery';
            $order->save();

            OrderSwitchedToCashOnDelivery::dispatch($order);

            Toastr::success(translate('messages.Order switched to cod'));
            return back();
        }

        Toastr::error(translate('No data found'));
        return back();
    }

    public function all_details(Request $request, $id)
    {
        $order = app(OrderService::class)->adminDetailQuery($id)->first();
        if (isset($order)) {
            app(OrderService::class)->linkDetailRelations($order);
            $deliveryMen = app(DeliveryManService::class)->availableInOrderZone($order);

            return view($order->order_type == 'parcel' ? 'admin-views.order.parcel-order-view' : 'admin-views.order.order-view', $this->orderViewData($request, $order, $deliveryMen, false));
        } else {
            Toastr::info(translate('messages.No more orders'));
            return back();
        }
    }

    /** What the order page shows besides the order: item list, edit cart, ETA, prescription files. */
    private function orderViewData(Request $request, $order, $deliveryMen, bool $activeOnly): array
    {
        $category = $request->query('category_id', 0);
        $categories = app(CategoryService::class)->activeList();
        $keyword = $request->query('keyword', false);
        $key = explode(' ', $keyword);
        $products = $this->editItemQuery($order->store_id, activeOnly: $activeOnly)
            ->when($category, function ($query) use ($category) {
                $query->whereHas('category', function ($q) use ($category) {
                    return $q->whereId($category)->orWhere('parent_id', $category);
                });
            })
            ->when($keyword, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            })
            ->latest()->paginate(10);
        app(PharmacyStoreItemService::class)->withStoreListings($products->getCollection(), (int) $order->store_id);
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

        $deliveryMen = app(DeliveryManService::class)->listFormatting($deliveryMen);
        // Null for a take-away order, a finished one, or a (zone, module) with no
        // live ETA configuration — the view then omits the row (§11.2).
        $eta = app(EtaService::class)->forOrder($order);
        $etaWindow = app(EtaService::class)->panelWindow($eta);

        app(PrescriptionOfferService::class)->labelOrderLines($order->details);
        $prescriptionFiles = app(OrderService::class)->attachmentFiles($order);

        return compact('order', 'deliveryMen', 'categories', 'products', 'category', 'keyword', 'editing', 'cart', 'eta', 'etaWindow', 'prescriptionFiles') + ['repeatLocked' => $order->hasOpenEarlierRepeat()];
    }

    public function search(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
        $parcel_order = $request->parcel_order ?? false;
        $module_section_type = $request->module_section_type ?? false;
        $orders = app(OrderService::class)->adminSearchQuery($key);
        if ($module_section_type) {
            $orders = $orders->module($module_section_type);
        }
        if ($parcel_order) {
            $orders = $orders->withOutGlobalScope(ZoneScope::class)->ParcelOrder();
        } else {
            $orders = $orders->StoreOrder();
        }
        $orders = $orders->limit(50)->get();

        return response()->json([
            'view' => view('admin-views.order.partials._table', compact('orders', 'parcel_order'))->render()
        ]);
    }

    public function status(Request $request)
    {
        $request->validate([
            'reason'=>'required_if:order_status,canceled'
        ]);

        if (app(OrderService::class)->isRepeatContainer($request->id)) {
            $error = app(RepeatOrderService::class)->updateParentStatus((int) $request->id, (string) $request->order_status, 'admin', $request->reason, RepeatOrderService::ADMIN_CANCELABLE);
            $error ? Toastr::warning($error) : Toastr::success(translate('messages.Status updated successfully'));

            return back();
        }

        $order = app(OrderService::class)->adminStatusTarget($request->id);

        app(AdminOrderStatusService::class)->change($order, $request->only(['order_status', 'reason', 'refund_method', 'admin_note', 'processing_time']), fn ($type, $message) => Toastr::$type($message));

        return back();
    }

    public function add_delivery_man($order_id, $delivery_man_id)
    {
        if ($delivery_man_id == 0) {
            return response()->json(['message'=> translate('No data found')  ], 400);
        }
        $order = app(OrderService::class)->adminAssignTarget($order_id);

        $deliveryman = app(DeliveryManService::class)->findAssignable($delivery_man_id);
        if ($order->delivery_man_id == $delivery_man_id) {
            return response()->json(['message'=> translate('messages.Order already assign to this deliveryman')  ], 400);
        }
        if ($order->hasOpenEarlierRepeat()) {
            return response()->json(['message'=> $order->repeatLockMessage()], 400);
        }
        if ($deliveryman) {
            if ($deliveryman->current_orders >= BusinessRules::dmMaximumOrders()) {
                return response()->json(['message'=> translate('messages.Dm maximum order exceed warning')  ], 400);
            }

            $payments = $order->payments()->where('payment_method','cash_on_delivery')->exists();
            $cash_in_hand = $deliveryman?->wallet?->collected_cash ?? 0;
            $cash_in_hand_overflow_status = app(BusinessSettingService::class)->value('cash_in_hand_overflow_delivery_man', false);
            $dm_max_cash = app(BusinessSettingService::class)->findByKey('dm_max_cash_in_hand');
            $value=  $dm_max_cash?->value ?? 0;

            if($cash_in_hand_overflow_status && ($order->payment_method == "cash_on_delivery" || $payments) && $cash_in_hand+$order->order_amount >= $value){
                return response()->json(['message'=> app(CurrencyService::class)->format($value) ." ".translate('Max cash in hand exceeds')  ], 400);
            }

            $previousDeliveryMan = $order->delivery_man;

            if ($previousDeliveryMan) {
                $previousDeliveryMan->current_orders = $previousDeliveryMan->current_orders > 1 ? $previousDeliveryMan->current_orders - 1 : 0;
                $previousDeliveryMan->save();
            }
            $order->delivery_man_id = $delivery_man_id;
            $order->order_status = in_array($order->order_status, ['pending', 'confirmed']) ? 'accepted' : $order->order_status;
            $order->accepted = now();
            $order->save();

            $deliveryman->current_orders = $deliveryman->current_orders + 1;
            $deliveryman->save();
            $deliveryman->increment('assigned_order_count');

            DeliveryManAssignedToOrder::dispatch($order, $deliveryman, $previousDeliveryMan);

            return response()->json([], 200);
        }
        return response()->json(['message' => 'Deliveryman not available!'], 400);
    }

    public function update_shipping(Request $request, Order $order)
    {
        $request->validate([
            'contact_person_name' => 'required',
            'address_type' => 'required',
            'contact_person_number' => PhoneNumber::rules(),
        ]);
        if ($request->latitude && $request->longitude) {
            $zone = app(ZoneService::class)->findContaining($order->store->zone_id, $request->latitude, $request->longitude);
            if (!$zone) {
                Toastr::error(translate('messages.Out of coverage'));
                return back();
            }
        }
        $address = [
            'contact_person_name' => $request->contact_person_name,
            'contact_person_number' => $request->contact_person_number,
            'address_type' => $request->address_type,
            'address' => $request->address,
            'floor' => $request->floor,
            'road' => $request->road,
            'house' => $request->house,
            'longitude' => $request->longitude,
            'latitude' => $request->latitude
        ];

        $order->delivery_address = json_encode($address);
        $order->save();
        Toastr::success(translate('messages.Delivery address updated'));
        return back();
    }

    public function generate_invoice($id)
    {
        $order = app(OrderService::class)->adminInvoiceQuery($id)->first();
        return view('admin-views.order.invoice', compact('order'));
    }

    public function print_invoice($id)
    {
        $order = app(OrderService::class)->adminInvoiceQuery($id)->first();
        return view('admin-views.order.invoice-print', compact('order'))->render();
    }

    public function invoice_sheet($id)
    {
        $order = app(OrderService::class)->adminInvoiceQuery($id)->firstOrFail();

        $site_direction = session()->get('site_direction') ?: 'ltr';

        return view('admin-views.order.invoice-sheet', compact('order', 'site_direction'));
    }

    public function add_payment_ref_code(Request $request, $id)
    {
        $request->validate([
            'transaction_reference' => 'max:30'
        ]);
        app(OrderService::class)->setTransactionReference($id, $request['transaction_reference']);

        Toastr::success(translate('messages.Payment reference code is added'));
        return back();
    }

    public function add_order_proof(Request $request, $id)
    {
        if($request->order_proof == null ){
            Toastr::error(translate('messages.Must select an Image'));
            return back();
        }

        $order = app(OrderService::class)->find($id);
        $img_names = $order->order_proof?json_decode($order->order_proof):[];
        $images = [];
        $total_file = count($request->order_proof) + count($img_names);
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
        $order = app(OrderService::class)->find($request['id']);
        $array = [];
        $proof = isset($order->order_proof) ? json_decode($order->order_proof, true) : [];
        if (count($proof) < 2) {
            Toastr::warning(translate('You cannot delete all images!'));
            return back();
        }

        FileStorage::delete('order/' , $request['name']);

        foreach ($proof as $image) {
            if ($image != $request['name']) {
                array_push($array, $image);
            }
        }
        app(OrderService::class)->setOrderProof($request['id'], $array);
        Toastr::success(translate('Deleted successfully'));
        return back();
    }

    public function restaurnt_filter($id)
    {
        session()->put('restaurnt_filter', $id);
        return back();
    }

    public function filter(Request $request)
    {
        $request->validate([
            'from_date' => 'required_if:to_date,true',
            'to_date' => 'required_if:from_date,true',
        ]);
        $filters = $request->all();
        foreach (['zone', 'vendor'] as $field) {
            if (! isset($filters[$field])) {
                continue;
            }
            $filters[$field] = array_values(array_filter((array) $filters[$field], function ($id) {
                return is_numeric($id);
            }));
            if (count($filters[$field]) === 0) {
                unset($filters[$field]);
            }
        }

        session()->put('order_filter', json_encode((object) $filters));
        return back();
    }
    public function filter_reset(Request $request)
    {
        session()->forget('order_filter');
        return back();
    }

    /**
     * Any store's item, for the admin panel.
     *
     * The hook `OrderFromCartTrait::add_to_cart()` calls where its own `if/else` used to be
     * (doc section 119). Body unchanged.
     */
    protected function resolveCartProduct(Request $request)
    {
        if ($request->item_type == 'item') {
            return $this->editItem(app(ItemService::class)->findAnyStore($request->id), $request->order_id);
        }

        return app(ItemCampaignService::class)->find($request->id);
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
        // group's members move together or the offer stops being assemblable. Stock and the
        // per-item cap below are deliberately not consulted -- what a bundle may total is the
        // offer's own rule, checked against the enrolment when the edit is saved.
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

        $product = $this->editItem(app(ItemService::class)->findAnyStore($itemId, ['module', 'store']), $cartItem['order_id'] ?? null);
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
        $product = $itemId ? $this->editItem(app(ItemService::class)->findAnyStore($itemId, ['store']), $cartItem['order_id'] ?? null) : null;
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

        $product = $this->editItem(app(ItemService::class)->findAnyStore($item_id, ['store']), $request->order_id);

        if ($product && $product->store) {
            $this->setOrderEditCalculatedTax(store:$product->store,order_id: $request->order_id);
        }
        return response()->json([], 200);
    }

    public function edit(Request $request, Order $order)
    {
        $order = app(OrderService::class)->adminEditableOrder($order->id);

        if (! $order) {
            Toastr::error(translate('No data found'));

            return back();
        }
        if ($request->cancle) {
            if ($request->session()->has(['order_cart'])) {
                session()->forget(['order_cart']);
            }
            return back();
        }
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
        if($cart->isEmpty()){
            Toastr::error(translate('messages.Cart is empty'));
            return back();
        }

        if ($request->session()->has('order_cart')) {
            $existing = session()->get('order_cart');
            if (count($existing) > 0 && $existing[0]->order_id == $order->id) {
                session()->put('open_edit_offcanvas', true);
            } else {
                session()->forget('order_cart');
                $request->session()->put('order_cart', $cart);
                $request->session()->put('open_edit_offcanvas', true);
                $this->setOrderEditCalculatedTax(store:$order->store, order_id: $order->id);
            }
        } else {
            $request->session()->put('order_cart', $cart);
            $request->session()->put('open_edit_offcanvas', true);
            $this->setOrderEditCalculatedTax(store:$order->store, order_id: $order->id);
        }
        return back();
    }

    public function update(Request $request, Order $order)
    {
        $order = app(OrderService::class)->adminUpdatableOrder($order->id);

        return $this->updateOrderFromCartRequest($request, $order, 'admin');
    }

    public function checkValidity($carts, $store, $request, $originalDetailQtys = [])
    {
        if ($carts->isEmpty()) {
            return [
                'status_code' => 403,
                'code' => 'not_found',
                'message' => translate('Cart is empty'),
            ];
        }
        foreach ($carts as $c) {
            if (!isset($c['status']) || $c['status'] !== false) {
                $cartId = $c['id'] ?? null;
                if ($cartId && isset($originalDetailQtys[$cartId])) {
                    continue;
                }
                if (isset($c['item_type']) && ($c['item_type'] === 'App\Models\ItemCampaign' || $c['item_type'] === 'AppModelsItemCampaign')) {
                    $product = app(ItemCampaignService::class)->findActiveWithModule($c['item_id']);
                } else {
                    $product = app(ItemService::class)->findActiveWithModule($c['item_id'] ?? $c['id']);
                }

                if ($product) {
                    if ($product->store_id != $store->id) {
                        return [
                            'status_code' => 403,
                            'code' => 'different_stores',
                            'message' => translate('messages.Please select items from the same store'),
                        ];
                    }

                    if ($product?->pharmacy_item_details?->is_prescription_required == '1' && empty($request->file('order_attachment'))) {
                        return [
                            'status_code' => 403,
                            'code' => 'prescription',
                            'message' => translate('messages.Prescription is required for this order'),
                        ];
                    }

                    if ($product?->maximum_cart_quantity && $c['quantity'] > $product?->maximum_cart_quantity) {
                        return [
                            'status_code' => 403,
                            'code' => 'quantity',
                            'message' => translate('messages.Maximum cart quantity limit over'),
                        ];
                    }

                    if ($product?->module?->module_type != 'food') {
                        if (
                            is_array(json_decode($product['variations'], true)) && count(json_decode($product['variations'], true)) > 0 &&
                            is_array($c['variation']) && count($c['variation']) > 0
                        ) {
                            $variant_data = app(VariationService::class)->variationPrice($product, json_encode($c['variation']));
                            $stock = $variant_data['stock'];
                        } else {
                            $stock = $product?->stock;
                        }

                        if (config('module.' . $product->module->module_type)['stock']) {
                            $cartId = $c['id'] ?? null;
                            $alreadyReserved = ($cartId && isset($originalDetailQtys[$cartId])) ? (int) $originalDetailQtys[$cartId] : 0;
                            if ($c['quantity'] > ($stock + $alreadyReserved)) {
                                return [
                                    'status_code' => 403,
                                    'code' => 'stock',
                                    'message' => $product?->name . ' ' . translate('messages.Is out of stock')
                                ];
                            }
                        }
                    }
                } else {
                    return[
                        'status_code' => 403,
                        'code' => 'not_found',
                        'message' => translate('No data found'),
                    ];
                }
            }
        }
        return [
            'status_code' => 200,
            'code' => 'success',
            'message' => translate('Updated successfully'),
        ];
    }

    public function quick_view(Request $request)
    {

        $product = $this->editItem(app(ItemService::class)->findOrFailForPanel($request->product_id), $request->order_id);
        $item_type = 'item';
        $order_id = $request->order_id;
        $panel = 'admin';

        return response()->json([
            'success' => 1,
            'view' => view('admin-views.order.partials._quick-view', compact('product', 'order_id', 'item_type', 'panel'))->render(),
        ]);
    }

    public function quick_view_cart_item(Request $request)
    {
        $cart_item = session('order_cart')[$request->key] ?? null;

        if (! $cart_item) {
            return response()->json(['errors' => [['code' => 'cart', 'message' => translate('No data found')]]], 404);
        }

        $order_id = $request->order_id;
        $item_key = $request->key;
        $product = $cart_item->item ? $this->editItem(app(ItemService::class)->findAnyStore($cart_item->item->id), $order_id) : $cart_item->campaign;
        $item_type = $cart_item->item ? 'item' : 'campaign';
        $panel = 'admin';

        return response()->json([
            'success' => 1,
            'view' => view('admin-views.order.partials._quick-view-cart-item', compact('order_id', 'product', 'cart_item', 'item_key', 'item_type', 'panel'))->render(),
        ]);
    }

    public function cart_list(Request $request)
    {
        $order = app(OrderService::class)->adminCartOrder($request->order_id);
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
        $products = $this->editItemQuery($request->store_id)
            ->with(['module', 'store.storeConfig'])
            ->when($request->keyword, function ($query) use ($request) {
                $keywords = array_filter(array_map('trim', explode(' ', $request->keyword)));
                return $query->where(function ($q) use ($keywords) {
                    foreach ($keywords as $word) {
                        $q->where(function ($sub) use ($word) {
                            $sub->where('name', 'like', "%{$word}%")
                                ->orWhereHas('translations', function ($t) use ($word) {
                                    $t->where('key', 'name')
                                        ->where('locale', app()->getLocale())
                                        ->where('value', 'like', "%{$word}%");
                                });
                        });
                    }
                });
            })
            ->take(10)->get();
        app(PharmacyStoreItemService::class)->withStoreListings($products, (int) $request->store_id);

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
            if ($tracksStock) {
                $variationStocks = $p->variations ? json_decode($p->variations, true) : [];
                if (is_array($variationStocks) && count($variationStocks) > 0) {
                    $stock = (int) array_sum(array_map(fn ($v) => (int) ($v['stock'] ?? 0), $variationStocks));
                }
            }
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
                'tracks_stock'    => $tracksStock,
                'stock'           => $stock,
                'veg'             => $showVeg ? (int) $p->veg : null,
                'is_halal'        => $showHalal,
            ];
        });

        return response()->json(['items' => $items]);
    }

    public function export_orders($file_type, $status, $type, Request $request)
    {
        [$key, $module_id, $filters] = $this->resolveOrderFilters($request);

        // Streamed rather than ->get(): this hydrated every matching order with four
        // relations at once, which exhausted the memory limit outright on an unfiltered
        // export. The primary key is a total order on its own, which forPage() requires --
        // it re-sorts on every page, so a non-unique sort column can leave a tied row on
        // both sides of a boundary, duplicating one and dropping another.
        $orderQuery = $this->filteredOrderQuery(filters: $filters, key: $key, module_id: $module_id, status: $status, type: $type)
            ->with(['customer', 'store', 'orderProDiscount', 'details:id,order_id,discount_on_item'])
            ->orderBy('id');

        // Counted once here: OrderExport sizes its styled ranges from this, and count() on
        // the LazyCollection would re-run every chunk query.
        $orders_count = (clone $orderQuery)->count();

            $data = [
                'orders'=>$this->streamExportRows($orderQuery),
                'orders_count'=>$orders_count,
                'type'=>$type,
                'status'=>$status,
                'order_status'=>isset($filters->orderStatus)?implode(', ', $filters->orderStatus):null,
                'search'=>$filters->search??null,
                'from'=>$filters->from_date??null,
                'to'=>$filters->to_date??null,
                'zones'=>isset($filters->zone)?app(ZoneService::class)->getNamesByIds($filters->zone):null,
                'stores'=>isset($filters->vendor)?app(StoreService::class)->getNamesByIds($filters->vendor):null,
            ];

        if ($file_type == 'excel') {
            return Excel::download(new OrderExport($data), 'Orders.xlsx');
        } else if ($file_type == 'csv') {
            return Excel::download(new OrderExport($data), 'Orders.csv');
        }
    }

    public function store_order_search(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
        $orders = app(OrderService::class)->adminStoreOrderSearch($key);

        return response()->json([
            'view' => view('admin-views.vendor.view.partials._order', compact('orders'))->render()
        ]);
    }
    public function store_order_export(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
         $filter = $request?->filter;
        $orders = app(OrderService::class)->adminStoreOrderExport($request->store_id, $key, $filter);
        $store = app(StoreService::class)->adminFind($request->store_id, ['id', 'zone_id']);

        if (!$store) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $data = [
            'data'=>$orders,
            'search'=>request()->search ?? null,
            'zone'=>app(ZoneService::class)->getNamesByIds($store->zone_id) ,
            'store'=>  app(StoreService::class)->getNamesByIds($store->id),
            'filter'=>$filter = $filter == 'all_orders' ? null : $filter
        ];

        if($request->type == 'csv'){
            return Excel::download(new StoreOrderlistExport($data), 'OrderList.csv');
        }
        return Excel::download(new StoreOrderlistExport($data), 'OrderList.xlsx');
    }


    public function refund_reason(Request $request)
    {
        $request->validate([
            'reason' => 'required|max:191',
            'reason.0' => 'required',
        ],[
            'reason.0.required'=>translate('Default reason is required'),
        ]);

        $reason = new RefundReason();
        $reason->reason = $request->reason[array_search('default', $request->lang)];
        $reason->save();
         app(TranslationService::class)->addOrUpdate($request, 'reason', 'reason', 'RefundReason', $reason->id, $reason->reason);
        Toastr::success(translate('Added successfully'));
        return back();
    }

    public function reasonEdit($id)
    {
        $reason = app(RefundReasonService::class)->panelEditableRow($id);
        $language = getWebConfig('language');
        return response()->json([
            'view' => view('admin-views.business-settings.settings.partials._refund_reason_edit', compact('reason','language'))->render(),
        ]);
    }


    public function reasonUpdate(Request $request)
    {
        $request->validate([
            'reason' => 'required|max:191',
            'reason.0' => 'required',
        ],[
            'reason.0.required'=>translate('Default reason is required'),
        ]);
        $reason = app(RefundReasonService::class)->panelRowForWrite($request->reason_id);
        $reason->reason = $request->reason[array_search('default', $request->lang)];
        $reason->save();

        app(TranslationService::class)->addOrUpdate($request, 'reason', 'reason', 'RefundReason', $reason->id, $reason->reason);

        Toastr::success(translate('Updated successfully'));
        return back();
    }
    public function reason_delete(Request $request)
    {
        $refund_reason = app(RefundReasonService::class)->panelRowForWrite($request->id);
        $refund_reason?->translations()?->delete();
        $refund_reason->delete();
        Toastr::success(translate('Deleted successfully'));
        return back();
    }
    public function reason_status(Request $request)
    {
        $refund_reason = app(RefundReasonService::class)->panelRowForWrite($request->id);
        $refund_reason->status = $request->status;
        $refund_reason->save();
        Toastr::success(translate('messages.Status updated'));
        return back();
    }

    public function order_refund_rejection(Request $request)
    {
        $request->validate([
            'order_id' => 'required',
            'admin_note' => 'nullable|string|max:65535',
        ]);
        app(RefundService::class)->updateForOrder($request->order_id, [
            'order_status' => 'refund_request_canceled',
            'admin_note' => $request->admin_note ?? null,
            'refund_status' => 'rejected',
            'refund_method' => 'canceled',
        ]);

        $order = app(OrderService::class)->findStoreOrderNotPos($request->order_id);
        $order->order_status = 'refund_request_canceled';
        $order->refund_request_canceled = now();
        $order->save();
        OrderRefundRequestReviewed::dispatch($order, approved: false);
        Toastr::success(translate('Refund Rejection Successfully'));
        OrderStatusChanged::dispatch($order, OrderStatusChanged::ACTOR_ADMIN);
        return back();
    }


    public function refund_mode()
    {
        $refund_mode = app(BusinessSettingService::class)->findByKey('refund_active_status');
        if (isset($refund_mode) == false) {
            // The old helper read only key and value, so these timestamps were already being discarded.
            app(BusinessSettingService::class)->saveValue('refund_active_status', 1);
        } else {
            app(BusinessSettingService::class)->saveValue('refund_active_status', $refund_mode->value == 1 ? 0 : 1);
        }

        if (isset($refund_mode) && $refund_mode->value) {
            return response()->json(['message' => 'Order Refund Request Mode is off.']);
        }
        return response()->json(['message' => 'Order Refund Request Mode is on.']);
    }

    public function offline_payment(Request $request){
            $order = app(OrderService::class)->findOrFail($request->id);
            if($request->verify == 'yes'){

                $order->payment_status = 'paid';
                $order->confirmed = now();
                $order->order_status = 'confirmed';
                $order->save();
                OrderStatusChanged::dispatch($order, OrderStatusChanged::ACTOR_ADMIN);
                $order->offline_payments()->update([
                    'status'=> 'verified'
                ]);

                $order?->store?->consumeSubscriptionOrder();

                $payment_method_name = json_decode($order->offline_payments->payment_info, true)['method_name'];
                if($order->payment_method == 'partial_payment'){
                    $order->payments()->where('payment_status','unpaid')->update([
                        'payment_method'=>  $payment_method_name,
                        'payment_status'=> 'paid',
                    ]);
                }
                OrderOfflinePaymentReviewed::dispatch(order: $order, verified: true);

                $order->payment_method = $payment_method_name;
                }

            elseif($request->verify == 'switched_to_cod'){

                $order->offline_payments()->delete();

                if($order->payment_method == 'partial_payment'){
                    $order->payments()->where('payment_status','unpaid')->update([
                        'payment_method'=> 'cash_on_delivery',
                    ]);
                }

                $order?->store?->consumeSubscriptionOrder();

                $order->payment_method = 'cash_on_delivery';
                $order->save();

                OrderSwitchedToCashOnDelivery::dispatch($order);

            }

            else{
                $order->offline_payments()->update([
                    'status'=> 'denied',
                    'note'=> $request->note ?? null
                ]);


                OrderOfflinePaymentReviewed::dispatch(order: $order, verified: false, note: $request->note);
            }

            Toastr::success(translate('Payment status updated'));
            return back();
    }


    public function offline_verification_list(Request $request, $status)
    {
        $key = explode(' ', $request['search'] ?? '');
        $orders = app(OrderService::class)->adminOfflineVerificationList($request, $key, $status);

        return view('admin-views.order.offline_verification_list', compact('orders', 'status'));
    }
    public function parcelCancellationReason(Request $request)
    {
     $reasons = app(ParcelCancellationReasonService::class)
            ->adminActiveList($request->user_type, $request->cancellation_type)
            ->map(function ($item) {
                return [
                    'id'                => $item->id,
                    'reason'            => $item->reason,
                    'user_type'         => $item->user_type,
                    'cancellation_type' => $item->cancellation_type,
                ];
            });

        return response()->json([
            'view' => view('admin-views.order.partials._parcel_cancellation_reasons', compact('reasons'))->render()
        ]);

    }

    public function CancelParcel(Request $request)
    {
        if($request->reason == null && $request->note == null){
            Toastr::error(translate('messages.Please select cancellation reason or add a comment'));
            return back();
        }

        $order = app(OrderService::class)->findOrFail($request->order_id);
        $cancel_parcel_order = app(ParcelCancellationService::class)->cancelParcelOrder($order, 'admin_for_'.$request->delivery_cancelled_by, $request);

        if (data_get($cancel_parcel_order, 'status_code') != 200) {
            Toastr::error(data_get($cancel_parcel_order, 'message'));
        } else {
            if (data_get($cancel_parcel_order, 'code')== 'wallet_failed'){
                Toastr::success(translate('Parcel canceled successfully'));
            }else{
                Toastr::success(data_get($cancel_parcel_order, 'message'));
            }
        }
        return back();
    }

    public function parcelRefund(Request $request)
    {
        $order = app(OrderService::class)->findParcelWithCancellation($request->id);
        $order->parcelCancellation()->update([
            'is_refunded' => 1,
            'refund_amount' => $request->refund_amount ?? $order->order_amount,
        ]);

        rescue(fn () => ParcelDeliveryChargeRefunded::dispatch(order: $order, toWallet: false));
        Toastr::success(translate('Parcel refunded successfully'));
        return back();
    }
    public function parcelReturn(Request $request)
    {
        $request->validate([
            'id' => 'required',
            'order_status' => 'required|in:returned',
        ]);

        $order = app(OrderService::class)->findParcelWithCancellation($request->id);
        if( $order && $order->order_status == 'canceled' && $order->order_type == 'parcel'){
            if( in_array($order->parcelCancellation->cancel_by ,['deliveryman', 'admin_for_deliveryman']  )){
                app(ParcelCancellationService::class)->settleDeliveryManParcelCancellation($order);
            } else{
                app(OrderTransactionService::class)->createParcelCancelTransaction($order, $order->payment_status == 'paid' ? 'admin' : 'deliveryman');
            }

            Toastr::success(translate('Parcel returned successfully'));
            return back();
        }
            Toastr::error(translate('No data found'));
        return back();
    }

    public function getSearchedFoods(Request $request)
    {
        $order = app(OrderService::class)->findStoreOrder($request->order_id);
        if (!$order) {
            return response()->json(['view' => '']);
        }

        $foods = $this->editItemQuery($order->store_id)
            ->where('name', 'like', '%' . $request->search . '%')
            ->paginate(10);
        app(PharmacyStoreItemService::class)->withStoreListings($foods->getCollection(), (int) $order->store_id);

        return response()->json([
            'view' => view('admin-views.order.partials._searched_food_list', compact('foods'))->render(),
        ]);
    }

    public function getSingleFoodPrice(Request $request)
    {
        $cart = session()->get('order_cart', collect([]));
        $key  = $request->key;

        if (!isset($cart[$key])) {
            return response()->json(['data' => 'not_found', 'message' => translate('No data found')], 404);
        }

        $item = $cart[$key];

        $product = isset($item['item_campaign_id']) && $item['item_campaign_id']
            ? app(ItemCampaignService::class)->findAnyStore($item['item_campaign_id'])
            : $this->editItem(app(ItemService::class)->findAnyStore($item['item_id']), $item['order_id'] ?? null);

        if (!$product) {
            return response()->json(['data' => 'not_found', 'message' => translate('No data found')], 404);
        }

        if ($product->maximum_cart_quantity && $request->quantity > $product->maximum_cart_quantity) {
            return response()->json([
                'data'    => 'maximum_cart_quantity',
                'message' => translate('messages.Maximum cart quantity for this item is') . ' ' . $product->maximum_cart_quantity,
            ], 203);
        }

        $cart[$key]->quantity = (int) $request->quantity;
        session()->put('order_cart', $cart);

        return response()->json([
            'data'    => 0,
            'message' => translate('Updated successfully'),
        ]);
    }

}
