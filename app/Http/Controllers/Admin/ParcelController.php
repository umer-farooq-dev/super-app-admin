<?php

namespace App\Http\Controllers\Admin;

use App\Services\Order\EtaService;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\System\BusinessSettingService;
use App\Services\System\TranslationService;
use App\Services\Zone\ZoneService;
use Illuminate\Http\Request;
use App\Exports\ParcelCancellationReasonExport;
use App\Exports\ParcelOrderExport;
use App\Http\Controllers\Controller;
use App\Traits\Api\OrderListTrait;
use App\Models\ParcelCancellationReason;
use Brian2694\Toastr\Facades\Toastr;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Config;
use App\Models\ParcelDeliveryInstruction;
use App\Services\Order\OrderService;
use App\Services\Parcel\ParcelDeliveryInstructionService;
use App\Services\Parcel\ParcelCancellationReasonService;


class ParcelController extends Controller
{
    use OrderListTrait;

    private function resolveParcelFilters(Request $request): array
    {
        if (session()->has('zone_filter') == false) {
            session()->put('zone_filter', 0);
        }

        app(OrderService::class)->markParcelOrdersChecked();

        return [
            isset($request->search) ? explode(' ', $request->search) : ($request['amp;search'] ? explode(' ', $request['amp;search']) : null),
            session()->has('order_filter') ? json_decode(session('order_filter')) : $request,
        ];
    }

    private function parcelOrderQuery($filters, $key, string $status)
    {
        $query = app(OrderService::class)->parcelOrdersQuery($key, $filters);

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
            ->when(isset($filters->order_type), function ($query) use ($filters) {
                return $query->where('order_type', $filters->order_type);
            })
            ->when(isset($filters->from_date) && isset($filters->to_date) && $filters->from_date != null && $filters->to_date != null, function ($query) use ($filters) {
                return $query->whereBetween('created_at', [$filters->from_date . " 00:00:00", $filters->to_date . " 23:59:59"]);
            })
            ->when(isset($filters->payment_status) && $filters->payment_status == 'paid', function ($query) {
                return $query->where('payment_status', 'paid');
            })
            ->when(isset($filters->payment_status) && $filters->payment_status == 'unpaid', function ($query) {
                return $query->where('payment_status', 'unpaid');
            })
            ->when(isset($filters->payment_by) && $filters->payment_by == 'sender', function ($query) {
                return $query->where('charge_payer', 'sender');
            })
            ->when(isset($filters->payment_by) && $filters->payment_by == 'receiver', function ($query) {
                return $query->where('charge_payer', 'receiver');
            })
            ->ParcelOrder()
            ->module(Config::get('module.current_module_id'))
            ->orderBy('schedule_at', 'desc');
    }

    public function orders(Request $request, $status)
    {
        [$key, $filters] = $this->resolveParcelFilters($request);

        $orders = $this->parcelOrderQuery(filters: $filters, key: $key, status: $status)
            ->with(['customer', 'store', 'parcel_category'])
            ->paginate(config('default_pagination'));

        $orderstatus = isset($filters->orderStatus) ? $filters->orderStatus : [];
        $scheduled = isset($filters->scheduled) ? $filters->scheduled : 0;
        $vendor_ids = isset($filters->vendor) ? $filters->vendor : [];
        $zone_ids = isset($filters->zone) ? $filters->zone : [];
        $from_date = isset($filters->from_date) ? $filters->from_date : null;
        $to_date = isset($filters->to_date) ? $filters->to_date : null;
        $order_type = isset($filters->order_type) ? $filters->order_type : null;
        $payment_status = isset($filters->payment_status) ? $filters->payment_status : null;
        $payment_by = isset($filters->payment_by) ? $filters->payment_by : null;
        $total = $orders->total();

        return view('admin-views.order.parcel-list', compact('orders', 'status', 'orderstatus', 'scheduled', 'vendor_ids', 'zone_ids', 'from_date', 'to_date', 'total', 'payment_by', 'payment_status', 'order_type'));
    }



    public function parcel_orders_export(Request $request, $status, $file_type)
    {
        [$key, $filters] = $this->resolveParcelFilters($request);

        $orders = $this->parcelOrderQuery(filters: $filters, key: $key, status: $status)
            ->with(['customer', 'store', 'parcel_category', 'weight', 'dimension'])
            ->get();

        $data = [
            'orders' => $orders,
            'type' => 'parcel',
            'status' => $status,
            'order_status' => isset($filters->orderStatus) ? implode(', ', $filters->orderStatus) : null,
            'search' => $filters->search ?? null,
            'from' => $filters->from_date ?? null,
            'to' => $filters->to_date ?? null,
            'zones' => isset($filters->zone) ? app(ZoneService::class)->getNamesByIds($filters->zone) : null,
        ];

        if ($file_type == 'excel') {
            return Excel::download(new ParcelOrderExport($data), 'ParcelOrders.xlsx');
        }
        return Excel::download(new ParcelOrderExport($data), 'ParcelOrders.csv');
    }

    public function order_details(Request $request, $id)
    {
        $order = app(OrderService::class)->findParcelOrderForDetails($id);
        if (isset($order)) {
            // Order::dm_last_location() is `$this->delivery_man?->last_location()` -- not a real
            // eager-loadable relation, since its return depends on instance state (null when
            // delivery_man is null). Left unset, the view's `$order->dm_last_location` access
            // makes Eloquent probe the method on a fresh empty Order to build the relation
            // object, which returns null and crashes with "Call to a member function
            // addEagerConstraints() on null". Setting it explicitly from the already-eager-loaded
            // delivery_man.last_location above avoids that probe entirely -- the same fix already
            // applied in OrderController::details()/view().
            $order->setRelation('dm_last_location', $order->delivery_man?->last_location);

            $order->is_unpaid_order = app(OrderService::class)->isAwaitingOnlinePayment($order);



            // When the parcel doesn't require a specific vehicle, $order->dm_vehicle_id is null.
            // Eloquent's where('vehicle_id', null) auto-converts to whereNull('vehicle_id'), which
            // collapsed the intended "matching vehicle OR no vehicle set" OR-clause into just
            // "vehicle_id IS NULL" -- silently excluding every zone-matching, available deliveryman
            // who has any vehicle_id on file, even though this order places no vehicle requirement.
            // Only apply the vehicle filter when the order actually requires one, matching the
            // guarded pattern already used for non-parcel orders in OrderController::view().
            $deliveryMen = app(DeliveryManService::class)->deliveryMenOfZone($order);
            $category = $request->query('category_id', 0);
            $categories = [];
            $products = [];
            $editing = false;
            $deliveryMen = app(DeliveryManService::class)->listFormatting($deliveryMen);
            $keyword = null;

            // parcel-order-view renders the Estimated Delivery row from these two. Admin\OrderController
            // resolves them for the copy of this page it serves at /admin/order/details/{id}; this
            // route is the other way into the same view, and without them the row's `@if (!empty($eta))`
            // was simply never true -- an undefined variable reads as empty, so the ETA was missing
            // here while showing on every other module's details page.
            //
            // Null for a finished order, or a (zone, module) with no live ETA configuration -- the
            // view then omits the row (§11.2).
            $eta = app(EtaService::class)->forOrder($order);
            $etaWindow = app(EtaService::class)->panelWindow($eta);

            return view('admin-views.order.parcel-order-view', compact('order', 'deliveryMen', 'categories', 'products', 'category', 'keyword', 'editing', 'eta', 'etaWindow'));
        } else {
            Toastr::info(translate('messages.No more orders'));
            return back();
        }
    }

    public function settings(Request $request)
    {
        $search = $request->query('search');

        $instructions = app(ParcelDeliveryInstructionService::class)->listInstructions($search);

        // The two shipping-charge keys are gone from this screen (A14, 2026-09-03). A parcel is
        // priced by its zone's delivery rule plus the category's own additional charge, so the
        // deliveryman commission is the only setting left that still does anything here.
        $settings = app(BusinessSettingService::class)->valuesFor(['parcel_commission_dm']);

        $parcelCommissionDm = $settings['parcel_commission_dm'] ?? '';

        $language = app(BusinessSettingService::class)->value('language') ?? [];

        $instructionValues = $this->instruction_values($instructions->pluck('id')->all());

        return view('admin-views.parcel.settings', compact('instructions', 'parcelCommissionDm', 'language', 'instructionValues'));
    }

    private function instruction_values(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $rows = app(ParcelDeliveryInstructionService::class)->instructionsForExport($ids);

        $values = [];
        foreach ($rows as $row) {
            $values[$row->id] = ['default' => $row->getRawOriginal('instruction')];

            foreach ($row->translations as $translation) {
                if ($translation->key === 'instruction' && filled($translation->value)) {
                    $values[$row->id][$translation->locale] = $translation->value;
                }
            }
        }

        return $values;
    }

    public function update_settings(Request $request)
    {
        $request->validate([
            'parcel_commission_dm' => 'required|numeric|min:0',
        ], [
            'parcel_commission_dm.required' => translate('Deliveryman commission is required'),
            'parcel_commission_dm.numeric' => translate('Deliveryman commission must be a number'),
            'parcel_commission_dm.min' => translate('Deliveryman commission cannot be negative'),
        ]);

        app(BusinessSettingService::class)->saveValue('parcel_commission_dm', $request->parcel_commission_dm);

        Toastr::success(translate('messages.Parcel settings updated'));
        return back();
    }

    public function dispatch_list($status, Request $request)
    {

        $key = isset($request->search) ? explode(' ', $request->search) : ($request['amp;search'] ? explode(' ', $request['amp;search']) : null);
        $module_id = $request->query('module_id', null);

        if (session()->has('order_filter')) {
            $request = json_decode(session('order_filter'));
            $zone_ids = isset($request->zone) ? $request->zone : 0;
        }

        app(OrderService::class)->markOrdersChecked();

        $orders = app(OrderService::class)->ordersForCancelledList($module_id, $key, $request, $status);

        $orderstatus = isset($request->orderStatus) ? $request->orderStatus : [];
        $scheduled = isset($request->scheduled) ? $request->scheduled : 0;
        $vendor_ids = isset($request->vendor) ? $request->vendor : [];
        $zone_ids = isset($request->zone) ? $request->zone : [];
        $from_date = isset($request->from_date) ? $request->from_date : null;
        $to_date = isset($request->to_date) ? $request->to_date : null;
        $total = $orders->total();

        return view('admin-views.order.distaptch_list', compact('orders', 'status', 'orderstatus', 'scheduled', 'vendor_ids', 'zone_ids', 'from_date', 'to_date', 'total'));
    }
    public function parcel_dispatch_list($module, $status, Request $request)
    {
        $key = isset($request->search) ? explode(' ', $request->search) : ($request['amp;search'] ? explode(' ', $request['amp;search']) : null);
        $module_id = $request->query('module_id', null);
        $zone_ids = [];
        if (session()->has('order_filter')) {
            $request = json_decode(session('order_filter'));
            $zone_ids = isset($request->zone) ? $request->zone : 0;
        }


        app(OrderService::class)->markOrdersChecked();

        $orders = app(OrderService::class)->ordersForStatusList($module, $key, $module_id, $request, $zone_ids, $status);

        $orderstatus = isset($request->orderStatus) ? $request->orderStatus : [];
        $scheduled = isset($request->scheduled) ? $request->scheduled : 0;
        $vendor_ids = isset($request->vendor) ? $request->vendor : [];
        $zone_ids = isset($request->zone) ? $request->zone : [];
        $from_date = isset($request->from_date) ? $request->from_date : null;
        $to_date = isset($request->to_date) ? $request->to_date : null;
        $total = $orders->total();
        $parcel = true;
        return view('admin-views.order.distaptch_list', compact('orders', 'module', 'status', 'orderstatus', 'scheduled', 'vendor_ids', 'zone_ids', 'from_date', 'to_date', 'total', 'parcel'));
    }

    public function instruction(Request $request)
    {
        $request->validate([
            'instruction' => 'required|max:191',
            'instruction.0' => 'required',
        ], [
            'instruction.0.required' => translate('Default instruction is required'),
        ]);

        $instruction = new ParcelDeliveryInstruction();
        $instruction->instruction = $request->instruction[array_search('default', $request->lang)];
        $instruction->save();
        $data = [];
        $default_lang = str_replace('_', '-', app()->getLocale());
        foreach ($request->lang as $index => $key) {
            if ($default_lang == $key && !($request->instruction[$index])) {
                if ($key != 'default') {
                    array_push($data, array(
                        'translationable_type' => 'App\Models\ParcelDeliveryInstruction',
                        'translationable_id' => $instruction->id,
                        'locale' => $key,
                        'key' => 'instruction',
                        'value' => $instruction->instruction,
                    ));
                }
            } else {
                if ($request->instruction[$index] && $key != 'default') {
                    array_push($data, array(
                        'translationable_type' => 'App\Models\ParcelDeliveryInstruction',
                        'translationable_id' => $instruction->id,
                        'locale' => $key,
                        'key' => 'instruction',
                        'value' => $request->instruction[$index],
                    ));
                }
            }
        }
        app(ParcelDeliveryInstructionService::class)->insertTranslations($data);
        Toastr::success(translate('Added successfully'));
        return back();
    }
    public function instruction_edit(Request $request)
    {
        $request->validate([
            'instruction' => 'required|max:191',
            'instruction.0' => 'required',
        ], [
            'instruction.0.required' => translate('Default instruction is required'),
        ]);
        $instruction = app(ParcelDeliveryInstructionService::class)->findInstructionOrFail($request->instruction_id);
        $instruction->instruction = $request->instruction[array_search('default', $request->lang1)];
        $instruction->save();

        $default_lang = str_replace('_', '-', app()->getLocale());
        foreach ($request->lang1 as $index => $key) {
            if ($default_lang == $key && !($request->instruction[$index])) {
                if ($key != 'default') {
                    app(ParcelDeliveryInstructionService::class)->saveInstructionTranslation($instruction->id, $key, $instruction->instruction);
                }
            } else {
                if ($request->instruction[$index] && $key != 'default') {
                    app(ParcelDeliveryInstructionService::class)->saveInstructionTranslation($instruction->id, $key, $request->instruction[$index]);
                }
            }
        }


        Toastr::success(translate('Updated successfully'));
        return back();
    }
    public function instruction_delete(Request $request)
    {
        $instruction = app(ParcelDeliveryInstructionService::class)->findInstructionOrFail($request->id);
        $instruction?->translations()?->delete();
        $instruction->delete();
        Toastr::success(translate('Deleted successfully'));
        return back();
    }
    public function instruction_status(Request $request)
    {
        $instruction = app(ParcelDeliveryInstructionService::class)->findInstructionOrFail($request->id);
        $instruction->status = $request->status;
        $instruction->save();
        Toastr::success(translate('messages.Status updated'));
        return back();
    }

    public function cancellationSettings(Request $request)
    {
        $parcel_cancellation_status =1?? app(BusinessSettingService::class)->value('parcel_cancellation_status');
        $parcel_cancellation_basic_setup = app(BusinessSettingService::class)->value('parcel_cancellation_basic_setup');
        $parcel_return_time_fee = app(BusinessSettingService::class)->value('parcel_return_time_fee');
        $language = app(BusinessSettingService::class)->value('language') ?? [];
        $key = isset($request->search) ? explode(' ', $request->search) : null;

        $cancellationReasons = app(ParcelCancellationReasonService::class)->listCancellationReasons($key);

        return view('admin-views.parcel.parcel-cancellation-setup', compact('parcel_cancellation_status', 'parcel_cancellation_basic_setup', 'parcel_return_time_fee', 'language', 'cancellationReasons'));
    }

    public function cancellationSettingsStatus()
    {

        $status = app(BusinessSettingService::class)->value('parcel_cancellation_status');
        if (isset($status) == false) {
            app(BusinessSettingService::class)->saveValue('parcel_cancellation_status', 1);
        } else {
            $status = $status == 1 ? 0 : 1;
            app(BusinessSettingService::class)->saveValue('parcel_cancellation_status', $status);
        }
        Toastr::success(translate('messages.Parcel cancellation status updated'));
        return back();
    }

    public function cancellationSettingsUpdate(Request $request)
    {
        $configs = [
            'parcel_cancellation_basic_setup' => [
                'return_fee_status' => $request->input('return_fee_status', 0),
                'return_fee'        => $request->input('return_fee', 0),
                'do_not_charge_return_fee_on_deliveryman_cancel'=> $request->input('do_not_charge_return_fee_on_deliveryman_cancel', 0),
            ],
            'parcel_return_time_fee' => [
                'status'             => $request->input('status', 0),
                'parcel_return_time' => $request->input('parcel_return_time', 0),
                'return_time_type'   => $request->input('return_time_type', 'day'),
                'return_fee_for_dm'  => $request->input('return_fee_for_dm', 0),
            ],
        ];

        foreach ($configs as $key => $data) {
            $setting = app(BusinessSettingService::class)->firstOrNewRowByKey($key);
            $setting->value = json_encode($data);
            $setting->save();
        }
        Toastr::success(translate('messages.Parcel cancellation setup updated'));
        return back();
    }

    public function cancellationReason(Request $request)
    {
        $request->validate([
            'reason.0' => 'required',
            'reason.*' => 'max:150',
            'cancellation_type' => 'required|in:before_pickup,after_pickup',
            'user_type' => 'required|in:admin,deliveryman,vendor,customer',
        ], [
            'reason.0.required' => translate('Default reason is required'),
            'reason.*.max' => translate('Reason is too long.') . ' ' . translate('Character limit') . ': 150',
            'cancellation_type.required' => translate('Default cancellation type is required'),
            'user_type.required' => translate('Default user type is required'),
        ]);

        $cancellation_reason = new ParcelCancellationReason();
        $cancellation_reason->reason = $request->reason[array_search('default', $request->lang)];
        $cancellation_reason->cancellation_type = $request->cancellation_type;
        $cancellation_reason->user_type = $request->user_type;
        $cancellation_reason->save();

        app(TranslationService::class)->addOrUpdate($request, 'reason', 'reason', ParcelCancellationReason::class, $cancellation_reason->id, $cancellation_reason->reason, true);
        Toastr::success(translate('Added successfully'));
        return back();
    }
    public function cancellationReasonStatus(ParcelCancellationReason $reason)
    {
        $reason->status = !$reason->status;
        $reason->save();
        Toastr::success(translate('messages.Status updated'));
        return back();
    }
    public function cancellationReasonDelete(ParcelCancellationReason $reason)
    {
        $reason->translations()->delete();
        $reason->delete();
        Toastr::success(translate('Deleted successfully'));
        return back();
    }
    public function cancellationReasonUpdate(ParcelCancellationReason $reason, Request $request)
    {
        $reason->reason = $request->reason[array_search('default', $request->lang)];
        $reason->cancellation_type = $request->cancellation_type;
        $reason->user_type = $request->user_type;
        $reason->save();
        app(TranslationService::class)->addOrUpdate($request, 'reason', 'reason', ParcelCancellationReason::class, $reason->id, $reason->reason, true);

        Toastr::success(translate('Updated successfully'));
        return back();
    }

    public function cancellationReasonEdit(ParcelCancellationReason $reason)
    {
        $reason = $reason->load('translations');
        $language = app(BusinessSettingService::class)->value('language') ?? [];
        return response()->json([
            'view' => view('admin-views.parcel.parcel-cancellation-reason-edit', compact('reason', 'language'))->render(),
        ]);
    }
    public function cancellationReasonExport(Request $request)
    {
        $key = isset($request->search) ? explode(' ', $request->search) : null;
        $cancellationReasons = app(ParcelCancellationReasonService::class)->listCancellationReasonsForExport($key);

        $data = [
            'data' => $cancellationReasons,
            'search' => $request['search'] ?? null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new ParcelCancellationReasonExport($data), 'Parcel_Cancellation_Reason.csv');
        }
        return Excel::download(new ParcelCancellationReasonExport($data), 'Parcel_Cancellation_Reason.xlsx');
    }
}
