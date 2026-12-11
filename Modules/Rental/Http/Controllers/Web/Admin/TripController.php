<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use Carbon\Carbon;
use App\Services\Zone\ZoneService;
use App\Models\Store;
use Illuminate\Http\Request;
use App\Traits\Report\ExportRowStreamTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Rental\Entities\Trips;
use Illuminate\Contracts\View\View;
use Brian2694\Toastr\Facades\Toastr;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\Factory;
use Illuminate\Foundation\Application;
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
use Illuminate\Support\Str;

class TripController extends Controller
{
    use ExportRowStreamTrait;


    use TripLogicTrait, TripDetailsPageRelations;
    private Trips $trips;
    private Store $provider;
    private TripDetails $tripDetails;
    private TripVehicleDetails $tripVehicleDetails;

    public function __construct( Trips $trips, TripDetails $tripDetails, TripVehicleDetails $tripVehicleDetails, Store $provider)
    {
        $this->provider = $provider;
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
        $filters = TripListFilter::fromRequest($request);
        $status = $request['status'];

        $this->trips->where(['checked' => 0])->update(['checked' => 1]);

        foreach ($filters['errors'] as $error) {
            Toastr::error($error);
        }

        $trips = TripListFilter::apply($this->trips->with(array_merge(TripListFilter::LIST_RELATIONS, ['provider.storage'])), $filters)
            ->paginate(TripListFilter::perPage($request));

        $total = $trips->total();

        $provider_ids = $filters['provider_ids'];
        $vehicle_ids = $filters['vehicle_ids'];
        $zone_ids = $filters['zone_ids'];
        $from_date = $filters['from_date'];
        $to_date = $filters['to_date'];
        $tripStatus = $filters['trip_statuses'];
        $filterCount = TripListFilter::activeCount($filters);

        $selected_providers = TripListFilter::selectedProviders($provider_ids);
        $selected_vehicles = TripListFilter::selectedVehicles($vehicle_ids);

        return view('rental::admin.trip.list', compact('trips', 'status', 'total', 'provider_ids', 'vehicle_ids', 'zone_ids', 'from_date', 'to_date', 'tripStatus', 'selected_providers', 'selected_vehicles', 'filters', 'filterCount'));
    }

    /**
     * Show the form for creating a new resource.
     * @param $id
     * @return Renderable
     */
    public function details($id): Renderable
    {
        $trip = $this->trips
            ->with(array_merge($this->tripDetailsPageRelations(), [
                'provider' => fn ($query) => $query->with('storage')
                    ->withCount(['trips as completed_trips_count' => fn ($trips) => $trips->where('trip_status', 'completed')]),
            ]))
            ->findOrFail($id);

        $this->primeTripDetailsPageRelations($trip);
        app(TripService::class)->loadAssignableDrivers($trip);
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

        return view('rental::admin.trip.details', compact('trip','is_deleted', 'busyIdentityIds', 'hasDestination'));
    }

    /** Approves the customer's deposit request, with an optional deduction (amount + reason) that goes to the provider. */
    public function approveDeposit(Request $request, $id): RedirectResponse
    {
        $request->validate([
            'deduct' => 'nullable|boolean',
            'deduction_amount' => 'required_if:deduct,1|nullable|numeric|min:0.01',
            'deduction_reason' => 'required_if:deduct,1|nullable|string|max:1000',
        ]);
        $trip = $this->trips->findOrFail($id);
        $deduct = $request->boolean('deduct');

        $refusal = app(TripDepositService::class)->approveClaim(
            $trip,
            $deduct ? (float) $request->input('deduction_amount') : 0,
            $deduct ? $request->input('deduction_reason') : null,
            auth('admin')->id()
        );

        $refusal ? Toastr::error($refusal) : Toastr::success(translate('messages.Deposit request approved'));

        return back();
    }

    /** What completing the trip now adds (extra time, fuel, toll), for the completion dialog. */
    public function settlementPreview(Request $request, $id): JsonResponse
    {
        $trip = $this->trips->findOrFail($id);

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
            $trip = $this->trips->with('trip_details')->findOrFail($id);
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
            'reason_audience' => TripCancelReason::ADMIN,
            'canceled_by' => 'admin',
            'documents_by' => 'admin',
            'approver_id' => auth('admin')->id(),
            'transaction_by' => 'admin',
            'changed_by' => TripStatusChanged::BY_ADMIN,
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
            $trip = $this->trips->with('proDiscount')->findOrFail($id);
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

        $trip = $this->trips->find($request->trip_id);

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
    public function assignDriver(Request $request): JsonResponse|RedirectResponse
    {
        $request->validate([
            'trip_id' => 'required',
            'driver_ids'=>'required',
        ]);

        $trip = $this->trips->find($request->trip_id);
        if(!$trip){
            Toastr::success(translate('No data found'));
            return back();
        }

        if (! app(TripService::class)->takesDrivers($trip)) {
            Toastr::error(translate('messages.A self driven trip has no driver'));
            return back();
        }

        $driver_ids = (array) $request->driver_ids;

        // Only the trip's own active store drivers, one per vehicle row of this trip.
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
        $filters = TripListFilter::fromRequest($request);

        if ($filters['errors']) {
            Toastr::error($filters['errors'][0]);
            return back();
        }

        $trips = TripListFilter::apply($this->trips->with(['customer', 'provider', 'proDiscount']), $filters);

        // Streamed rather than ->get(): hydrating every matching row with its relations at
        // once exhausted the memory limit outright on an unfiltered export. The filter orders by
        // schedule_at then id, a total ordering, so forPage() never duplicates or drops a row at a
        // page boundary. The count is taken once because count() on the LazyCollection re-runs
        // every chunk query.
        $data_count = (clone $trips)->count();

        $providerId = $request->provider_id;
        $fileName = 'trips';

        if ($providerId){
            $providerName = $this->provider->where('id', $providerId)->value('name');
            $fileName = (Str::slug((string) $providerName, '_') ?: 'provider') .'_trips';
            $providerLabel = $providerName;
        }
        $fileName .= '_'.now()->format('Y-m-d');

        $data = [
            'providerId' => $providerId,
            'fileName' => $fileName,
            'providerLabel' => $providerLabel ?? null,
            'data' => $this->streamExportRows($trips),
            'data_count' => $data_count,
            'search' => $filters['search'] ?: null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new TripExport($data), $fileName.'.csv');
        }
        return Excel::download(new TripExport($data), $fileName.'.xlsx');
    }

    /**
     * @param Request $request
     * @param $id
     * @return RedirectResponse
     */

    public function update(Request $request)
    {
        $request->validate([
            'trip_id' => 'required',
        ]);

        $trip = $this->trips->find($request->trip_id);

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
        $pickupLocation = $request->pickup_location  ? json_encode($pickup)  : json_encode($trip->pickup_location);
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
     * @param $id
     * @return View|Application|Factory
     */
    public function generateInvoice($id): View|Application|Factory
    {
        $trip = $this->trips->with('proDiscount')->findOrFail($id);
        return view('rental::admin.trip.invoice', compact('trip'));
    }

    /**
     * @param $id
     * @return string
     */
    public function printInvoice($id): string
    {
        $trip = $this->trips->with('proDiscount')->findOrFail($id);
        return view('rental::admin.trip.invoice-print', compact('trip'))->render();
    }

}
