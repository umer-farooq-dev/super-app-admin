<?php

namespace App\Http\Controllers\Admin;

use App\Events\Account\CustomerStatusChanged;
use App\Models\User;
use App\Models\Order;
use App\Models\Store;
use App\Models\Newsletter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Log;
use App\Exports\CustomerListExport;
use App\Exports\CustomerOrderExport;
use App\Http\Controllers\Controller;
use App\Services\Admin\CustomerPanelService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Pagination\Paginator;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\SubscriberListExport;
use Modules\Builder\Entities\TenantDomainConfig;
use Modules\Rental\Exports\TripExport;


class CustomerController extends Controller
{
    public function __construct(
        protected CustomerPanelService $customerPanelService,
    ) {
    }

    public function customer_list(Request $request)
    {
        $context = $this->customerPanelService->storefrontContext($request->tab, $request->storefront_id);

        return view('admin-views.customer.list', [
            'customers' => $this->customerPanelService->customerList(
                $this->customerFilters($request, $context),
                $request->show_limit,
                $request->page,
            ),
            'tab' => $context['tab'],
            'builder_published' => $context['builder_published'],
            'storefronts' => $context['builder_published']
                ? $this->customerPanelService->storefrontsForFilter($context['published_store_ids'])
                : collect(),
            'publishedStoreLookup' => $context['builder_published']
                ? $this->customerPanelService->storefrontLookup($context['published_store_ids'])
                : [],
            'storefront_id' => $context['storefront_id'],
        ]);
    }

    /**
     * The filter values the list and the export both read -- spelled identically in both, which is
     * why they share one helper and one service query (doc section 66).
     *
     * Both date ranges arrive as `m/d/Y - m/d/Y` and are widened to whole days; everything else is
     * passed through as the request sent it.
     */
    private function customerFilters(Request $request, array $context): array
    {
        $order_date_start = $order_date_end = $join_date_start = $join_date_end = null;

        if ($request->order_date) {
            [$order_date_start, $order_date_end] = explode(' - ', $request->order_date);
            $order_date_start = Carbon::createFromFormat('m/d/Y', $order_date_start)->startOfDay();
            $order_date_end = Carbon::createFromFormat('m/d/Y', $order_date_end)->endOfDay();
        }

        if ($request->join_date) {
            [$join_date_start, $join_date_end] = explode(' - ', $request->join_date);
            $join_date_start = Carbon::createFromFormat('m/d/Y', $join_date_start)->startOfDay();
            $join_date_end = Carbon::createFromFormat('m/d/Y', $join_date_end)->endOfDay();
        }

        return [
            'key' => $request->search ? explode(' ', $request->search) : [],
            'tab' => $context['tab'],
            'storefront_id' => $context['storefront_id'],
            'zone_id' => $request->zone_id ?? null,
            'filter' => $request->filter ?? null,
            'order_wise' => $request->order_wise ?? null,
            'join_date' => $request->join_date,
            'order_date' => $request->order_date,
            'order_date_start' => $order_date_start,
            'order_date_end' => $order_date_end,
            'join_date_start' => $join_date_start,
            'join_date_end' => $join_date_end,
        ];
    }

    public function status(User $customer, Request $request)
    {
        $request->validate([
            'status' => 'required|in:0,1',
        ]);

        $status = (int) $request->status;

        try {
            $this->customerPanelService->setStatus($customer, $status);
        } catch (\Exception $e) {
            Log::error('Customer status update failed for user '.$customer->id.': '.$e->getMessage());

            if ($request->expectsJson()) {
                return response()->json(['message' => translate('messages.Status update failed')], 500);
            }

            Toastr::error(translate('messages.Status update failed'));

            return back();
        }

        CustomerStatusChanged::dispatch($customer, (bool) $status);

        $message = $status
            ? translate('messages.Customer activated successfully')
            : translate('messages.Customer blocked successfully');

        if ($request->expectsJson()) {
            return response()->json(['status' => $status, 'message' => $message]);
        }

        Toastr::success($message);

        return back();
    }

    public function search(Request $request): JsonResponse
    {
        $context = $this->customerPanelService->storefrontContext($request->tab, $request->storefront_id);
        $tab = $context['tab'];
        $publishedStoreLookup = $context['builder_published']
            ? $this->customerPanelService->storefrontLookup($context['published_store_ids'])
            : [];

        $customers = $this->customerPanelService->search(
            explode(' ', $request['search'] ?? ''),
            $tab,
            $context['storefront_id'],
        );

        return response()->json([
            'count' => count($customers),
            'view' => view('admin-views.customer.partials._table', compact('customers', 'tab', 'publishedStoreLookup'))->render(),
        ]);
    }

    public function view(Request $request, $id)
    {
        $customer = $this->customerPanelService->findForScreen($id);

        if (! $customer) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $orderData = $this->customerPanelService->ordersForScreen($id, $request['search']);

        return view('admin-views.customer.customer-view', [
            'customer' => $customer,
            'orders' => $orderData['orders'],
            'total_order_amount' => $orderData['total'],
            'moduleType' => 'normal',
            // Rental trips live in their own table, so the overview counts them separately
            // (null hides the card).
            'rental_trip_count' => $this->customerPanelService->rentalTripCount($id),
        ]);
    }

    public function rentalView(Request $request, $id)
    {
        $customer = $this->customerPanelService->findForScreen($id);

        if (! $customer) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $key = $request['search'];

        return view('admin-views.customer.customer-rental-view', [
            'customer' => $customer,
            // Completed trips only: cancelled or unpaid trips earned nothing.
            'total_trips_amount' => $this->customerPanelService->tripTotalsForScreen($id, $key),
            'trips' => $this->customerPanelService->tripsForScreen($id, $key),
            'moduleType' => 'rental',
        ]);
    }

    public function customer_order_export(Request $request)
    {
        $customer = $this->customerPanelService->findPlain($request->id);

        if (! $customer) {
            Toastr::error(translate('No data found'));

            return back();
        }

        $data = [
            'orders' => $this->customerPanelService->ordersForExport($request->id),
            'customer_id' => $customer->id,
            'customer_name' => $customer->f_name.' '.$customer->l_name,
            'customer_phone' => $customer->phone,
            'customer_email' => $customer->email,
        ];

        // Three ways, not two: with no `type` at all the original downloaded nothing and the
        // screen got an empty 200. Preserved.
        if ($request->type == 'excel') {
            return Excel::download(new CustomerOrderExport($data), 'CustomerOrders.xlsx');
        }

        if ($request->type == 'csv') {
            return Excel::download(new CustomerOrderExport($data), 'CustomerOrders.csv');
        }
    }

    public function customer_trip_export(Request $request)
    {
        $data = [
            'data' => $this->customerPanelService->tripsForExport(
                $request->id,
                explode(' ', $request['search'] ?? ''),
                $request['search'] ?? null,
            ),
            'search' => $request['search'] ?? null,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new TripExport($data), 'CustomerTrips.xlsx');
        }

        if ($request->type == 'csv') {
            return Excel::download(new TripExport($data), 'CustomerTrips.csv');
        }
    }

    public function subscribedCustomers(Request $request)
    {
        [$joinStart, $joinEnd] = $this->subscriberDates($request);
        $key = explode(' ', $request['search'] ?? '');

        $customers = $this->customerPanelService->subscriberList(
            $key, $request->join_date, $joinStart, $joinEnd, $request->filter, $request->show_limit, $request->page,
        );

        return view('admin-views.customer.subscribed-emails', [
            'subscribedCustomers' => $customers,
            'stats' => $this->customerPanelService->subscriberStats($key, $request->join_date, $joinStart, $joinEnd),
            'linkedCustomers' => $this->customerPanelService->linkedCustomers($customers->getCollection()),
        ]);
    }

    /**
     * The sign-up range, as `m/d/Y - m/d/Y`, widened to whole days.
     *
     * @return array{0: mixed, 1: mixed}
     */
    private function subscriberDates(Request $request): array
    {
        if (! $request->join_date) {
            return [null, null];
        }

        [$start, $end] = explode(' - ', $request->join_date);

        return [
            Carbon::createFromFormat('m/d/Y', $start)->startOfDay(),
            Carbon::createFromFormat('m/d/Y', $end)->endOfDay(),
        ];
    }


    public function subscribed_customer_export(Request $request)
    {
        [$joinStart, $joinEnd] = $this->subscriberDates($request);

        // The view reads `customers`; the original passed exactly this one key and nothing else.
        $data = [
            'customers' => $this->customerPanelService->subscriberExport(
                explode(' ', $request['search'] ?? ''),
                $request->join_date, $joinStart, $joinEnd, $request->filter, $request->show_limit,
            ),
        ];

        // Three ways, not two: with no `type` at all the original downloaded nothing and the
        // screen got an empty 200. Preserved.
        if ($request->type == 'excel') {
            return Excel::download(new SubscriberListExport($data), 'Subscribers.xlsx');
        }

        if ($request->type == 'csv') {
            return Excel::download(new SubscriberListExport($data), 'Subscribers.csv');
        }
    }



    public function get_customers(Request $request): JsonResponse
    {
        return response()->json($this->customerPanelService->pickerOptions(
            explode(' ', $request['q'] ?? ''),
            (bool) $request->all,
        ));
    }

    public function settings(): View
    {
        return view('admin-views.customer.settings', [
            'data' => $this->customerPanelService->settingsValues(),
        ]);
    }

    public function update_settings(Request $request)
    {
        if (getEnvMode()== 'demo') {
            Toastr::info(translate('messages.Update option is disable for demo'));
            return back();
        }

        $request->validate([
            'add_fund_bonus'=>'nullable|numeric|max:100|min:0',
            'loyalty_point_exchange_rate'=>'nullable|numeric',
            'ref_earning_exchange_rate'=>'nullable|numeric',
        ]);
            $keys=['guest_checkout_status','toggle_veg_non_veg','wallet_status','wallet_add_refund','add_fund_status','loyalty_point_status','loyalty_point_exchange_rate','loyalty_point_item_purchase_point',
                    'loyalty_point_minimum_point','ref_earning_status','ref_earning_exchange_rate','new_customer_discount_status',
                    'new_customer_discount_amount_type','new_customer_discount_validity_type','new_customer_discount_amount','new_customer_discount_amount_validity',
                    'pro_member_status',
                    'customer_personalization_status',
                    'pharmacy_restock_notification_status',
                ];

        $this->customerPanelService->saveSettings($keys, $request);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function export(Request $request)
    {
        $context = $this->customerPanelService->storefrontContext($request->tab, $request->storefront_id);

        $data = [
            'customers' => $this->customerPanelService->customerExport(
                $this->customerFilters($request, $context),
                $request->show_limit,
            ),
            'filter' => $request->filter ?? null,
            'order_wise' => $request->order_wise ?? null,
            'show_limit' => $request->show_limit ?? null,
            'order_date' => $request->order_date,
            'join_date' => $request->join_date,
            'search' => $request->search ?? null,
        ];

        // Three ways, not two: with no `type` at all the original downloaded nothing and the
        // screen got an empty 200. Preserved.
        if ($request->type == 'excel') {
            return Excel::download(new CustomerListExport($data), 'Customers.xlsx');
        }

        if ($request->type == 'csv') {
            return Excel::download(new CustomerListExport($data), 'Customers.csv');
        }
    }
}
