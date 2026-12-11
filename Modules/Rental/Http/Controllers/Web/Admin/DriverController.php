<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use App\Rules\EmailAddress;
use App\Rules\PhoneNumber;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\DriverTripExport;
use Modules\Rental\Exports\VehicleDriverExport;
use Modules\Rental\Services\Vehicle\VehicleDriverService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The admin side of a provider's drivers.
 *
 * `VehicleDriverService` has carried the writes since the provider panel's own refactor, so this
 * screen now uses the same `create()`, `update()`, `updateStatus()` and `delete()`; what is admin
 * -only -- the provider lookup a new driver needs, the trip table and the two sheets -- sits beside
 * them under "the admin panel" there (doc section 90).
 *
 * A driver belongs to the **vendor** and works in one zone (decision #33), so creating one here
 * reads both from the provider in the URL rather than from the form.
 */
class DriverController extends Controller
{
    public function __construct(private readonly VehicleDriverService $drivers)
    {
    }

    public function create(): Renderable
    {
        return view('rental::admin.driver.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => EmailAddress::rules('required', 'vehicle_drivers,email'),
            'phone' => PhoneNumber::rules('required', 'vehicle_drivers,phone'),
            // `max:255` matches the columns: without it a longer value was silently truncated,
            // the connection being non-strict (the D-42 family). The provider twin's own rules
            // still lack it -- doc section 14.
            'first_name' => 'required|max:255',
            'last_name' => 'required|max:255',
            'identity_type' => 'required|max:255',
            'identity_number' => 'required|max:255',
        ]);

        $provider = $this->drivers->adminProvider($request->provider_id);

        $this->drivers->create([
            'provider_id' => $request->provider_id,
            'vendor_id' => $provider?->vendor_id,
            'zone_id' => $provider?->zone_id,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'identity_type' => $request->identity_type,
            'identity_number' => $request->identity_number,
            'image_file' => $request->file('image'),
            'identity_files' => $request->file('identity_image') ?? [],
        ]);

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function details($id, Request $request): Renderable
    {
        return view('rental::admin.driver.details', [
            'driver' => $this->drivers->adminFind($id),
            'driverTrips' => $this->drivers->adminTrips($id, $request['search'])
                ->paginate(config('default_pagination')),
        ]);
    }

    public function edit($id): Renderable
    {
        return view('rental::admin.driver.edit', ['driver' => $this->drivers->adminFind($id)]);
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $request->validate([
            'email' => EmailAddress::rules('required', 'vehicle_drivers,email,'.$id),
            'phone' => PhoneNumber::rules('required', 'vehicle_drivers,phone,'.$id),
            // `max:255` matches the columns: without it a longer value was silently truncated,
            // the connection being non-strict (the D-42 family). The provider twin's own rules
            // still lack it -- doc section 14.
            'first_name' => 'required|max:255',
            'last_name' => 'required|max:255',
            'identity_type' => 'required|max:255',
            'identity_number' => 'required|max:255',
        ]);

        $driver = $this->drivers->adminFind($id);

        $this->drivers->update($driver, [
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'identity_type' => $request->identity_type,
            'identity_number' => $request->identity_number,
            'image_file' => $request->file('image'),
            // Posting identity images replaces the stored set, and the old files are deleted --
            // the previous code handed `check_and_delete()` the whole `{img, storage}` row instead
            // of the filename, so nothing was ever removed (defect D-48).
            'identity_files' => $request->file('identity_image') ?? [],
        ]);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function status(Request $request, $id): RedirectResponse
    {
        $driver = $this->drivers->findById($id);

        if (! $driver) {
            Toastr::error(translate('messages.driver_not_found'));

            return back();
        }

        $this->drivers->updateStatus($driver);
        Toastr::success(translate('Updated successfully'));

        return back();
    }

    /**
     * Delete a driver and go back to its provider's driver tab.
     *
     * Two things were wrong here: the image went through `FileStorage::upload()`, which threw
     * before the delete so **nothing was ever deleted** (defect D-46, the third instance), and the
     * redirect put the **driver's** id in the provider slot (defect D-49). The service does the
     * delete, and the provider comes off the row before it goes.
     */
    public function destroy(Request $request, $id): RedirectResponse
    {
        $driver = $this->drivers->findById($id);

        if (! $driver) {
            Toastr::error(translate('messages.Failed to delete driver'));

            return back();
        }

        $providerId = $driver->provider_id;
        $this->drivers->delete($driver);

        Toastr::success(translate('Deleted successfully'));

        return redirect()->route('admin.rental.provider.details', ['id' => $providerId, 'tab' => 'driver']);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->drivers->adminExportRows($request['search']),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new VehicleDriverExport($data), $request['type'] == 'csv' ? 'Drivers.csv' : 'Drivers.xlsx');
    }

    /** The trip sheet. Its xlsx name is `DriversTrips`, with that stray s, as it was. */
    public function tripExport(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->drivers->adminTrips($request->id, $request['search'], export: true)->get(),
            'search' => $request['search'] ?? null,
        ];

        return Excel::download(new DriverTripExport($data),
            $request['type'] == 'csv' ? 'DriverTrips.csv' : 'DriversTrips.xlsx');
    }
}
