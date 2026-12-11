<?php

namespace Modules\Rental\Services\Trip;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Support\RentalTripTypes;

/**
 * The one filter builder behind the admin and vendor trip lists and their exports, so an export
 * always holds exactly the rows the list showed for the same query string.
 *
 * `fromRequest()` normalises the query string (dropping unknown values and an inverted date range,
 * which it reports in `errors`); `apply()` turns the result into where-clauses.
 */
class TripListFilter
{
    public const STATUS_TABS = ['scheduled', 'instant', 'pending', 'confirmed', 'ongoing', 'completed', 'canceled', 'payment_failed'];

    public const TRIP_STATUSES = ['pending', 'confirmed', 'ongoing', 'completed', 'canceled', 'payment_failed'];

    public const PAYMENT_STATUSES = ['paid', 'unpaid'];

    public const BOOKING_TYPES = ['instant', 'scheduled'];

    /** Columns the trip lists can be sorted by (`sort` query key); anything else keeps the default order. */
    public const SORTABLE = ['id', 'created_at', 'schedule_at', 'customer', 'provider', 'item_quantity', 'driven_by', 'trip_type', 'trip_amount', 'trip_status'];

    /** Page sizes the trip lists offer (`per_page` query key); anything else uses the default. */
    public const PER_PAGE = [10, 20, 50, 100];

    public static function perPage(Request $request): int
    {
        $size = (int) $request->input('per_page');

        return in_array($size, self::PER_PAGE, true) ? $size : (int) config('default_pagination');
    }

    /** Relations the list rows draw; the exports load a lighter set. */
    public const LIST_RELATIONS = ['customer.storage', 'proDiscount', 'assignedVehicle', 'assignedDriver.driver.storage', 'trip_details.vehicle.storage', 'trip_details.tripVehicleDetails'];

    /**
     * @param int|null $providerId the vendor's own store: forces the scope and ignores the
     *                             admin-only provider / zone filters.
     */
    public static function fromRequest(Request $request, ?int $providerId = null): array
    {
        $ids = fn ($value) => array_values(array_filter(array_map('intval', (array) $value)));
        $pick = fn ($value, array $allowed) => in_array($value, $allowed, true) ? $value : null;

        $drivenBy = $pick($request->input('driven_by'), RentalTripTypes::FLOWS);
        // Self-driven trips are never distance-based, so self + a distance type is kept and matches no
        // trip (an empty list), rather than being dropped and listing every self trip. The filter form
        // greys those types out, so only a typed address can send the pair.
        $tripTypes = RentalTripTypes::STORED_TYPES;

        $providerIds = $ids($request->input('provider_ids'));
        // The provider details page exports through this route with a single provider_id.
        if ($request->filled('provider_id')) {
            $providerIds[] = (int) $request->input('provider_id');
        }

        $filters = [
            'provider_id' => $providerId,
            'status' => $pick($request->input('status'), self::STATUS_TABS),
            'provider_ids' => $providerId ? [] : array_values(array_unique(array_filter($providerIds))),
            'vehicle_ids' => $ids($request->input('vehicle_ids')),
            'zone_ids' => $providerId ? [] : $ids($request->input('zone_ids')),
            'trip_statuses' => array_values(array_intersect((array) $request->input('tripStatus', []), self::TRIP_STATUSES)),
            'driven_by' => $drivenBy,
            'trip_type' => $pick($request->input('trip_type'), $tripTypes),
            'payment_status' => $pick($request->input('payment_status'), self::PAYMENT_STATUSES),
            'booking_type' => $pick($request->input('booking_type'), self::BOOKING_TYPES),
            'from_date' => self::date($request->input('from_date')),
            'to_date' => self::date($request->input('to_date')),
            'schedule_from' => self::date($request->input('schedule_from')),
            'schedule_to' => self::date($request->input('schedule_to')),
            'search' => trim((string) $request->input('search', '')),
            // Vendor lists have no vendor column, so they don't sort by it.
            'sort' => in_array($request->input('sort'), $providerId ? array_diff(self::SORTABLE, ['provider']) : self::SORTABLE, true) ? $request->input('sort') : null,
            'direction' => $request->input('direction') === 'desc' ? 'desc' : 'asc',
            'errors' => [],
        ];

        foreach ([['from_date', 'to_date', 'messages.Booking end date must be on or after the start date'],
                  ['schedule_from', 'schedule_to', 'messages.Schedule end date must be on or after the start date']] as [$from, $to, $message]) {
            if ($filters[$from] && $filters[$to] && $filters[$to] < $filters[$from]) {
                // Reported, and the dates stay: an end before its start matches no trip, so the list is
                // empty rather than silently showing every trip as if no range had been given.
                $filters['errors'][] = translate($message);
            }
        }

        return $filters;
    }

    public static function apply(Builder $query, array $filters): Builder
    {
        $status = $filters['status'];

        return $query
            ->when($filters['provider_id'], fn ($q, $id) => $q->where('provider_id', $id))
            ->when($status === 'scheduled', fn ($q) => $q->where('scheduled', 1))
            ->when($status === 'instant', fn ($q) => $q->where('scheduled', 0))
            ->when(in_array($status, self::TRIP_STATUSES, true), fn ($q) => $q->where('trip_status', $status))
            ->when($filters['provider_ids'], fn ($q, $ids) => $q->whereIn('provider_id', $ids))
            ->when($filters['vehicle_ids'], fn ($q, $ids) => $q->whereHas('trip_details', fn ($d) => $d->whereIn('vehicle_id', $ids)))
            ->when($filters['zone_ids'], fn ($q, $ids) => $q->whereHas('provider', fn ($p) => $p->whereIn('zone_id', $ids)))
            ->when($filters['trip_statuses'], fn ($q, $statuses) => $q->whereIn('trip_status', $statuses))
            ->when($filters['driven_by'], fn ($q, $flow) => $q->where('driven_by', $flow))
            ->when($filters['trip_type'], fn ($q, $type) => $q->where('trip_type', $type))
            ->when($filters['payment_status'] === 'paid', fn ($q) => $q->where('payment_status', 'paid'))
            // Unpaid means not yet fully paid, so partially paid trips are included.
            ->when($filters['payment_status'] === 'unpaid', fn ($q) => $q->where(fn ($w) => $w->where('payment_status', '!=', 'paid')->orWhereNull('payment_status')))
            ->when($filters['booking_type'], fn ($q, $type) => $q->where('scheduled', $type === 'scheduled' ? 1 : 0))
            ->when($filters['from_date'], fn ($q, $date) => $q->where('created_at', '>=', $date.' 00:00:00'))
            ->when($filters['to_date'], fn ($q, $date) => $q->where('created_at', '<=', $date.' 23:59:59'))
            ->when($filters['schedule_from'], fn ($q, $date) => $q->where('schedule_at', '>=', $date.' 00:00:00'))
            ->when($filters['schedule_to'], fn ($q, $date) => $q->where('schedule_at', '<=', $date.' 23:59:59'))
            ->when($filters['search'] !== '', fn ($q) => self::search($q, $filters['search']))
            ->withSum('trip_details as item_quantity', 'quantity')
            ->tap(fn ($q) => self::sort($q, $filters['sort'] ?? null, $filters['direction'] ?? 'asc'));
    }

    /**
     * Orders by a whitelisted column (never raw input); id always breaks ties so paging (list
     * and streamed export) is stable. Sorts on related values use subqueries rather than the
     * `item_quantity` alias, because an export's count() keeps the ORDER BY but drops the alias.
     */
    private static function sort(Builder $query, ?string $sort, string $direction): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        if (! in_array($sort, self::SORTABLE, true)) {
            // Default: newest booking first (the schedule time stays a sortable column).
            $query->orderBy('created_at', 'desc')->orderBy('id', 'desc');

            return;
        }

        match ($sort) {
            // A guest trip has no user row: its contact name (the one the list shows) sorts instead.
            'customer' => $query->orderByRaw(
                "COALESCE((SELECT CONCAT(COALESCE(f_name, ''), ' ', COALESCE(l_name, '')) FROM users WHERE users.id = trips.user_id), "
                ."JSON_UNQUOTE(JSON_EXTRACT(trips.user_info, '$.contact_person_name'))) ".$direction
            ),
            'provider' => $query->orderBy(DB::table('stores')->select('name')->whereColumn('stores.id', 'trips.provider_id'), $direction),
            'item_quantity' => $query->orderBy(DB::table('trip_details')->selectRaw('COALESCE(SUM(quantity), 0)')->whereColumn('trip_details.trip_id', 'trips.id'), $direction),
            // Status follows the trip's flow rather than the alphabet.
            'trip_status' => $query->orderByRaw("FIELD(trip_status, '".implode("', '", self::TRIP_STATUSES)."') ".$direction),
            default => $query->orderBy($sort, $direction),
        };

        $query->orderBy('id', $direction);
    }

    /** Header link data for a sortable column: the URL that toggles it and its current direction (null when unsorted). */
    /**
     * The provider chips the admin filter shows for the ids it is holding -- id and name only,
     * which is all the chip prints.
     */
    public static function selectedProviders(array $providerIds)
    {
        return count($providerIds) > 0
            ? Store::whereIn('id', $providerIds)->get(['id', 'name'])
            : collect();
    }

    /** The vehicle chips the admin filter shows for the ids it is holding -- id and name only. */
    public static function selectedVehicles(array $vehicleIds)
    {
        return count($vehicleIds) > 0
            ? Vehicle::whereIn('id', $vehicleIds)->get(['id', 'name'])
            : collect();
    }

    public static function sortLink(string $column): array
    {
        $sorted = request('sort') === $column;
        $direction = $sorted ? (request('direction') === 'desc' ? 'desc' : 'asc') : null;

        return [
            'url' => request()->fullUrlWithQuery(['sort' => $column, 'direction' => $direction === 'asc' ? 'desc' : 'asc', 'page' => null]),
            'direction' => $direction,
        ];
    }

    /** How many sidebar filters are active, for the badge on the Filter button. */
    public static function activeCount(array $filters): int
    {
        return collect([
            $filters['zone_ids'], $filters['provider_ids'], $filters['vehicle_ids'], $filters['trip_statuses'], $filters['driven_by'],
            $filters['trip_type'], $filters['payment_status'], $filters['booking_type'],
            $filters['from_date'] || $filters['to_date'], $filters['schedule_from'] || $filters['schedule_to'],
        ])->filter()->count();
    }

    /** Every word must match the trip id, the customer's name / email / phone, or the provider's name. */
    private static function search(Builder $query, string $search): void
    {
        foreach (preg_split('/\s+/', $search) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function ($q) use ($like) {
                $q->where('id', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('f_name', 'like', $like)
                        ->orWhere('l_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like))
                    ->orWhereHas('provider', fn ($p) => $p->where('name', 'like', $like)->orWhere('phone', 'like', $like));
            });
        }
    }

    private static function date($value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->format('Y-m-d') === $value ? $value : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
