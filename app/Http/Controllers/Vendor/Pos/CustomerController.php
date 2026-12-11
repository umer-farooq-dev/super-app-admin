<?php

namespace App\Http\Controllers\Vendor\Pos;

use App\Events\Account\CustomerRegisteredAtPos;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Pos\CustomerStoreRequest;
use App\Services\Customer\UserService;
use App\Services\System\CurrencyService;
use App\Support\Vendor\StoreContext;
use App\Traits\Order\PlaceNewOrderTrait;
use App\Traits\Order\POSDeliveryTypeTrait;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;

/**
 * Who the POS order is for: finding a customer, selecting one, and creating one at the counter.
 *
 * Split out of Vendor/POSController (Phase 3, doc section 26.4). Selecting a customer is not just a
 * lookup — it clears the previous customer's delivery and Pro-member session state, stamps their
 * name onto the address, and re-prices tax and delivery for them. That ordering is load-bearing and
 * is preserved exactly.
 *
 * `Admin/POSController` keeps its own near-twin (`getUserData` 43 lines against this one's 61,
 * `get_customers` 14 against 18); doc section 37.1 records why the two are not converged here.
 */
class CustomerController extends Controller
{
    use PlaceNewOrderTrait;
    use POSDeliveryTypeTrait;

    /** Session keys that belong to whoever was selected before, and must not follow a new customer. */
    private const PREVIOUS_CUSTOMER_KEYS = [
        'address',
        'delivery_type',
        'delivery_type_charge',
        'pos_pro_discount',
        'pos_pro_benefit_type',
        'pos_pro_delivery_offer_type',
        'pos_pro_delivery_percentage',
        'pos_pro_min_order_amount',
        'pos_pro_min_order_status',
    ];

    public function __construct(
        protected UserService $userService,
        protected CurrencyService $currencyService,
    ) {
    }

    /** The picker's options, with the walk-in row first. */
    public function search(Request $request): JsonResponse
    {
        $customers = $this->userService->searchForPos($request['q'])->toArray();
        $customers[] = (object) ['id' => false, 'text' => translate('messages.Walk in customer')];

        return response()->json(array_reverse($customers));
    }

    /** Select a customer, and re-price the order for them. */
    public function select(Request $request): JsonResponse
    {
        if (! $request->customer_id) {
            return response()->json([], 200);
        }

        $user = $this->userService->findWithStorage($request->customer_id);

        if (! $user) {
            return response()->json([], 200);
        }

        $newCustomerId = (int) $request->customer_id;

        if ((int) (Session::get('customer_id') ?? 0) !== $newCustomerId) {
            Session::forget(self::PREVIOUS_CUSTOMER_KEYS);
        }

        Session::put('customer_id', $newCustomerId);
        Session::put('address', $this->addressForCustomer($user));

        $store = StoreContext::store();

        if ($store) {
            $this->setPosCalculatedTax($store);
            $this->refreshPosAddressDeliveryFee($store, $newCustomerId);
        }

        return response()->json([
            'id' => $user->id,
            'customer_name' => $user->f_name.' '.$user->l_name,
            'customer_phone' => $user->phone,
            'customer_wallet' => $this->currencyService->format($user->wallet_balance),
            'customer_image' => $user->image_full_url,
            'view' => view('vendor-views.pos._address', $this->posAddressViewData(Session::get('address')))->render(),
        ], 200);
    }

    public function store(CustomerStoreRequest $request): RedirectResponse
    {
        $customer = $this->userService->createFromPos($request->validated());

        try {
            CustomerRegisteredAtPos::dispatch($customer, 'password');
        } catch (\Exception $ex) {
            Log::error('vendor.pos_controller.customer_store_failed', [
                'error' => $ex->getMessage(),
                'file' => $ex->getFile().':'.$ex->getLine(),
            ]);
        }

        Toastr::success(translate('Added successfully'));

        return back();
    }

    /**
     * The selected customer's name and phone on the delivery address.
     *
     * An address already in session keeps everything else about it — the staff may have set the
     * map pin before picking the customer.
     */
    private function addressForCustomer(mixed $user): array
    {
        $contactName = trim($user->f_name.' '.$user->l_name);
        $contactPhone = (string) ($user->phone ?? '');
        $address = Session::get('address');

        if (is_array($address)) {
            $address['contact_person_name'] = $contactName;
            $address['contact_person_number'] = $contactPhone;

            return $address;
        }

        return [
            'contact_person_name' => $contactName,
            'contact_person_number' => $contactPhone,
            'address_type' => 'delivery',
            'address' => '',
            'floor' => '',
            'road' => '',
            'house' => '',
            'distance' => 0,
            'delivery_fee' => 0,
            'longitude' => '',
            'latitude' => '',
        ];
    }
}
