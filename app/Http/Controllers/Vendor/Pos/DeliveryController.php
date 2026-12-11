<?php

namespace App\Http\Controllers\Vendor\Pos;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Pos\DeliveryAddressRequest;
use App\Services\Zone\DeliveryRuleService;
use App\Support\Vendor\StoreContext;
use App\Traits\Order\PlaceNewOrderTrait;
use App\Traits\Order\POSDeliveryTypeTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

/**
 * Where a POS order is going: the delivery type, the address, and what the zone can price.
 *
 * Split out of the 1,278-line Vendor/POSController (Phase 3, doc section 26.4). Every endpoint here
 * answers the POS screen over ajax, so there is no listing and this extends `Controller` (D1).
 *
 * `Admin/POSController` carries its own near-twin of all five methods -- the admin's
 * `addDeliveryInfo` is 62 lines against this one's 57, `getDeliveryTypes` 21 against 11. They are
 * **not** converged here: doc section 35 records that 23 of the 26 shared POS methods differ, and
 * reconciling a pair is a behaviour decision, not a split.
 */
class DeliveryController extends Controller
{
    use PlaceNewOrderTrait;
    use POSDeliveryTypeTrait;

    /** The delivery options this store can offer, priced for the fee currently in session. */
    public function types(Request $request): JsonResponse
    {
        $store = StoreContext::store();

        $deliveryFee = $request->filled('delivery_fee')
            ? (float) $request->query('delivery_fee')
            : (float) (session('address.delivery_fee') ?? 0);

        return response()->json($this->loadDeliveryTypes(
            (int) ($store?->module_id ?? 0),
            (int) ($store?->zone_id ?? 0),
            $deliveryFee,
            $store ? (bool) $store->sub_self_delivery : null,
            $store?->delivery_time,
        ));
    }

    public function setType(Request $request): JsonResponse
    {
        $this->storeDeliveryType($request);

        return response()->json(['success' => true]);
    }

    /** Home delivery or take away for the POS order being built; only a type the store allows. */
    public function setOrderType(Request $request): JsonResponse
    {
        $type = $request->input('order_type');

        if (! \in_array($type, $this->posOrderTypes(StoreContext::store()), true)) {
            return response()->json(['errors' => [['code' => 'order_type', 'message' => translate('messages.Request type must be home delivery or take away')]]], 403);
        }

        Session::put('order_type', $type);

        // A take away carries no delivery speed; a stale express pick would still be charged.
        if ($type === 'take_away') {
            Session::forget(['delivery_type', 'delivery_type_charge']);
        }

        return response()->json(['success' => true]);
    }

    public function addAddress(DeliveryAddressRequest $request): JsonResponse
    {
        $store = StoreContext::store();

        // The one thing the map cannot price: refuse the save outright when the zone's active
        // delivery rule prices by area or zip code and neither was posted. A client that skipped
        // the picker (or bypassed it entirely) must not be able to save an address the engine
        // can only price at the rule's bare floor.
        if ($store && ! $request->area_id && ! $request->zip_code_id) {
            $coverage = app(DeliveryRuleService::class)->coverageForZone($store->zone_id, $store->module_id);

            if (! empty($coverage['coverage'])) {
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
            'distance' => $request->distance ?? 0,
            'delivery_fee' => $request->delivery_fee ?: 0,
            'longitude' => (string) $request->longitude,
            'latitude' => (string) $request->latitude,
            // Only meaningful for a zone whose active delivery rule prices by area or zip code;
            // DeliveryChargeService ignores whichever one doesn't match the active rule.
            'area_id' => $request->area_id ?: null,
            'zip_code_id' => $request->zip_code_id ?: null,
        ];

        $request->session()->put('address', $address);

        // Saving a delivery address means home delivery, as it always did -- now said out loud.
        if (\in_array('delivery', $this->posOrderTypes($store), true)) {
            $request->session()->put('order_type', 'delivery');
        }

        // Re-price server-side against the store's zone/module now that a delivery address
        // exists, so a surge active on this zone is reflected in the fee and its tooltip note
        // rather than only appearing after the next customer-change recompute.
        if ($store) {
            $this->refreshPosAddressDeliveryFee($store, $request->user_id ?: Session::get('customer_id'));
            $address = Session::get('address');
        }

        return response()->json([
            'data' => $address,
            'view' => view('vendor-views.pos._address', $this->posAddressViewData($address))->render(),
        ]);
    }

    /** What the zone's active delivery rule prices by, so the picker knows what to ask for. */
    public function coverage(Request $request): JsonResponse
    {
        $store = StoreContext::store();

        if (! $store) {
            return response()->json(['type' => null, 'coverage' => []]);
        }

        return response()->json(app(DeliveryRuleService::class)->coverageForZone($store->zone_id, $store->module_id));
    }

    /**
     * The delivery charge quote for a distance, area or zip, as the cart summary asks for it.
     *
     * Moved here from POSController with the cart slice (doc section 41): it is a delivery-fee
     * question, and `calculatePosDeliveryFee()` is already on the trait this controller uses.
     * Route name `vendor.pos.extra_charge` is unchanged.
     */
    public function extraCharge(Request $request): JsonResponse
    {
        $distance_data = $request->distancMileResult ?? 1;
        $store         = StoreContext::store();

        $delivery_calc = $this->calculatePosDeliveryFee(
            $store,
            $distance_data,
            $request->area_id,
            $request->zip_code_id,
        );

        // The plain base+surge quote -- a Pro customer's discount is applied once, as the last
        // step, only in the cart summary and at order placement (see
        // PlaceNewOrderTrait::calculatePosDeliveryFee()'s own docblock).
        return response()->json($delivery_calc['original_delivery_charge'], 200);
    }
}
