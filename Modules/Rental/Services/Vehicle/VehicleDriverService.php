<?php

namespace Modules\Rental\Services\Vehicle;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\TripVehicleDetails;
use Modules\Rental\Entities\VehicleDriver;
use App\Support\Storage\FileStorage;

class VehicleDriverService extends BaseService
{

    private const IMAGE_DIR = 'driver/';

    private const DEFAULT_IMAGE = 'def.png';

    private const TRIP_COUNTS = [
        'trips',
        'completedTrips as total_trip_completed',
        'canceledTrips as total_trip_canceled',
        'ongoingTrips as total_trip_ongoing',
    ];

    /**
     * A driver belongs to the VENDOR and works in one zone, driving for every Rental provider of
     * theirs there (decision #33, extended to drivers 2026-10-18). `provider_id` filters to the
     * drivers one provider may use; `vendor_id` to the vendor's own, as the Business level lists.
     */
    private function ownedQuery(array $filters): mixed
    {
        return VehicleDriver::query()
            ->when(isset($filters['provider_id']), fn ($query) => $query->forStore($filters['provider_id']))
            ->when(isset($filters['vendor_id']), fn ($query) => $query->forVendor($filters['vendor_id']));
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->ownedQuery($filters)
            ->withStorage()
            ->with($filters['relations'] ?? [])
            ->withCount(self::TRIP_COUNTS)
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(
                fn ($group) => $this->matchDriver($group, $search)
            ))
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function findById(mixed $id, array $options = []): ?VehicleDriver
    {
        return $this->ownedQuery($options)
            ->when($options['storage'] ?? false, fn ($query) => $query->withStorage())
            ->withCount($options['counts'] ?? [])
            ->with($options['relations'] ?? [])
            ->find($id);
    }

    public function find(mixed $id, mixed $vendorId): ?VehicleDriver
    {
        return $this->findById($id, [
            'storage' => true,
            'vendor_id' => $vendorId,
            'counts' => self::TRIP_COUNTS,
            'relations' => ['trips.trip'],
        ]);
    }

    public function findForVendor(mixed $id, mixed $vendorId): ?VehicleDriver
    {
        return $this->findById($id, ['vendor_id' => $vendorId]);
    }

    /**
     * The vendor's approved Rental providers. Drivers are not assigned to these: each one drives
     * for every provider here in their zone.
     */
    public function eligibleProviders(mixed $vendorId): Collection
    {
        return Store::withoutGlobalScopes()
            ->where('vendor_id', $vendorId)
            ->withModuleType('rental')
            ->approved()
            ->get(['id', 'name', 'zone_id']);
    }

    public function create(array $data): VehicleDriver
    {
        return DB::transaction(function () use ($data) {
            $driver = new VehicleDriver();
            $driver->vendor_id = $data['vendor_id'] ?? null;
            $driver->zone_id = $data['zone_id'];
            // The admin screen creates a driver against one provider (doc section 90); the
            // provider panel passes no `provider_id` and the column stays as it was.
            if (array_key_exists('provider_id', $data)) {
                $driver->provider_id = $data['provider_id'];
            }
            $this->fill($driver, $data);
            $driver->image = $data['image_file']
                ? FileStorage::upload(self::IMAGE_DIR, $data['image_file'])
                : self::DEFAULT_IMAGE;
            $driver->identity_image = json_encode($this->uploadIdentityImages($data['identity_files'] ?? []));
            $driver->save();

            return $driver;
        });
    }

    public function update(VehicleDriver $driver, array $data): VehicleDriver
    {
        $image = $data['image_file']
            ? FileStorage::update(self::IMAGE_DIR, $driver->image, $data['image_file'])
            : $driver->image;
        // The panel's form keeps what is stored, minus the images removed one by one, plus any
        // new uploads. The vendor app sends no `delete_identity_image` and replaces the set.
        $identityImage = match (true) {
            array_key_exists('delete_identity_image', $data) => json_encode($this->mergeIdentityImages($driver, $data)),
            (bool) $data['identity_files'] => json_encode($this->replaceIdentityImages($driver, $data['identity_files'])),
            default => $driver->identity_image,
        };

        return DB::transaction(function () use ($driver, $data, $image, $identityImage) {
            $this->fill($driver, $data);
            $driver->image = $image;
            $driver->identity_image = $identityImage;

            $driver->zone_id = $data['zone_id'] ?? $driver->zone_id;
            $driver->save();

            return $driver;
        });
    }

    public function updateStatus(VehicleDriver $driver): VehicleDriver
    {
        $driver->update(['status' => ! $driver->status]);

        return $driver;
    }

    public function delete(VehicleDriver $driver): bool
    {
        $image = $driver->image;

        $deleted = DB::transaction(function () use ($driver) {
            $driver->translations()->delete();

            return (bool) $driver->delete();
        });

        if ($deleted && $image) {
            FileStorage::delete(self::IMAGE_DIR, $image);
        }

        return $deleted;
    }

    private function fill(VehicleDriver $driver, array $data): void
    {
        $driver->first_name = $data['first_name'];
        $driver->last_name = $data['last_name'];
        $driver->email = $data['email'];
        $driver->phone = $data['phone'];
        $driver->identity_type = $data['identity_type'];
        $driver->identity_number = $data['identity_number'];
    }

    private function uploadIdentityImages(array $files): array
    {
        $rows = [];

        foreach (array_filter($files) as $file) {
            $rows[] = ['img' => FileStorage::upload(self::IMAGE_DIR, $file), 'storage' => FileStorage::getDisk()];
        }

        return $rows;
    }

    private function replaceIdentityImages(VehicleDriver $driver, array $files): array
    {
        foreach ($this->identityImageNames($driver) as $name) {
            FileStorage::delete(self::IMAGE_DIR, $name);
        }

        return $this->uploadIdentityImages($files);
    }

    /** The stored identity images, each a name or an {img, storage} row. */
    public function identityImages(VehicleDriver $driver): array
    {
        $stored = is_array($driver->identity_image)
            ? $driver->identity_image
            : json_decode((string) $driver->identity_image, true);

        return array_values($stored ?: []);
    }

    private function mergeIdentityImages(VehicleDriver $driver, array $data): array
    {
        $removed = array_map('strval', (array) ($data['delete_identity_image'] ?? []));
        $kept = [];

        foreach ($this->identityImages($driver) as $image) {
            $name = is_array($image) ? ($image['img'] ?? '') : $image;

            if (in_array((string) $name, $removed, true)) {
                FileStorage::delete(self::IMAGE_DIR, $name);
            } else {
                $kept[] = $image;
            }
        }

        return array_merge($kept, $this->uploadIdentityImages((array) ($data['identity_files'] ?? [])));
    }

    private function identityImageNames(VehicleDriver $driver): array
    {
        $stored = is_array($driver->identity_image)
            ? $driver->identity_image
            : json_decode((string) $driver->identity_image, true);

        return collect($stored ?: [])
            ->map(fn ($row) => is_array($row) ? ($row['img'] ?? null) : $row)
            ->filter()
            ->all();
    }

    private function matchDriver(mixed $group, string $search): void
    {
        foreach (array_filter(explode(' ', $search), fn ($token) => $token !== '') as $token) {
            $group->orWhere('first_name', 'like', "%{$token}%")
                ->orWhere('last_name', 'like', "%{$token}%")
                ->orWhere('email', 'like', "%{$token}%")
                ->orWhere('phone', 'like', "%{$token}%");
        }
    }

    // ================================================================= the admin panel
    //
    // `Web/Admin/DriverController` (doc section 90). The provider panel's twin has used the
    // methods above since its own refactor; these are the three things only the admin screen does.

    /**
     * The provider a driver is being created for, which supplies the two columns a driver needs
     * beyond the form: the vendor it belongs to and the zone it works in (decision #33).
     *
     * `withoutGlobalScopes()` because the admin creates drivers for providers the storefront
     * scopes would hide, and a provider id that is not there simply leaves both null -- which is
     * what this screen has always stored.
     */
    public function adminProvider(mixed $providerId): ?Store
    {
        return Store::withoutGlobalScopes()->whereKey($providerId)->first(['id', 'vendor_id', 'zone_id']);
    }

    /** One driver for the admin's details and edit screens, with the provider panel it prints. */
    public function adminFind(mixed $id): VehicleDriver
    {
        return VehicleDriver::withStorage()
            ->with(['provider.storage', 'provider.vehicle_reviews'])
            ->findOrFail($id);
    }

    /**
     * One driver's trips, for the details table and its sheet.
     *
     * The search matches the **trip id** exactly, through `whereHas`, which is how the screen's box
     * works. The screen eager-loads what its table prints and the sheet a little less.
     *
     * Two things about the screen's eager loads, both of which made it a 500 for every driver that
     * had at least one trip -- it rendered only for drivers with none:
     *
     *  - `trip.user_info` was asked for and `user_info` is a **column** on `trips`, not a relation,
     *    so it threw `RelationNotFoundException` (defect D-50). The Blade reads
     *    `$trip->user_info['contact_person_name']`, which the column gives it;
     *  - `trip.assignedVehicle`, `trip.trip_details.vehicle.storage` and
     *    `trip.trip_details.tripVehicleDetails` are what the Blade actually reads -- the assigned
     *    count, each detail's vehicle thumbnail and its own car count -- and **none** of them was
     *    loaded, so with lazy loading disabled the first printed row threw (defect D-51).
     */
    public function adminTrips(mixed $driverId, mixed $search, bool $export = false)
    {
        return TripVehicleDetails::query()
            ->with($export
                ? ['trip.customer', 'trip.provider']
                : [
                    'trip.customer',
                    'trip.assignedVehicle',
                    'trip.trip_details.vehicle.storage',
                    'trip.trip_details.tripVehicleDetails',
                ])
            ->where('vehicle_driver_id', $driverId)
            ->when($search, fn ($query) => $query->whereHas('trip', fn ($trip) => $trip->where('id', $search)))
            ->latest();
    }

    /**
     * The driver sheet's rows.
     *
     * The search loop keeps empty tokens, so `?search=` yields a `LIKE '%%'` that matches
     * everything -- the same shape the screen has always had, and not `matchDriver()` above, which
     * drops them and groups the clause.
     */
    public function adminExportRows(mixed $search): Collection
    {
        return VehicleDriver::with(['provider'])
            ->when($search !== null, function ($query) use ($search) {
                foreach (explode(' ', (string) $search) as $token) {
                    $query->orWhere('first_name', 'LIKE', '%'.$token.'%')
                        ->orWhere('last_name', 'LIKE', '%'.$token.'%');
                }
            })
            ->latest()
            ->get();
    }

    /** True when the driver may drive for the given store (the provider may message them). */
    public function canChatWithDriver($storeId, $driverId)
    {
        return VehicleDriver::forStore($storeId)->whereKey($driverId)->exists();
    }
}
