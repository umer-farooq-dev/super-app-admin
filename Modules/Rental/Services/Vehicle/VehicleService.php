<?php

namespace Modules\Rental\Services\Vehicle;

use Illuminate\Database\Eloquent\Builder;
use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Services\BaseService;
use App\Traits\Customer\PersonalizationTrait;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Support\Cache\ApiCache;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\TripDetails;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Entities\VehicleReview;
use Modules\Rental\Entities\VehiclePrice;
use Modules\Rental\Entities\VehicleIdentity;
use Modules\Rental\Entities\VehicleSeoData;
use Modules\Rental\Support\RentalTripTypes;
use Modules\Rental\Support\VehiclePricingInput;
use App\Support\Storage\FileStorage;
use Illuminate\Http\Request;

class VehicleService extends BaseService
{
    use PersonalizationTrait;
    private const IMAGE_DIR = 'vehicle/';
    private const DEFAULT_THUMBNAIL = 'def.png';
    private const VENDOR_RELATIONS = [
        'vehicleIdentities', 'provider', 'category', 'brand', 'translations',
        'storage', 'category.storage', 'brand.storage',
    ];
    private const SUGGESTION_LIMIT = 10;
    /** `driven_by` for listings that show every vehicle a customer can book, whichever way it's driven. */
    public const ANY = 'any';
    private const FORMATTER_RELATIONS = ['storage', 'provider.storage', 'provider.storeConfig', 'prices'];
    /** Trips still running or about to: a vehicle they reference can't be deleted. */
    public const OPEN_TRIP_STATUSES = ['pending', 'confirmed', 'ongoing', 'processing', 'waiting', 'payment_failed'];

    /**
     * Lowest enabled driver-driven rate per type, for the app's price slider. `distance` is the
     * one-way rate: the key builds released before the flow split read.
     */
    public function getMinimumPrices(): array
    {
        $minimum = fn (string $type) => ApiCache::remember(
            'vehicle_price',
            "min_conf_driver_{$type}",
            fn () => $this->enabledPrices(RentalTripTypes::DRIVER, $type)->min('price')
        );

        return [
            'distance' => $minimum(RentalTripTypes::ONE_WAY),
            'hourly' => $minimum(RentalTripTypes::HOURLY),
            'day_wise' => $minimum(RentalTripTypes::DAY_WISE),
            'monthly' => $minimum(RentalTripTypes::MONTHLY),
            'round_way' => $minimum(RentalTripTypes::ROUND_WAY),
        ];
    }
    public function getTopRatedList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $query = Vehicle::active()
            ->tap(fn ($builder) => $this->scopeToZones($builder, $filters['zone_id'] ?? []))
            ->with([
                'provider' => $this->listProvider(),
                'provider.discount' => fn ($discount) => $discount->validate(),
            ])
            ->withCount('vehicleIdentities as total_vehicle_count')
            // Driver-driven, or self-driven while it can be booked: a self-only vehicle isn't
            // listed when no one could book it.
            ->tap(fn ($builder) => $this->applyListingFlows($builder, array_merge($filters, [
                'driven_by' => $filters['driven_by'] ?? self::ANY, 'trip_type' => null, 'min_price' => 0, 'max_price' => null,
            ])))
            ->orderBy('avg_rating', 'desc')
            ->orderBy('total_trip', 'desc')
            ->latest()
            ->orderBy('vehicles.id', 'desc');

        $query = $this->personalise($query, $filters);

        return $this->loadListRelations($query->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)));
    }
    public function getSearchList(array $filters = [], array $paginate = []): array
    {
        $data = $this->searchQueryWithPrices($filters);

        return [
            'vehicles' => $this->loadListRelations($data['vehicles']->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate))),
            'max_price' => $data['max_price'],
            'min_price' => $data['min_price'],
        ];
    }
    /**
     * The customer search as a query the caller limits and loads — for a handful of rows rather
     * than a page. Same filters and sort as getSearchList(), without its counts or price range.
     */
    public function customerSearchQuery(array $filters): Builder
    {
        $query = $this->searchBaseQuery($filters);
        $this->applySorting($query, $filters);

        return $query;
    }
    public function getSuggestionList(array $filters = []): array
    {
        return Vehicle::active()
            ->tap(fn ($builder) => $this->scopeToZones($builder, $filters['zone_id'] ?? []))
            ->with('brand:id,name')
            ->tap(fn ($builder) => $this->applyListingFlows($builder, array_merge($filters, [
                'driven_by' => $filters['driven_by'] ?? self::ANY, 'trip_type' => null, 'min_price' => 0, 'max_price' => null,
            ])))
            ->tap(fn ($builder) => $this->applyNameSearch($builder, $filters['name'] ?? null))
            ->latest()
            ->take(self::SUGGESTION_LIMIT)
            ->get(['id', 'brand_id', 'name'])
            ->map(fn ($vehicle) => $vehicle?->brand?->name
                ? $vehicle->brand->name . ' - ' . $vehicle->name
                : $vehicle->name)
            ->values()
            ->all();
    }
    /**
     * Customer detail: only a vehicle customers can book (active, with an active provider). The
     * provider carries `is_open` — open at `$at` (the pickup time; now when none) — and its unit
     * count over its active vehicles only.
     */
    public function findDetail(mixed $identifier, ?Carbon $at = null): ?Vehicle
    {
        return Vehicle::active()->withStorage()
            ->with(['brand.storage', 'category.storage'])
            ->where(fn ($query) => $query->where('id', $identifier)->orWhere('slug', $identifier))
            ->withCount('vehicleIdentities as total_vehicles')
            ->withAvailableCount($at ?? now(), $at ?? now())
            ->with([
                'provider' => fn ($query) => $query
                    ->select('id', 'name', 'slug', 'logo', 'cover_photo', 'rating', 'address', 'delivery_time')
                    ->selectRaw(...self::openAtSelect($at ?? now()))
                    ->with('storage')
                    ->withCount(['vehicle_identity as provider_total_vehicle_count' => fn ($units) => $units->where('vehicles.status', 1)]),
                // Whole row: the rental flow switches on it decide which prices are shown.
                'provider.storeConfig',
                'brand:id,name,image',
                'provider.discount' => fn ($query) => $query->validate(),
                'prices',
            ])
            ->first()
            ?->loadMissing(['seoData', 'storage']);
    }
    public function getVendorList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $paginator = Vehicle::with(self::VENDOR_RELATIONS)
            ->where('provider_id', $filters['provider_id'] ?? null)
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(
                fn ($group) => $this->matchVendorName($group, $search)
            ))
            ->when($filters['category_id'] ?? null, fn ($query, $value) => $query->where('category_id', $value))
            ->when($filters['brand_id'] ?? null, fn ($query, $value) => $query->where('brand_id', $value))
            ->when(isset($filters['air_condition']), fn ($query) => $query->where('air_condition', $filters['air_condition']))
            ->when($filters['transmission_type'] ?? null, fn ($query, $value) => $query->where('transmission_type', $value))
            ->when($filters['vehicle_type'] ?? null, fn ($query, $value) => $query->where('type', $value))
            ->when($filters['fuel_type'] ?? null, fn ($query, $value) => $query->where('fuel_type', $value))
            ->when($filters['seating_capacity'] ?? null, fn ($query, $range) => $query->where(
                fn ($group) => $this->applySeatingCapacity($group, [$range])
            ))
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        return $this->loadListRelations($paginator);
    }
    public function findForProvider(mixed $id, mixed $providerId): ?Vehicle
    {
        return $this->find($id, $providerId);
    }
    public function findVendorDetail(mixed $id, mixed $providerId): ?Vehicle
    {
        return $this->providerVehicleQuery($providerId, ['seoData'])->find($id);
    }
    public function findForEdit(mixed $id, mixed $providerId): ?Vehicle
    {
        return $this->providerVehicleQuery($providerId, ['translations'])
            ->withoutGlobalScope('translate')
            ->find($id);
    }
    public function vehicleLimitMessage(Store $store): ?string
    {
        if (! $store->item_section) {
            return translate('Your vehicle upload limit is over');
        }

        if ($store->store_business_model === 'unsubscribed') {
            return translate('You are not subscribed to any package');
        }

        if ($store->store_business_model !== 'subscription') {
            return null;
        }

        $subscription = $store->effective_subscription;

        if (! $subscription) {
            return translate('You are not subscribed to any package');
        }

        if ($subscription->max_product !== 'unlimited' && $subscription->max_product > 0
            && Vehicle::where('provider_id', $store->id)->count() + 1 >= $subscription->max_product) {
            $store->item_section = 0;
            $store->save();
        }

        return null;
    }
    public function create(array $data): Vehicle
    {
        $media = $this->uploadMedia($data);

        return DB::transaction(function () use ($data, $media) {
            $vehicle = new Vehicle();
            $this->fill($vehicle, $data, $media);
            $vehicle->save();
            app(VehiclePriceService::class)->sync($vehicle, $data['pricing']);

            $this->syncIdentities($vehicle, $data['identities'], false);
            $this->syncTranslations($vehicle, $data['translations']);

            return $vehicle;
        });
    }
    public function update(Vehicle $vehicle, array $data): Vehicle
    {
        $media = $this->uploadMedia($data, $vehicle);

        return DB::transaction(function () use ($vehicle, $data, $media) {
            $this->fill($vehicle, $data, $media);
            $vehicle->update();
            app(VehiclePriceService::class)->sync($vehicle, $data['pricing']);

            $this->syncIdentities($vehicle, $data['identities'], true);
            $this->syncTranslations($vehicle, $data['translations']);

            return $vehicle;
        });
    }
    public function updateStatus(Vehicle $vehicle): void
    {
        $vehicle->update(['status' => ! $vehicle->status]);
    }
    public function toggleNewTag(Vehicle $vehicle): void
    {
        $vehicle->update(['new_tag' => ! $vehicle->new_tag]);
    }
    /**
     * Removes the vehicle with its identities and translations (admin panel, vendor panel and vendor
     * app alike). Its image files go too, except those a past trip still shows (deleteUnusedImages).
     */
    public function delete(Vehicle $vehicle): bool
    {
        $images = array_merge([$vehicle->thumbnail], array_column($this->storedMedia($vehicle->images), 'img'));
        $documents = array_column($this->storedMedia($vehicle->documents), 'img');

        $deleted = DB::transaction(function () use ($vehicle) {
            $vehicle->vehicleIdentities()->delete();
            $vehicle->translations()->delete();

            return (bool) $vehicle->delete();
        });

        if ($deleted) {
            $this->deleteUnusedImages($vehicle->id, $images);
            // Trip pages never show the vehicle's documents.
            foreach (array_filter($documents) as $document) {
                FileStorage::delete(self::IMAGE_DIR, $document);
            }
        }

        return $deleted;
    }
    /**
     * Deletes the vehicle's image files no trip still shows. A trip line keeps a snapshot of the
     * vehicle as booked (trip_details.vehicle_details, with its thumbnail and images), and trip
     * pages fall back to it once the vehicle is edited or deleted, so a file named there stays.
     */
    public function deleteUnusedImages(int $vehicleId, array $files): void
    {
        foreach (array_unique(array_filter($files)) as $file) {
            if ($file === self::DEFAULT_THUMBNAIL || $this->imageUsedByTrips($vehicleId, $file)) {
                continue;
            }
            FileStorage::delete(self::IMAGE_DIR, $file);
        }
    }
    /**
     * The thumbnail URL of a trip line's vehicle snapshot (trip_details.vehicle_details), for trip
     * pages whose vehicle was deleted since. Null when the snapshot names none.
     */
    public static function snapshotThumbnailUrl(mixed $snapshot): ?string
    {
        $snapshot = is_string($snapshot) ? json_decode($snapshot, true) : (array) $snapshot;
        $thumbnail = $snapshot['thumbnail'] ?? null;
        if (blank($thumbnail)) {
            return null;
        }
        $disk = collect($snapshot['storage'] ?? [])->firstWhere('key', 'image')['value'] ?? 'public';

        return Helpers::get_full_url('vehicle', $thumbnail, $disk);
    }

    /** Full gallery URLs from a booked vehicle snapshot, preserving its per-file storage disk. */
    public static function snapshotImageUrls(mixed $snapshot): array
    {
        $snapshot = is_string($snapshot) ? json_decode($snapshot, true) : (array) $snapshot;
        $images = $snapshot['images'] ?? [];
        $images = is_string($images) ? json_decode($images, true) : $images;

        return collect(is_array($images) ? $images : [])->map(function ($image) {
            if (is_string($image)) {
                return Helpers::get_full_url('vehicle', $image, 'public');
            }

            $image = is_object($image) ? (array) $image : $image;
            $name = is_array($image) ? ($image['img'] ?? $image['name'] ?? null) : null;

            return filled($name)
                ? Helpers::get_full_url('vehicle', $name, $image['storage'] ?? 'public')
                : null;
        })->filter()->values()->all();
    }
    public function imageUsedByTrips(int $vehicleId, string $file): bool
    {
        return TripDetails::where('vehicle_id', $vehicleId)
            ->where('vehicle_details', 'like', '%'.addcslashes($file, '%_\\').'%')
            ->exists();
    }
    public function hasOpenTrips(mixed $vehicleId): bool
    {
        return TripDetails::where('vehicle_id', $vehicleId)
            ->whereHas('trip', fn ($trip) => $trip->whereIn('trip_status', self::OPEN_TRIP_STATUSES))
            ->exists();
    }
    /**
     * Rebuilds the vehicle's rating from its visible (active) reviews — one grouped query — after a
     * review is hidden or shown again.
     */
    public function recomputeRating(mixed $vehicleId): void
    {
        $counts = VehicleReview::where('vehicle_id', $vehicleId)->active()
            ->whereNotNull('rating')
            ->selectRaw('rating, COUNT(*) as reviews')
            ->groupBy('rating')
            ->pluck('reviews', 'rating');

        $histogram = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($counts as $rating => $count) {
            if (isset($histogram[(int) $rating])) {
                $histogram[(int) $rating] = (int) $count;
            }
        }
        $total = array_sum($histogram);
        $sum = array_sum(array_map(fn ($rating, $count) => $rating * $count, array_keys($histogram), $histogram));

        Vehicle::where('id', $vehicleId)->update([
            'rating' => json_encode($histogram),
            'avg_rating' => $total ? round($sum / $total, 2) : 0,
            'total_reviews' => $total,
        ]);
    }
    /**
     * The admin / vendor panel vehicle list (and its export): search and filters ANDed together.
     * Admin search also matches the provider's name and phone.
     */
    public function panelListQuery(array $filters, mixed $providerId = null): Builder
    {
        $keys = array_values(array_filter(explode(' ', (string) ($filters['search'] ?? '')), fn ($key) => $key !== ''));

        return Vehicle::query()
            ->when($providerId, fn ($query) => $query->where('provider_id', $providerId))
            ->when($keys, fn ($query) => $query->where(function ($group) use ($keys, $providerId) {
                foreach ($keys as $key) {
                    $group->orWhere('name', 'LIKE', '%' . $key . '%');
                }
                if (! $providerId) {
                    $group->orWhereHas('provider', fn ($provider) => $provider->where(function ($match) use ($keys) {
                        foreach ($keys as $key) {
                            $match->orWhere('name', 'LIKE', '%' . $key . '%')->orWhere('phone', 'LIKE', '%' . $key . '%');
                        }
                    }));
                }
            }))
            ->when($filters['category_id'] ?? null, fn ($query, $value) => $query->where('category_id', $value))
            ->when($filters['brand_id'] ?? null, fn ($query, $value) => $query->where('brand_id', $value))
            ->when($filters['vehicle_type'] ?? null, fn ($query, $value) => $query->where('type', $value))
            ->tap(fn ($query) => $this->applyPanelSort($query, $filters['sort'] ?? null, $filters['direction'] ?? null));
    }
    /** Page sizes the panel vehicle list offers (`per_page`), as on the other admin lists. */
    public const PANEL_PER_PAGE = [10, 20, 50, 100];
    /** Columns the panel vehicle list (and its export) sort by: `sort` key => column or subquery. */
    public const PANEL_SORTABLE = ['name', 'provider', 'category', 'brand', 'total_trip', 'new_tag', 'status'];
    public function panelPerPage(mixed $perPage): int
    {
        return in_array((int) $perPage, self::PANEL_PER_PAGE, true) ? (int) $perPage : (int) config('default_pagination');
    }
    /** Whitelisted sort, newest first otherwise; never raw input in orderBy. */
    private function applyPanelSort(Builder $query, mixed $sort, mixed $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $name = fn (string $table, string $key) => DB::table($table)->select('name')->whereColumn("{$table}.id", "vehicles.{$key}")->limit(1);

        $column = match (in_array($sort, self::PANEL_SORTABLE, true) ? $sort : null) {
            'name' => 'vehicles.name',
            'provider' => $name('stores', 'provider_id'),
            'category' => $name('vehicle_categories', 'category_id'),
            'brand' => $name('vehicle_brands', 'brand_id'),
            'total_trip', 'new_tag', 'status' => 'vehicles.'.$sort,
            default => null,
        };

        if ($column === null) {
            $query->latest()->orderByDesc('vehicles.id');

            return;
        }
        $query->orderBy($column, $direction)->orderBy('vehicles.id', $direction);
    }
    public function existsForProvider(mixed $vehicleId, mixed $providerId): bool
    {
        return Vehicle::where('id', $vehicleId)->where('provider_id', $providerId)->exists();
    }
    public function query(): mixed
    {
        return Vehicle::query();
    }
    public function findActiveWithQuantity(mixed $vehicleId, mixed $pickupTime): ?Vehicle
    {
        return Vehicle::where('id', $vehicleId)
            ->active()
            ->with(['prices', 'provider.storeConfig'])
            ->withAvailableCount($pickupTime, $pickupTime)
            ->first();
    }
    public function getServiceableIds(array $vehicleIds, mixed $zones): array
    {
        return Vehicle::whereIn('id', $vehicleIds)
            ->when($zones, fn ($query) => $query->whereHas('provider', fn ($provider) => $provider
                ->active()
                ->servingPickupZones($zones)))
            ->pluck('id')
            ->all();
    }
    public function find(mixed $id, mixed $providerId = null): ?Vehicle
    {
        return Vehicle::when($providerId, fn ($query, $provider) => $query->where('provider_id', $provider))->find($id);
    }
    private function providerVehicleQuery(mixed $providerId, array $extraRelations = []): Builder
    {
        return Vehicle::withStorage()
            ->with(array_merge(['provider.storage', 'provider.storeConfig', 'category.storage', 'brand.storage', 'vehicleIdentities', 'prices'], $extraRelations))
            ->where('provider_id', $providerId);
    }
    private function listProvider(mixed $at = null): \Closure
    {
        $at = $at ? Carbon::parse($at) : now();

        return fn ($query) => $query
            ->select('id', 'name', 'address', 'tax', 'logo', 'cover_photo', 'meta_image', 'tin_certificate_image', 'active')
            ->selectRaw(...self::openAtSelect($at));
    }

    private function loadListRelations(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        $paginator->getCollection()->loadMissing(self::FORMATTER_RELATIONS);

        return $paginator;
    }
    private function searchQueryWithPrices(array $filters): array
    {
        [$maxPrice, $minPrice] = $this->priceRange($filters);

        $query = $this->searchBaseQuery($filters)
            ->with([
                'provider' => $this->listProvider($filters['date'] ?? null),
                'vehicleIdentities.vehicle_trip_details',
                'provider.discount' => fn ($discount) => $discount->validate(),
            ]);

        $time = Carbon::parse($filters['date'] ?? now());
        // A vehicle with no unit left at the searched time is excluded, not just flagged: it can
        // never be added to cart, so showing it is a dead end for the customer.
        $query = $query->withAvailableCount($time, $time)->having('total_vehicle_count', '>', 0);

        $this->applySorting($query, $filters);

        return ['vehicles' => $this->personalise($query, $filters), 'max_price' => $maxPrice, 'min_price' => $minPrice];
    }
    /**
     * Every search filter, the price range included; no eager loads, counts or sort. The price
     * range runs it with the price filter off, so its limits come from the current results.
     */
    private function searchBaseQuery(array $filters): Builder
    {
        $query = Vehicle::active()
            ->tap(fn ($builder) => $this->scopeToZones($builder, $filters['pickup_zones'] ?? []));

        // Booked-out vehicles are excluded once `searchQueryWithPrices` applies the availability
        // count below -- this base query alone doesn't know a pickup time yet.
        $this->applyScheduleFilter($query, $filters);
        $this->applyOpenAt($query, $filters);
        $this->applyFilters($query, $filters);

        return $query;
    }
    /**
     * Drops a provider that could not actually take this trip: a `date` in the future makes this a
     * scheduled pickup, and a provider with schedule_order off (TripService enforces the same rule
     * at booking time) would refuse it there, so it should not surface here as if it could serve it.
     *
     * Rental's scheduled-trip toggle is per-provider only -- it is not gated by the platform-wide
     * "Schedule order" business setting (that setting governs Food/Parcel), so this reads the raw
     * `stores.schedule_order` column directly rather than through Store::schedule_order's accessor.
     */
    private function applyScheduleFilter(mixed $query, array $filters): void
    {
        $date = $filters['date'] ?? null;

        if (! $date || ! Carbon::parse($date)->isFuture()) {
            return;
        }

        $query->whereHas('provider', fn ($provider) => $provider->where('schedule_order', 1));
    }
    /**
     * Keeps providers open at the pickup time — the same opening-hours check booking makes
     * (StoreService::findWithOpenStateAt), so a vehicle that would be refused at checkout isn't
     * listed. Only when the request carries a pickup time (`date`): the store page, category
     * browse and other lists without one show every active vehicle, open now or not.
     */
    private function applyOpenAt(mixed $query, array $filters): void
    {
        if (! ($filters['date'] ?? null)) {
            return;
        }
        $at = Carbon::parse($filters['date']);

        $query->whereHas('provider', fn ($provider) => $provider->whereExists(fn ($schedule) => $schedule
            ->selectRaw('1')
            ->from('store_schedule')
            ->whereColumn('store_schedule.store_id', 'stores.id')
            ->where('store_schedule.day', $at->format('w'))
            ->where('store_schedule.opening_time', '<', $at->format('H:i:s'))
            ->where('store_schedule.closing_time', '>', $at->format('H:i:s'))));
    }
    /**
     * `selectRaw` arguments for a store's `is_open` at `$at`: the opening-hours rule booking uses
     * (StoreService::openStateSelect), as one column of the store query.
     */
    public static function openAtSelect(Carbon $at): array
    {
        return [
            'EXISTS(SELECT 1 FROM store_schedule WHERE store_schedule.store_id = stores.id AND store_schedule.day = ?'
            .' AND store_schedule.opening_time < ? AND store_schedule.closing_time > ?) as is_open',
            [$at->format('w'), $at->format('H:i:s'), $at->format('H:i:s')],
        ];
    }

    /**
     * SQL for a `vehicle_prices` row's rate after its vehicle's discount for `$flow` — what the
     * card shows as `discounted_price`. A percent discount comes off every unit; a fixed amount is
     * taken once per trip (RentalPriceCalculator::lineTotal), so it leaves the per-unit rate as
     * it is. Used inside a query correlated to `vehicles`.
     */
    private static function discountedPriceSql(string $flow): string
    {
        $flow = $flow === RentalTripTypes::SELF ? RentalTripTypes::SELF : RentalTripTypes::DRIVER;
        $type = "COALESCE(vehicles.{$flow}_discount_type, vehicles.discount_type, 'percent')";
        $value = "GREATEST(COALESCE(vehicles.{$flow}_discount, vehicles.discount_price, 0), 0)";

        return "CASE WHEN {$type} = 'amount' THEN vehicle_prices.price ELSE GREATEST(vehicle_prices.price - LEAST(vehicle_prices.price, vehicle_prices.price * {$value} / 100), 0) END";
    }

    /**
     * The flow and trip type a search is for. Builds released before the flow split send no
     * `driven_by` and may send `distance_wise`: they are driver-driven, and it means one-way.
     * `any` is kept as is (listingFlows() expands it).
     */
    private function searchFlow(array $filters): array
    {
        $type = $filters['trip_type'] ?? null;
        if ($type === RentalTripTypes::LEGACY_DISTANCE_WISE) {
            $type = RentalTripTypes::ONE_WAY;
        }

        return [$filters['driven_by'] ?? RentalTripTypes::DRIVER, $type];
    }

    /**
     * The flows a customer listing shows: the one asked for, or both for `any`. Self-driven only
     * while it can be booked (admin switch + digital payment + an active gateway); a flow the
     * admin switched off never.
     */
    private function listingFlows(array $filters): array
    {
        [$flow] = $this->searchFlow($filters);
        $flows = $flow === self::ANY ? RentalTripTypes::FLOWS : [$flow];

        return array_values(array_filter($flows, fn (string $candidate) => $candidate === RentalTripTypes::SELF
            ? RentalTripTypes::selfDrivenBookable()
            : (bool) (RentalTripTypes::platform()[$candidate]['status'] ?? false)));
    }

    /** [min, max] of the price filter: Min works alone; a Max of 0 or none means no upper limit. */
    private function priceBounds(array $filters): array
    {
        $min = max(0, (float) ($filters['min_price'] ?? 0));
        $max = (float) ($filters['max_price'] ?? 0) > 0 ? (float) $filters['max_price'] : null;

        return [$min, $max];
    }

    /** A vehicle shows when it is offered in one of the listing's flows (and its price filter). */
    private function applyListingFlows(mixed $query, array $filters): void
    {
        $flows = $this->listingFlows($filters);

        if (! $flows) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function ($group) use ($flows, $filters) {
            foreach ($flows as $flow) {
                $group->orWhere(fn ($match) => $this->applyFlow($match, $flow, $filters));
            }
        });
    }

    private function applyFlow(mixed $query, string $flow, array $filters): void
    {
        [, $tripType] = $this->searchFlow($filters);
        [$minPrice, $maxPrice] = $this->priceBounds($filters);
        $priced = $tripType && $tripType !== 'provider_wise';

        if ($priced && ! RentalTripTypes::platformAllows($flow, $tripType)) {
            // Covers a type the flow doesn't have (self-driven one-way) as well as one the admin
            // switched off.
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where("vehicles.{$flow}_driven_status", 1);
        $this->applyProviderFlowGate($query, $flow, $priced ? $tripType : null);

        if ($priced || $minPrice > 0 || $maxPrice !== null) {
            // The range is on the price the card shows: the rate after the flow's discount.
            $query->whereHas('prices', fn ($price) => $price
                ->where('driven_by', $flow)
                ->when($priced, fn ($row) => $row->where('trip_type', $tripType))
                ->where('status', 1)
                ->where('price', '>', 0)
                ->when($minPrice > 0, fn ($row) => $row->whereRaw(self::discountedPriceSql($flow).' >= ?', [$minPrice]))
                ->when($maxPrice !== null, fn ($row) => $row->whereRaw(self::discountedPriceSql($flow).' <= ?', [$maxPrice])));
        }
    }

    private function applyFilters(mixed $query, array $filters): void
    {
        $query->when($filters['provider_id'] ?? null, fn ($builder, $providerId) => $builder->where('provider_id', $providerId));

        $this->applyListingFlows($query, $filters);

        $this->applyNameSearch($query, $filters['name'] ?? null);

        $query->when($filters['brand_ids'] ?? null, fn ($builder, $ids) => $builder->whereIn('brand_id', $ids))
            ->when($filters['category_ids'] ?? null, fn ($builder, $ids) => $builder->whereIn('category_id', $ids))
            ->when($filters['seating_capacity'] ?? null, fn ($builder, $ranges) => $builder->where(
                fn ($group) => $this->applySeatingCapacity($group, $ranges)
            ))
            // Both cooling boxes ticked means either: no filter.
            ->when(($filters['air_condition'] ?? null) && ! ($filters['no_air_condition'] ?? null), fn ($builder) => $builder->where('air_condition', 1))
            ->when(($filters['no_air_condition'] ?? null) && ! ($filters['air_condition'] ?? null), fn ($builder) => $builder->where('air_condition', 0))
            ->when((array) ($filters['transmission_type'] ?? []), fn ($builder, $types) => $builder->whereIn('transmission_type', $types))
            ->when(($filters['rating'] ?? null) > 0, fn ($builder) => $builder->where('avg_rating', '>=', (float) $filters['rating']))
            ->when($filters['vehicle_type'] ?? null, fn ($builder, $type) => $builder->where('type', $type))
            ->when($filters['fuel_type'] ?? null, fn ($builder, $type) => $builder->where('fuel_type', $type));
    }
    /**
     * Keeps providers that offer the flow (and the type, when one is asked for) in their own
     * settings. A store with no store_configs row has never touched them: driver-driven with every
     * type, no self-driven — the same defaults RentalTripTypes::providerSettings() reads.
     */
    private function applyProviderFlowGate(mixed $query, string $flow, ?string $tripType): void
    {
        $statusColumn = "rental_{$flow}_driven_status";
        $typesColumn = "rental_{$flow}_driven_types";

        $query->whereHas('provider', fn ($store) => $store->where(function ($gate) use ($flow, $statusColumn, $typesColumn, $tripType) {
            if ($flow === RentalTripTypes::DRIVER) {
                $gate->whereDoesntHave('storeConfig');
            }

            $gate->orWhereHas('storeConfig', fn ($config) => $config
                ->where($statusColumn, 1)
                ->when($tripType, fn ($typed) => $typed->where(
                    fn ($types) => $types->whereNull($typesColumn)->orWhereJsonContains($typesColumn, $tripType)
                )));
        }));
    }

    /**
     * Price sort on the price the card shows (the rate after the flow's discount): the asked-for
     * type's rate, or the lowest enabled rate in the listing's flows when browsing. Every sort ends
     * on `vehicles.id`, so pages never repeat or skip a vehicle that ties.
     */
    private function applySorting(mixed $query, array $filters): void
    {
        $sort = in_array($filters['sortby_price'] ?? null, ['asc', 'desc'], true) ? $filters['sortby_price'] : null;
        [, $tripType] = $this->searchFlow($filters);
        $flows = $this->listingFlows($filters);
        $topRated = ($filters['top_rated'] ?? null) == 1;

        if ($sort && $flows) {
            $rate = count($flows) === 1
                ? self::discountedPriceSql($flows[0])
                : "CASE WHEN vehicle_prices.driven_by = '".RentalTripTypes::SELF."' THEN ".self::discountedPriceSql(RentalTripTypes::SELF)
                    .' ELSE '.self::discountedPriceSql(RentalTripTypes::DRIVER).' END';

            $query->addSelect(['flow_price' => VehiclePrice::query()
                ->selectRaw("MIN({$rate})")
                ->whereColumn('vehicle_prices.vehicle_id', 'vehicles.id')
                ->where(function ($rows) use ($flows) {
                    foreach ($flows as $flow) {
                        $rows->orWhere(fn ($row) => $row->where('vehicle_prices.driven_by', $flow)->where("vehicles.{$flow}_driven_status", 1));
                    }
                })
                ->when($tripType && $tripType !== 'provider_wise', fn ($row) => $row->where('vehicle_prices.trip_type', $tripType))
                ->where('vehicle_prices.status', 1)
                ->where('vehicle_prices.price', '>', 0),
            ])->orderByRaw('flow_price IS NULL')->orderBy('flow_price', $sort);
        }

        if ($topRated) {
            $query->orderBy('avg_rating', 'desc')->orderBy('total_trip', 'desc');
        }

        if (! $sort && ! $topRated) {
            $query->orderBy('avg_rating', 'desc')->orderBy('total_trip', 'desc');
        }

        $query->orderBy('vehicles.id', $sort === 'asc' ? 'asc' : 'desc');
    }
    private function fill(Vehicle $vehicle, array $data, array $media): void
    {
        $vehicle->name = $data['name'];
        $vehicle->description = $data['description'];
        $vehicle->zone_id = $data['zone_id'];
        $vehicle->provider_id = $data['provider_id'];
        $vehicle->brand_id = $data['brand_id'];
        $vehicle->category_id = $data['category_id'];
        $vehicle->model = $data['model'];
        $vehicle->type = $data['type'];
        $vehicle->engine_capacity = $data['engine_capacity'];
        $vehicle->engine_power = $data['engine_power'];
        $vehicle->seating_capacity = $data['seating_capacity'];
        $vehicle->air_condition = $data['air_condition'];
        $vehicle->multiple_vehicles = $data['multiple_vehicles'];
        $vehicle->fuel_type = $data['fuel_type'];
        $vehicle->transmission_type = $data['transmission_type'];
        $vehicle->tag = json_encode($data['tag']);
        $vehicle->thumbnail = $media['thumbnail'];
        $vehicle->images = $media['images'];
        $vehicle->documents = $media['documents'];
    }
    private function uploadMedia(array $data, ?Vehicle $vehicle = null): array
    {
        $thumbnail = $data['thumbnail_file']
            ? FileStorage::upload(self::IMAGE_DIR, $data['thumbnail_file'])
            : ($vehicle?->thumbnail ?? self::DEFAULT_THUMBNAIL);
        if ($vehicle && $data['thumbnail_file']) {
            // The replaced file stays while a past trip still shows it.
            $this->deleteUnusedImages($vehicle->id, [$vehicle->thumbnail]);
        }

        $images = [];
        foreach (array_filter($data['image_files'] ?? []) as $image) {
            $images[] = ['img' => FileStorage::upload(self::IMAGE_DIR, $image), 'storage' => FileStorage::getDisk()];
        }

        $documents = [];
        foreach (array_filter($data['document_files'] ?? []) as $document) {
            $documents[] = [
                'img' => FileStorage::upload(self::IMAGE_DIR, $document),
                'storage' => FileStorage::getDisk(),
            ];
        }

        return [
            'thumbnail' => $thumbnail,
            'images' => json_encode($images ?: ($vehicle && ! ($data['image_files'] ?? []) ? $this->storedMedia($vehicle->images) : [])),
            'documents' => json_encode($documents ?: ($vehicle && ! ($data['document_files'] ?? []) ? $this->storedMedia($vehicle->documents) : [])),
        ];
    }
    private function storedMedia(mixed $stored): array
    {
        if (is_array($stored)) {
            return $stored;
        }

        $decoded = json_decode((string) $stored, true);

        return is_array($decoded) ? $decoded : [];
    }
    private function syncIdentities(Vehicle $vehicle, array $identities, bool $pruneMissing): void
    {
        $vins = [];

        foreach ($identities as $identity) {
            $vins[] = $identity['vin_number'];

            $vehicle->vehicleIdentities()->updateOrCreate(
                ['vin_number' => $identity['vin_number']],
                ['provider_id' => $vehicle->provider_id, 'license_plate_number' => $identity['license_plate_number']]
            );
        }

        if ($pruneMissing) {
            $vehicle->vehicleIdentities()
                ->where('provider_id', $vehicle->provider_id)
                ->whereNotIn('vin_number', $vins)
                ->delete();
        }
    }
    private function syncTranslations(Vehicle $vehicle, array $rows): void
    {
        foreach ($rows as $row) {
            if (! isset($row['locale'], $row['key'])) {
                continue;
            }

            $vehicle->translations()->updateOrCreate(
                ['locale' => $row['locale'], 'key' => $row['key']],
                ['value' => $row['value'] ?? null]
            );
        }
    }
    private function matchVendorName(mixed $group, string $search): void
    {
        foreach (array_filter(explode(' ', $search), fn ($token) => $token !== '') as $token) {
            $group->orWhere('name', 'LIKE', '%' . $token . '%');
        }
    }
    private function applyNameSearch(mixed $query, ?string $name): void
    {
        $query->when($name, fn ($builder, $value) => $builder->where(function ($group) use ($value) {
            $keywords = explode(' ', $value);

            foreach ($keywords as $keyword) {
                $group->orWhere('name', 'LIKE', '%' . $keyword . '%')->orWhere('tag', 'LIKE', '%' . $keyword . '%');
            }

            $group->applyRelationShipSearch(
                relationships: ['translations' => 'name', 'category' => 'name', 'brand' => 'name'],
                searchParameter: $keywords
            );
        }));
    }
    private function applySeatingCapacity(mixed $group, array $ranges): void
    {
        foreach ($ranges as $range) {
            $limits = explode('-', $range);
            $group->orWhereBetween('seating_capacity', [(int) $limits[0], (int) ($limits[1] ?? $limits[0])]);
        }
    }
    private function scopeToZones(mixed $query, array $zoneIds): void
    {
        $query->when(count($zoneIds) > 0, fn ($builder) => $builder->whereHas('provider', fn ($provider) => $provider
            ->active()
            ->servingPickupZones($zoneIds)));
    }
    private function personalise(mixed $query, array $filters): mixed
    {
        return ($filters['user_id'] ?? null)
            ? $this->applyItemPersonalization($query, $filters['user_id'])
            : $query;
    }
    /**
     * [max, min] for the price slider: the discounted rate (like the cards, the sort and the
     * filter) over the current results — every filter of this search except the price itself —
     * to 2 decimals. One query per flow in the listing; 0 / 0 when nothing matches.
     */
    private function priceRange(array $filters): array
    {
        [, $tripType] = $this->searchFlow($filters);
        $type = $tripType && $tripType !== 'provider_wise' ? $tripType : null;
        $unpriced = array_merge($filters, ['min_price' => 0, 'max_price' => null]);
        $min = null;
        $max = null;

        foreach ($this->listingFlows($filters) as $flow) {
            $vehicleIds = $this->searchBaseQuery(array_merge($unpriced, ['driven_by' => $flow]))->select('vehicles.id');
            $sql = self::discountedPriceSql($flow);

            $range = VehiclePrice::query()
                ->join('vehicles', 'vehicles.id', '=', 'vehicle_prices.vehicle_id')
                ->whereIn('vehicle_prices.vehicle_id', $vehicleIds)
                ->where('vehicle_prices.driven_by', $flow)
                ->when($type, fn ($query) => $query->where('vehicle_prices.trip_type', $type))
                ->where('vehicle_prices.status', 1)
                ->where('vehicle_prices.price', '>', 0)
                ->selectRaw("MIN({$sql}) as min_value, MAX({$sql}) as max_value")
                ->toBase()
                ->first();

            if ($range?->min_value !== null) {
                $min = $min === null ? (float) $range->min_value : min($min, (float) $range->min_value);
                $max = $max === null ? (float) $range->max_value : max($max, (float) $range->max_value);
            }
        }

        // Outward to the cent, so both ends stay inside the range they bound.
        return [
            $max === null ? 0 : ceil(round($max * 100, 4)) / 100,
            $min === null ? 0 : floor(round($min * 100, 4)) / 100,
        ];
    }

    private function enabledPrices(string $flow, ?string $type): Builder
    {
        // Qualified, for callers that join `vehicles` (which has a `status` of its own).
        return VehiclePrice::query()
            ->where('vehicle_prices.driven_by', $flow)
            ->when($type, fn ($query) => $query->where('vehicle_prices.trip_type', $type))
            ->where('vehicle_prices.status', 1)
            ->where('vehicle_prices.price', '>', 0)
            ->whereHas('vehicle', fn ($vehicle) => $vehicle->where('status', 1)->where("{$flow}_driven_status", 1));
    }

    /**
     * The bulk sheet's columns, mapped to vehicle columns.
     *
     * `$providerId` is the panel: null for the admin, whose sheet names the provider per row, and
     * the signed-in store for the provider panel, which ignores whatever the sheet says. `$withId`
     * is the update mode, which carries the sheet's `Id` through so the writer can tell an edit
     * from an insert.
     *
     * Returns the rows, or a message when a row is unusable. `Id` is required even by the insert
     * mode, which never stores it -- that is the screens' own rule and is left as it is.
     */
    private function bulkSheetRows(mixed $collections, ?int $providerId, bool $withId): array|string
    {
        $rows = [];

        try {
            foreach ($collections as $collection) {
                if ($collection['Id'] === '' || $collection['Name'] === '' || $collection['CategoryId'] === ''
                    || $collection['ProviderId'] === '' || $collection['BrandId'] === '' || $collection['ZoneId'] === '') {
                    return translate('messages.Please fill all required fields');
                }

                $row = [
                    'name' => $collection['Name'],
                    'description' => $collection['Description'] ?? null,
                    'thumbnail' => $collection['Thumbnail'] ?? null,
                    'images' => $collection['Images'] ?? null,
                    'zone_id' => $collection['ZoneId'] ?? null,
                    'provider_id' => $providerId ?? ($collection['ProviderId'] ?? null),
                    'brand_id' => $collection['BrandId'] ?? null,
                    'category_id' => $collection['CategoryId'] ?? null,
                    'model' => $collection['Model'] ?? null,
                    'type' => $collection['Type'] ?? null,
                    'engine_capacity' => $collection['EngineCapacity'] ?? null,
                    'engine_power' => $collection['EnginePower'] ?? null,
                    'seating_capacity' => $collection['SeatingCapacity'] ?? null,
                    'air_condition' => $collection['AirCondition'] ?? 0,
                    'fuel_type' => $collection['FuelType'] ?? null,
                    'transmission_type' => $collection['TransmissionType'] ?? null,
                    'multiple_vehicles' => $collection['MultipleVehicles'] ?? 0,
                    'trip_hourly' => $collection['TripHourly'] ?? 0,
                    'trip_distance' => $collection['TripDistance'] ?? 0,
                    'hourly_price' => $collection['HourlyPrice'] ?? 0.00,
                    'trip_day_wise' => $collection['TripDayWise'] ?? 0,
                    'day_wise_price' => $collection['DayWisePrice'] ?? 0.00,
                    'distance_price' => $collection['DistancePrice'] ?? 0.00,
                    'discount_type' => $collection['DiscountType'] ?? null,
                    'discount_price' => $collection['DiscountPrice'] ?? 0.00,
                    'tag' => $collection['Tag'] ?? null,
                    'documents' => $collection['Documents'] ?? null,
                    'status' => $collection['Status'] ?? 1,
                    'new_tag' => $collection['NewTag'] ?? 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'pricing' => VehiclePricingInput::fromSheetRow($collection),
                ];

                $rows[] = $withId ? ['id' => $collection['Id']] + $row : $row;
            }
        } catch (\Exception $e) {
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return translate('messages.Failed to import data');
        }

        return $rows;
    }

    /**
     * Bulk sheet, create mode. `['error' => ?string, 'total' => int]`.
     *
     * The rates go through `VehiclePriceService` and the thumbnail through the storage table
     * because these are raw inserts: no model event fires to do either.
     */
    public function panelBulkInsert(mixed $collections, ?int $providerId = null): array
    {
        $rows = $this->bulkSheetRows($collections, $providerId, false);

        if (is_string($rows)) {
            return ['error' => $rows, 'total' => 0];
        }

        try {
            DB::beginTransaction();

            foreach (array_chunk($rows, 100) as $chunk) {
                foreach ($chunk as $item) {
                    $insertedId = DB::table('vehicles')->insertGetId(collect($item)->except('pricing')->all());
                    app(VehiclePriceService::class)->sync($this->query()->findOrFail($insertedId), $item['pricing']);
                    Helpers::updateStorageTable(Vehicle::class, $insertedId, $item['thumbnail']);
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return ['error' => translate('messages.Failed to import data'), 'total' => 0];
        }

        return ['error' => null, 'total' => count($rows)];
    }

    /**
     * Bulk sheet, update mode. `['error' => ?string, 'total' => int]`.
     *
     * A sheet id that is not in the table is **inserted** rather than refused, and without the
     * sheet's id -- so a typo quietly creates a vehicle instead of editing one. The guard above it
     * only asks whether *any* of the ids exist, which one real id satisfies for the whole sheet.
     * Both are the screens' own behaviour and are recorded as D-83 rather than changed here.
     */
    public function panelBulkUpdate(mixed $collections, ?int $providerId = null): array
    {
        $rows = $this->bulkSheetRows($collections, $providerId, true);

        if (is_string($rows)) {
            return ['error' => $rows, 'total' => 0];
        }

        $ids = collect($collections)->pluck('Id')->toArray();

        if ($providerId !== null) {
            // Ids from the sheet must be this store's vehicles: anything else is another store's.
            $foreignIds = $this->query()->whereIn('id', $ids)->where('provider_id', '!=', $providerId)->pluck('id');

            if ($foreignIds->isNotEmpty()) {
                return [
                    'error' => translate('messages.These vehicles do not belong to your provider').': '.$foreignIds->implode(', '),
                    'total' => 0,
                ];
            }
        }

        if ($this->query()->whereIn('id', $ids)->doesntExist()) {
            return ['error' => translate('messages.Vehicle doesnt exist at the database'), 'total' => 0];
        }

        try {
            DB::beginTransaction();

            foreach (array_chunk($rows, 100) as $chunk) {
                foreach ($chunk as $item) {
                    $row = collect($item)->except(['pricing', 'created_at'])->all();
                    $existing = DB::table('vehicles')->where('id', $item['id']);

                    if ($providerId !== null) {
                        $existing->where('provider_id', $providerId);
                    }

                    if ($existing->exists()) {
                        $existing->update(collect($row)->except('id')->all());
                        $vehicleId = (int) $item['id'];
                    } else {
                        $vehicleId = DB::table('vehicles')->insertGetId(collect($item)->except(['pricing', 'id'])->all());
                    }

                    Helpers::updateStorageTable(Vehicle::class, $vehicleId, $item['thumbnail']);
                    app(VehiclePriceService::class)->sync($this->query()->findOrFail($vehicleId), $item['pricing']);
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return ['error' => translate('messages.Failed to import data'), 'total' => 0];
        }

        return ['error' => null, 'total' => count($rows)];
    }

    /** Row count and id / date bounds for the bulk screens, scoped to one provider when given. */
    public function bulkSummary(?int $providerId = null): mixed
    {
        return Helpers::bulkDataSummary(
            $providerId === null ? $this->query() : $this->query()->where('provider_id', $providerId)
        );
    }

    /**
     * The vehicle form's name and description, in every locale the form posted.
     *
     * **Not the private `syncTranslations()` above**, which is the vendor app's: that one is handed
     * rows already built from its payload, while the panels hand over the whole request and let
     * the translation service work out the locales and the default-language fallback. Sharing one
     * would mean duplicating that fallback in the other caller.
     */
    public function syncPanelTranslations(Request $request, Vehicle $vehicle): void
    {
        foreach (['name', 'description'] as $field) {
            Helpers::add_or_update_translations(
                request: $request,
                key_data: $field,
                name_field: $field,
                model_name: Vehicle::class,
                data_id: $vehicle->id,
                data_value: $vehicle->{$field},
                model_class: true
            );
        }
    }

    /**
     * The vehicle's SEO row: title, description, social image and the robots flags.
     *
     * Both panels had the same copy of this; the provider's had already moved off the Helpers
     * upload delegates onto `FileStorage`, so that is the version kept.
     */
    public function saveSeoData(Request $request, mixed $vehicleId): void
    {
        $itemMetaData = VehicleSeoData::firstOrNew([
            'vehicle_id' => $vehicleId,
        ]);

        $imageFile = $request->hasFile('meta_image') ? $request->file('meta_image') : $itemMetaData->image;

        if ($request->has('meta_image_deleted') && $request->meta_image_deleted == 1) {
            FileStorage::delete('vehicle_meta_data/', $itemMetaData->image);
            $itemMetaData->image = null;
        }

        $itemMetaData->title = $request->meta_title;
        $itemMetaData->description = $request->meta_description;
        $itemMetaData->image = $request->file('meta_image')
            ? FileStorage::upload(dir: 'vehicle_meta_data/', image: $imageFile)
            : $itemMetaData->image;
        $itemMetaData->meta_data = Helpers::formatMetaData($request->all(), $itemMetaData->meta_data);

        $itemMetaData->save();
    }

    /**
     * The rows a bulk export covers, as the generator FastExcel streams.
     *
     * `$providerId` scopes it to one provider for the provider panel; the admin's export is
     * platform-wide.
     */
    public function bulkExportRows(array $filters, ?int $providerId = null): iterable
    {
        $type = $filters['type'] ?? null;

        $vehicles = $this->query()
            ->when($providerId !== null, fn ($query) => $query->where('provider_id', $providerId))
            ->when($type == 'date_wise', fn ($query) => $query->whereBetween('created_at', [
                ($filters['from_date'] ?? '').' 00:00:00',
                ($filters['to_date'] ?? '').' 23:59:59',
            ]))
            ->when($type == 'id_wise', fn ($query) => $query->whereBetween('id', [
                $filters['start_id'] ?? null,
                $filters['end_id'] ?? null,
            ]))
            ->with('prices')
            ->get();

        return Helpers::Export_generator($vehicles);
    }

    /**
     * The admin vehicle form's save, in one transaction: the row, its rates, its number plates,
     * its translations and its SEO row.
     *
     * Returns null, or the message when a VIN / plate pair is already on another unit -- the first
     * clash rolls the whole save back, which is why it cannot be a per-row warning.
     *
     * The provider panel's own save is **not** on this: it writes no transaction at all, so putting
     * it here would start wrapping one. That difference is recorded as D-85.
     */
    public function panelStoreWithIdentities(Vehicle $vehicle, Request $request, array $vinNumbers, array $licensePlateNumbers): ?string
    {
        DB::beginTransaction();

        $vehicle->save();
        app(VehiclePriceService::class)->sync($vehicle, VehiclePricingInput::fromRequest($request));

        if (! empty($vinNumbers[0]) && ! empty($licensePlateNumbers[0])) {
            foreach ($vinNumbers as $index => $vin) {
                $licensePlate = $licensePlateNumbers[$index] ?? null;

                if (empty($vin) || empty($licensePlate)) {
                    continue;
                }

                $taken = VehicleIdentity::where('vin_number', $vin)
                    ->where('license_plate_number', $licensePlate)
                    ->first();

                if ($taken) {
                    DB::rollBack();

                    return translate('This VIN and license plate combination already exists.');
                }

                VehicleIdentity::create([
                    'vehicle_id' => $vehicle->id,
                    'provider_id' => $vehicle->provider_id,
                    'vin_number' => $vin,
                    'license_plate_number' => $licensePlate,
                ]);
            }
        }

        $this->syncPanelTranslations($request, $vehicle);
        $this->saveSeoData($request, $vehicle->id);

        DB::commit();

        return null;
    }
}
