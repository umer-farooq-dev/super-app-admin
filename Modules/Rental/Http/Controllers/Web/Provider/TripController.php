<?php

namespace Modules\Rental\Http\Controllers\Web\Provider;

use App\Services\Zone\ZoneService;
use Illuminate\Http\Request;
use App\Support\Vendor\StoreContext;
use Illuminate\Support\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Rental\Entities\Trips;
use Brian2694\Toastr\Facades\Toastr;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\RedirectResponse;
use Modules\Rental\Exports\TripExport;
use Modules\Rental\Entities\TripDetails;
use Modules\Rental\Traits\TripLogicTrait;
use Illuminate\Contracts\Support\Renderable;
use Modules\Rental\Entities\TripVehicleDetails;
use Modules\Rental\Traits\TripDetailsPageRelations;
use Modules\Rental\Events\TripPaymentStatusChanged;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Services\Trip\RentalCustomerDocumentService;
use Modules\Rental\Services\Trip\TripDepositService;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Services\Trip\TripCancelReasonService;
use Modules\Rental\Entities\TripCancelReason;
use Modules\Rental\Services\Trip\TripSettlementService;
use Modules\Rental\Services\Trip\TripListFilter;
use Modules\Rental\Services\Provider\ProviderPanelService;
use Modules\Rental\Support\RentalTripPresenter;

class TripController extends Controller
{

    use TripLogicTrait, TripDetailsPageRelations;
    private Trips $trips;
    private TripDetails $tripDetails;
    private TripVehicleDetails $tripVehicleDetails;

    public function __construct( Trips $trips, TripDetails $tripDetails, TripVehicleDetails $tripVehicleDetails)
    {
        $this->trips = $trips;
        $this->tripDetails = $tripDetails;
        $this->tripVehicleDetails = $tripVehicleDetails;
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return Renderable
     */
    public function list(Request $request): Renderable
    {
        $filters = TripListFilter::fromRequest($request, StoreContext::id());
        $status = $request['status'];

        $this->trips->where(['checked' => 0,'provider_id' => StoreContext::id()])->update(['checked' => 1]);

        foreach ($filters['errors'] as $error) {
            Toastr::error($error);
        }

        $trips = TripListFilter::apply($this->trips->with(TripListFilter::LIST_RELATIONS), $filters)
            ->paginate(TripListFilter::perPage($request));

        $this->shareProvider($trips);

        $total = $trips->total();
        $filterCount = TripListFilter::activeCount($filters);

        return view('rental::provider.trip.list', compact('trips', 'status', 'total', 'filters', 'filterCount'));

    }

    /**
     * Give a trip the Store instance the query was already filtered by.
     *
     * Every method here scopes to provider_id = get_store_id(), so `$trip->provider` is
     * always the authenticated vendor's Store — the one already hydrated by the auth guard.
     * Letting the views lazy-load it re-ran that Store's translate and storage scopes.
     */
    private function shareProvider($trips): void
    {
        $provider = StoreContext::store();

        if (! $provider) {
            return;
        }

        foreach (is_iterable($trips) ? $trips : [$trips] as $trip) {
            $trip?->setRelation('provider', $provider);
        }
    }

    /**
     * Show the form for creating a new resource.
     * @param $id
     * @return Renderable
     */
    public function details($id): Renderable
    {
        $trip = $this->trips
            ->where(['provider_id' => StoreContext::id()])
            ->with($this->tripDetailsPageRelations())
            ->findOrFail($id);
        $this->shareProvider($trip);
        // The assign-driver modal lists the drivers who may drive for this provider.
        app(TripService::class)->loadAssignableDrivers($trip);
        $this->primeTripDetailsPageRelations($trip);
        // The assign-driver modal leaves out drivers out on an overlapping trip (assignment refuses them too).
        app(TripService::class)->hideBusyDrivers($trip);

        // Units out on an overlapping trip stay out of the assign list (assignment refuses them too).
        $busyIdentityIds = $trip->trip_status === 'confirmed' ? app(TripService::class)->busyIdentityIds($trip) : [];

        $is_deleted = 0;

        $trip->trip_details->each(function ($details) use (&$is_deleted) {
            if (!$details->vehicle) {
                $is_deleted = 1;
            }
        });

        // Time-based trips (hourly/day wise/monthly) and self-driven trips have no destination leg
        // -- a pickup-only trip whose draft still carried a stale destination_location must not
        // show it as if it were a real route.
        $hasDestination = $trip->driven_by !== \Modules\Rental\Support\RentalTripTypes::SELF
            && ! in_array($trip->trip_type, \Modules\Rental\Support\RentalTripTypes::TIME_TYPES, true)
            && filled(trim((string) data_get($trip->destination_location, 'location_name')));

        // The provider card's "Trip served": the provider's completed trips.
        $providerTripsServed = app(ProviderPanelService::class)->tripStatusCounts(StoreContext::id())->get('completed', 0);

        return view('rental::provider.trip.details', compact('trip','is_deleted', 'busyIdentityIds', 'hasDestination', 'providerTripsServed') + RentalTripPresenter::detailLabels($trip));
    }

    /** What completing the trip now adds (extra time, fuel, toll), for the completion dialog. */
    public function settlementPreview(Request $request, $id): JsonResponse
    {
        $trip = $this->trips->where(['provider_id' => StoreContext::id()])->findOrFail($id);

        $settlement = app(TripSettlementService::class);
        if ($refusal = $settlement->returnTimeRefusal($trip, $request->input('returned_at'))) {
            return response()->json(['message' => $refusal['message']], 422);
        }

        return response()->json($settlement->preview($trip, $request->only(['returned_at', 'fuel_cost', 'toll_cost'])));
    }

    /**
     * @param $id
     * @param $status
     * @return RedirectResponse
     */

    public function status($id, $status): RedirectResponse
    {
        try {
            $trip = $this->trips->where(['provider_id' => StoreContext::id()])->findOrFail($id);
        } catch (\Exception $e) {
            // A trip this panel cannot see has always been a toast and a redirect, never a 404.
            Toastr::error(translate('Something wrong'));

            return back();
        }

        if ($error = app(TripService::class)->panelUpdateStatus($trip, $status, $this->tripActor(), request()->only(['cancellation_reason', 'cancellation_note', 'returned_at', 'fuel_cost', 'toll_cost', 'settlement_note']))) {
            Toastr::error($error['message']);

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    /**
     * Who this panel is, wherever the two panels' shared trip writes differ: which cancellation
     * reason list applies, the name recorded against a cancellation, the document approver, the
     * transaction's actor, and who the status event names (null means the provider itself, which
     * is not notified about its own change).
     */
    private function tripActor(): array
    {
        return [
            'reason_audience' => TripCancelReason::PROVIDER,
            'canceled_by' => 'vendor',
            'documents_by' => 'vendor',
            'approver_id' => null,
            'transaction_by' => 'vendor',
            'changed_by' => null,
        ];
    }

    /**
     * @param $id
     * @param $status
     * @return RedirectResponse
     */
    public function paymentStatus($id, $status): RedirectResponse
    {
        try {
            $trip = $this->trips->where(['provider_id' => StoreContext::id()])->findOrFail($id);
        } catch (\Exception $e) {
            Toastr::error(translate('Something wrong'));

            return back();
        }

        if ($outcome = app(TripService::class)->panelUpdatePaymentStatus($trip, $status, $this->tripActor())) {
            $outcome['level'] === 'success'
                ? Toastr::success($outcome['message'])
                : Toastr::error($outcome['message']);

            return back();
        }

        Toastr::success(translate('Updated successfully'));

        return back();
    }


    /**
     * @param Request $request
     * @return JsonResponse|RedirectResponse
     */
    public function assignVehicle(Request $request): \Illuminate\Http\JsonResponse|RedirectResponse
    {
        $request->validate([
            'trip_id' => 'required',
            'vehicle_identity_ids'=>'required|array',
            'vehicle_id'=>'required',
            'details_id'=>'required',
        ]);

        $trip = $this->trips
            ->where(['provider_id' => StoreContext::id()])
            ->find($request->trip_id);

        if(!$trip){
            Toastr::error(translate('No data found'));
            return back();
        }

        // The rules (confirmed trip, units of this line's vehicle and the trip's store, exactly the
        // booked quantity, none out on an overlapping trip) are the vendor API's, in TripService.
        $tripService = app(TripService::class);
        $identityIds = (array) $request->vehicle_identity_ids;

        if ($refusal = $tripService->vehicleAssignmentRefusal($trip, $request->vehicle_id, $request->details_id, $identityIds)) {
            Toastr::error($refusal);
            return back();
        }

        $rows = $tripService->assignVehicles($trip, [
            'vehicle_id' => $request->vehicle_id,
            'trip_details_id' => $request->details_id,
            'vehicle_identity_ids' => $identityIds,
        ]);

        if ($rows === null) {
            Toastr::error(translate('No data found'));
            return back();
        }

        Toastr::success(translate('messages.Trip vehicle assigned successfully'));
        return back();
    }

    /**
     * @param Request $request
     * @return JsonResponse|RedirectResponse
     */
    public function assignDriver(Request $request): RedirectResponse
    {
        $request->validate([
            'trip_id' => 'required',
            'driver_ids'=>'required',
        ]);

        $trip = $this->trips
        ->where(['provider_id' => StoreContext::id()])
        ->find($request->trip_id);
        if(!$trip){
            Toastr::error(translate('No data found'));
            return back();
        }

        if (! app(TripService::class)->takesDrivers($trip)) {
            Toastr::error(translate('messages.A self driven trip has no driver'));
            return back();
        }

        $driver_ids = (array) $request->driver_ids;

        // Only this store's active drivers, one per vehicle row of this trip; another store's driver
        // would also show up, with their contact details, on this trip's page.
        if ($refusal = app(TripService::class)->driverAssignmentRefusal($trip, $driver_ids)) {
            Toastr::error($refusal);
            return back();
        }

        // Saved through the service so the customer hears about the assignment (and the rows stay this trip's).
        if (app(TripService::class)->assignDrivers($trip, $driver_ids) === null) {
            Toastr::error(translate('No data found'));
            return back();
        }

        Toastr::success(translate('messages.Trip driver assigned successfully'));
        return back();
    }

    /**
     * @param Request $request
     * @return mixed
     */
    public function export(Request $request): mixed
    {
        $filters = TripListFilter::fromRequest($request, StoreContext::id());

        if ($filters['errors']) {
            Toastr::error($filters['errors'][0]);
            return back();
        }

        $trips = TripListFilter::apply($this->trips->with(['customer', 'proDiscount']), $filters)->get();
        $this->shareProvider($trips);

        $fileName = 'trips_'.now()->format('Y-m-d');
        $data = [
            'data' => $trips,
            'fileName' => $fileName,
            'search' => $filters['search'] ?: null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new TripExport($data), $fileName.'.csv');
        }
        return Excel::download(new TripExport($data), $fileName.'.xlsx');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function update(Request $request)
    {
        $request->validate([
            'trip_id' => 'required',
        ]);

        $trip = $this->trips
        ->where(['provider_id' => StoreContext::id()])
        ->find($request->trip_id);

        if (!$trip) {
            return response()->json(['success' => false,
            'message' => translate('No data found')], 400);
        }

        if (in_array($trip->trip_status, ['completed', 'canceled'])) {
            return response()->json(['success' => false,
            'message' => translate('messages.You can not edit this')], 400);
        }

        $pickup = [
            'lat' => $request->pickup_lat ??  $trip->pickup_location['lat']?? null,
            'lng' => $request->pickup_lng ?? $trip->pickup_location['lng']??null,
            'location_name' => $request->pickup_location ?? $trip->pickup_location['location_name']?? null,
        ];

        $zones = [];
        if (data_get($pickup, 'lat')  && data_get($pickup, 'lng')) {
            $zones = app(ZoneService::class)->findIdsByCoordinates(data_get($pickup, 'lat'), data_get($pickup, 'lng'));
        }

        if (!empty($trip?->provider?->pickup_zone_id)) {
            $pickup_zone_id = is_string($trip->provider->pickup_zone_id)
                ? (array) json_decode($trip->provider->pickup_zone_id, true)
                : (array) $trip->provider->pickup_zone_id;
        } else {
            $pickup_zone_id = [];
        }

        if (count($zones) > 0 &&  count($pickup_zone_id) > 0 &&  empty(array_intersect($pickup_zone_id, $zones)) == true) {
            return response()->json(['success' => false,
            'message' => translate('messages.Pickup location is out of zone')], 400);
        }

        $destination = [
            'lat' => $request->destination_lat ??  $trip->destination_location['lat'] ?? null,
            'lng' => $request->destination_lng ??  $trip->destination_location['lng'] ?? null,
            'location_name' => $request->destination_location ??  $trip->destination_location['location_name'] ?? null,
        ];

        $destinationLocation = $request->destination_location ? json_encode($destination) :json_encode($trip->destination_location);

        $pickupLocation = $request->pickup_location  ? json_encode($pickup)   : json_encode($trip->pickup_location);



        $scheduleAt = $request->schedule_at ? Carbon::parse($request->schedule_at) : Carbon::parse($trip->schedule_at);

        $estimatedHours = $request->estimated_hours ?? $trip->estimated_hours;
        $distance = $trip->distance;

        if($request->distance && is_string($request->distance)){
            // Kilometres; a decimal point is kept ("12.3 km" used to become 123).
            $distance = (float) preg_replace('/[^\d.]/', '', str_replace(',', '', $request->distance));
        }
        $scheduled = $request->scheduled ?? $trip->scheduled;

        $estimatedTripEndTime = self::editedEndTime($trip, $scheduleAt, $estimatedHours, $request->destination_time);

        $vehicleQuantities = array_combine($request->vehicle_ids, $request->quantities);
        $modifiedPrices = array_combine($request->vehicle_ids, $request->prices);

        $data = [
            'destinationLocation' => $destinationLocation,
            'pickupLocation' => $pickupLocation,
            'scheduleAt' => $scheduleAt,
            'estimatedHours' => $estimatedHours,
            'distance' => $distance,
            'scheduled' => $scheduled,
            'estimatedTripEndTime' => $estimatedTripEndTime,
            'vehicleQuantities' => $vehicleQuantities,
            'modifiedPrices' => $modifiedPrices,
            'taxPercentage' => $trip?->provider?->tax,
            'quantityUpdate' => $request->quantityUpdate,
            'updateDistance' => $request->update_distance ?? null,

        ];

            $calculationData = $this->getUpdatedTrip($request, $trip, $data, $request->update == 1 ? true : false);
            if (is_array($calculationData) && isset($calculationData['errors'])) {
                return response()->json(['success' => false, 'message' => $calculationData['errors']], 400);
            }
            if ($request->update == 1) {
                return response()->json(['status' => 'updated',  'message' =>translate('Updated successfully'), ], 200);
            } else{
                return response()->json([
                    'success' => true,
                    'status' => 'success',
                    'details' =>$calculationData['details'],
                    'subTotal' => round($calculationData['subTotal'], config('round_up_to_digit')),
                    'grandTotal' => round($calculationData['tripAmount'], config('round_up_to_digit')),
                    'refBonus' => round($calculationData['refBonus'], config('round_up_to_digit')),
                    'discount' => round($calculationData['discount'], config('round_up_to_digit')),
                    'couponDiscount' => round($calculationData['couponDiscount'], config('round_up_to_digit')),
                    'proDiscount' => round($calculationData['proDiscount'] ?? 0, config('round_up_to_digit')),
                    'taxAmount' => round($calculationData['taxAmount'], config('round_up_to_digit')),
                    'taxStatus' => $calculationData['taxStatus'],
                    'additionalCharge' => round($calculationData['additionalCharge'], config('round_up_to_digit')),
                ]);
            }
            return response()->json(['success' => false], 400);
    }


    /**
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     */



    public function generateInvoice($id)
    {
        $trip = $this->trips->where(['provider_id' => StoreContext::id()])->with('proDiscount')->findOrFail($id);
        $this->shareProvider($trip);
        return view('rental::provider.trip.invoice', compact('trip'));
    }
    public function printInvoice($id)
    {
        $trip = $this->trips->where(['provider_id' => StoreContext::id()])->with('proDiscount')->findOrFail($id);
        $this->shareProvider($trip);
        return view('rental::provider.trip.invoice-print', compact('trip'))->render();
    }

}
