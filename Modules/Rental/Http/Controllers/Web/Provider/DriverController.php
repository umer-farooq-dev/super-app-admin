<?php

namespace Modules\Rental\Http\Controllers\Web\Provider;

use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use App\Rules\EmailAddress;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Entities\TripVehicleDetails;
use Modules\Rental\Entities\VehicleDriver;
use Modules\Rental\Exports\DriverTripExport;
use Modules\Rental\Exports\VehicleDriverExport;
use Modules\Rental\Services\Vehicle\VehicleDriverService;
use App\Services\Zone\ZoneService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The vendor's drivers, managed from the Business sidebar (decision #33, extended to drivers
 * 2026-10-18). A driver belongs to the VENDOR and works in one zone, driving for every Rental
 * provider of theirs there -- so every action is scoped to the vendor, not a provider.
 */
class DriverController extends Controller
{
    public function __construct(
        private readonly VehicleDriverService $vehicleDriverService,
        private readonly TripVehicleDetails $tripVehicleDetails,
        private readonly ZoneService $zoneService,
    ) {
    }

    private function owned(): array
    {
        return ['vendor_id' => StoreContext::vendor()?->id];
    }

    /** Add and edit share one page (rental::provider.driver.form). */
    private function formData(?VehicleDriver $driver = null): array
    {
        return [
            'driver' => $driver,
            'is_edit' => $driver !== null,
            'identity_images' => $driver ? $this->vehicleDriverService->identityImages($driver) : [],
            'zones' => $this->zoneService->getActiveBasicList(),
            'selected_zone_id' => $driver?->zone_id,
        ];
    }

    private const ZONE_RULE = ['required', 'exists:zones,id,status,1'];

    public function list(Request $request): Renderable
    {
        $drivers = $this->vehicleDriverService->getList($this->owned() + [
            'search' => $request->input('search'),
            'status' => $request->has('status') ? (bool) $request->status : null,
        ], ['per_page' => config('default_pagination')]);

        $activeDrivers = (clone $drivers->getCollection())->where('status', 1)->count();
        $inactiveDrivers = (clone $drivers->getCollection())->where('status', 0)->count();
        $totalDrivers = $drivers->total();

        return view('rental::provider.driver.list', compact('drivers', 'totalDrivers', 'activeDrivers', 'inactiveDrivers'));
    }

    public function create(): Renderable
    {
        return view('rental::provider.driver.form', $this->formData());
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'email' => EmailAddress::rules('required', 'vehicle_drivers,email'),
            'phone' => PhoneNumber::rules('required', 'vehicle_drivers,phone'),
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'identity_type' => 'required',
            'identity_number' => 'required',
            'zone_id' => self::ZONE_RULE,
            'image' => ImageFile::rules('required'),
        ]);

        $this->vehicleDriverService->create([
            'vendor_id' => StoreContext::vendor()?->id,
            'zone_id' => $request->zone_id,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'identity_type' => $request->identity_type,
            'identity_number' => $request->identity_number,
            'image_file' => $request->file('image'),
            'identity_files' => $request->file('identity_image') ?? [],
        ]);

        return response()->json(['message' => translate('Added successfully'), 'redirect' => route('vendor.driver.list')]);
    }

    public function details($id): Renderable
    {
        $driver = $this->vehicleDriverService->findById($id, $this->owned() + [
            'storage' => true,
            'relations' => ['storage', 'provider.storage', 'provider.vehicle_reviews'],
        ]);

        abort_if($driver === null, 404);

        // Drivers are vendor-wide now and new ones carry no provider_id (VEN-R27): show the
        // provider this panel is working in, the one the driver drives for here.
        if (! $driver->provider && ($store = StoreContext::store())) {
            $driver->setRelation('provider', $store->loadMissing(['storage', 'vehicle_reviews']));
        }

        $driverTrips = $this->tripVehicleDetails
            ->with([
                'trip.customer',
                'trip.assignedVehicle',
                'trip.trip_details.vehicle.storage',
                'trip.trip_details.tripVehicleDetails',
            ])
            ->where('vehicle_driver_id', $id)
            ->when(request('search'), function ($query) {
                return $query->whereHas('trip', function ($query) {
                    return $query->where('id', request('search'));
                });
            })
            ->latest()->paginate(config('default_pagination'));

        return view('rental::provider.driver.details', compact('driver', 'driverTrips'));
    }

    public function edit($id): Renderable
    {
        $driver = $this->vehicleDriverService->findById($id, $this->owned());

        abort_if($driver === null, 404);

        return view('rental::provider.driver.form', $this->formData($driver));
    }

    public function update(Request $request, $id): JsonResponse
    {
        $driver = $this->vehicleDriverService->findById($id, $this->owned());

        abort_if($driver === null, 404);

        $request->validate([
            'email' => EmailAddress::rules('required', 'vehicle_drivers,email,' . $id),
            'phone' => PhoneNumber::rules('required', 'vehicle_drivers,phone,' . $id),
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'identity_type' => 'required',
            'identity_number' => 'required',
            'zone_id' => self::ZONE_RULE,
            'image' => ImageFile::rules('nullable'),
        ]);

        $this->vehicleDriverService->update($driver, [
            'zone_id' => $request->zone_id,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'identity_type' => $request->identity_type,
            'identity_number' => $request->identity_number,
            'image_file' => $request->file('image'),
            'identity_files' => $request->file('identity_image') ?? [],
            'delete_identity_image' => (array) $request->input('delete_identity_image', []),
        ]);

        return response()->json(['message' => translate('Updated successfully'), 'redirect' => route('vendor.driver.list')]);
    }

    public function status(Request $request, $id): RedirectResponse
    {
        $driver = $this->vehicleDriverService->findById($id, $this->owned());

        if (! $driver) {
            Toastr::error(translate('messages.driver_not_found'));

            return back();
        }

        $this->vehicleDriverService->updateStatus($driver);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function destroy(Request $request, $id): RedirectResponse
    {
        $driver = $this->vehicleDriverService->findById($id, $this->owned());

        if (! $driver) {
            Toastr::error(translate('messages.Failed to delete driver'));

            return back();
        }

        $this->vehicleDriverService->delete($driver);

        Toastr::success(translate('Deleted successfully'));

        if ($request['driver_list']) {
            return redirect()->route('vendor.driver.list');
        }

        return back();
    }

    public function export(Request $request): BinaryFileResponse
    {
        // driver-export.blade.php reads $driver->provider->name.
        $drivers = $this->vehicleDriverService->getList($this->owned() + [
            'search' => $request->input('search'),
            'relations' => ['provider'],
        ], ['per_page' => PHP_INT_MAX])->getCollection();

        $data = [
            'data' => $drivers,
            'search' => $request['search'] ?? null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new VehicleDriverExport($data), 'Drivers.csv');
        }

        return Excel::download(new VehicleDriverExport($data), 'Drivers.xlsx');
    }

    public function tripExport(Request $request): BinaryFileResponse
    {
        // The driver id comes from the query string; only this vendor's driver may be exported.
        $driver = $this->vehicleDriverService->findById($request->id, $this->owned());

        abort_if($driver === null, 404);

        $driverTrips = $this->tripVehicleDetails
            ->where('vehicle_driver_id', $request->id)
            ->when(request('search'), function ($query) {
                return $query->whereHas('trip', function ($query) {
                    return $query->where('id', request('search'));
                });
            })
            ->latest()->get();

        $data = [
            'data' => $driverTrips,
            'search' => $request['search'] ?? null,
        ];

        if ($request['type'] == 'csv') {
            return Excel::download(new DriverTripExport($data), 'DriverTrips.csv');
        }

        return Excel::download(new DriverTripExport($data), 'DriversTrips.xlsx');
    }
}
