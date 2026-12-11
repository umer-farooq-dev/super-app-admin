<?php

namespace Modules\Rental\Services\Trip;

use App\CentralLogics\Helpers;
use App\Models\User;
use App\Services\BaseService;
use Carbon\Carbon;
use App\Models\CashBackHistory;
use App\Scopes\ZoneScope;
use App\Traits\Customer\PersonalizationTrait;
use App\Traits\Payment\PaymentRedirectLinkTrait;
use App\Traits\Marketing\CouponDiscountTrait;
use App\Traits\Payment\CustomerTransactionsTrait;
use App\Traits\Store\StoreDataTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Rental\Exceptions\BookingRejected;
use Modules\Rental\Support\CouponContext;
use Modules\Rental\Support\RentalPriceCalculator;
use Modules\Rental\Support\RentalTripCharges;
use Modules\Rental\Support\RentalTripLimits;
use Modules\Rental\Support\RentalTripTypes;
use Modules\TaxModule\Services\CalculateTaxService;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Rental\Events\TripBooked;
use Modules\Rental\Events\TripPaymentStatusChanged;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Events\TripAssignmentChanged;
use Modules\Rental\Entities\PartialPayment;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Traits\TripLogicTrait;
use Modules\Rental\Services\Trip\TripVehicleDetailsService;
use Modules\Rental\Services\Trip\TripDetailsService;
use Modules\Rental\Services\Trip\TripsService;
use Modules\Rental\Services\Cart\RentalCartService;
use Modules\Rental\Services\Vehicle\VehicleService;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Entities\VehicleDriver;
use Modules\Rental\Entities\VehicleIdentity;
use Modules\Rental\Entities\TripVehicleDetails;
use Modules\Rental\Services\Vehicle\VehicleReviewService;
use Modules\Rental\Services\Report\ProviderEarningStatisticsService;
use Modules\Rental\Services\Report\ProviderTaxReportService;
use App\Services\Customer\UserService;
use App\Services\Store\StoreService;
use App\Services\Zone\ZoneService;
use App\Traits\System\ReelsAddonTrait;

class TripService extends BaseService
{
    use ReelsAddonTrait;
    use TripLogicTrait, PersonalizationTrait, PaymentRedirectLinkTrait, StoreDataTrait, CouponDiscountTrait, CustomerTransactionsTrait;

    private const CUSTOMER_LIST_RELATIONS = [
        'deposit',
        'provider:id,name,logo,cover_photo,phone',
        'provider.storage',
        'proDiscount',
        'trip_details',
        'vehicle_identity.driver_data:id,first_name,last_name,email,phone,image',
        'vehicle_identity.driver_data.storage',
        'vehicle_identity.vehicles:id,name,thumbnail',
        'vehicle_identity.vehicles.storage',
        'trip_details.vehicle:id,name,thumbnail,hourly_price,distance_price,provider_id',
        'trip_details.vehicle.storage',
    ];

    private const LAST_TRIP_LIMIT = 10;

    private const LIST_STATUSES = ['pending', 'confirmed', 'ongoing', 'completed', 'canceled', 'payment_failed'];

    private const CLOSED_STATUSES = ['completed', 'canceled'];

    /**
     * Where a trip may go next (AP-057/061): no step back and none skipped. A trip not listed
     * (payment_failed) keeps its own rules; completed and canceled are final (isClosed).
     */
    private const NEXT_STATUSES = [
        'pending' => ['confirmed', 'canceled'],
        'confirmed' => ['ongoing', 'canceled'],
        'ongoing' => ['completed', 'canceled'],
    ];

    private const PANEL_STATUSES = ['pending', 'confirmed', 'ongoing', 'completed', 'canceled'];

    private const UNPAID_STATUSES = ['payment_failed'];

    private const SETTLED_METHODS = ['cash_payment', 'wallet'];

    private const UNPAID_WINDOW_MONTHS = 1;

    private const DETAIL_RELATIONS = [
        'customer:id,f_name,l_name,phone,email,image',
        'customer.storage',
        'provider:id,name,logo,cover_photo,phone',
        'provider.storage',
        'proDiscount',
        'deposit',
        'vehicle_identity.driver_data:id,first_name,last_name,email,phone,image',
        'vehicle_identity.driver_data.storage',
        'vehicle_identity.vehicle_identity_data:id,vin_number,license_plate_number',
        'vehicle_identity.vehicles:id,name,thumbnail',
        'vehicle_identity.vehicles.storage',
    ];

    private const EARNING_STATUSES = ['refunded', 'completed'];

    private const TAX_STATUSES = ['completed', 'refund_requested', 'refund_request_canceled'];

    private const TAX_ORDER_COLUMNS = ['id', 'trip_amount', 'tax_amount', 'trip_type', 'created_at', 'trip_status', 'payment_status'];

    private $cashBackResolver = null;

    public function couponUsage(mixed $customerId): array
    {
        return $customerId ? Trips::userCouponUsage(userId: $customerId)->all() : [];
    }

    /**
     * Whether this customer has never taken a trip -- what a first_order coupon is offered on.
     *
     * Trips, not orders: CouponService::firstOrderEligible() answers this through
     * OrderService::hasNoPastOrders(), which reads the `orders` table -- a rental customer never
     * appears there, so it would call everybody a first-timer. Guest trips are excluded on the
     * same reasoning as the order-side check.
     */
    public function hasNoPastTrips(mixed $customerId): bool
    {
        return $customerId
            ? Trips::where('user_id', $customerId)->where('is_guest', 0)->doesntExist()
            : false;
    }

    public function providerStats(mixed $providerId): array
    {
        // Monday week clamped to the month, as the vendor app's earnings.
        $starts = ProviderEarningStatisticsService::periodStarts();
        $row = app(TripsService::class)->query()
            ->where('provider_id', $providerId)
            ->whereIn('trip_status', self::EARNING_STATUSES)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN completed >= ? THEN 1 ELSE 0 END) as today', [$starts['today']])
            ->selectRaw('SUM(CASE WHEN completed >= ? THEN 1 ELSE 0 END) as this_week', [$starts['this_week']])
            ->selectRaw('SUM(CASE WHEN completed >= ? THEN 1 ELSE 0 END) as this_month', [$starts['this_month']])
            ->toBase()
            ->first();

        return [
            'order_count' => (int) $row->total,
            'todays_order_count' => (int) $row->today,
            'this_week_order_count' => (int) $row->this_week,
            'this_month_order_count' => (int) $row->this_month,
        ];
    }

    public function getProviderList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $trips = app(TripsService::class)->query()->where('provider_id', $filters['provider_id'] ?? null)
            ->when(in_array($filters['trip_status'] ?? null, self::LIST_STATUSES, true),
                fn ($query) => $query->where('trip_status', $filters['trip_status']))
            ->when($filters['driven_by'] ?? null, fn ($query, $drivenBy) => $query->where('driven_by', $drivenBy))
            // One-way also finds trips booked as distance-wise before the split: they were read as one-way.
            ->when($filters['trip_type'] ?? null, fn ($query, $type) => $query->whereIn('trip_type',
                $type === RentalTripTypes::ONE_WAY ? [RentalTripTypes::ONE_WAY, RentalTripTypes::LEGACY_DISTANCE_WISE] : [$type]))
            ->with(['proDiscount', 'deposit'])
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        $trips->getCollection()->transform(fn ($trip) => $this->withProDiscount($trip));

        return $trips;
    }

    /**
     * The Trip History header in the vendor app: completed trips in all, and those completed
     * today, this week and this month (by when they were completed).
     *
     * Also the trip count per list status (`status_counts`, plus `all`) for the list tabs.
     * Weeks start on Monday and are clamped to the month (ProviderEarningStatisticsService::periodStarts).
     *
     * @return array{total_completed: int, today: int, this_week: int, this_month: int, status_counts: array<string, int>}
     */
    public function providerCompletedSummary(mixed $providerId): array
    {
        $starts = ProviderEarningStatisticsService::periodStarts();
        $query = app(TripsService::class)->query()
            ->where('provider_id', $providerId)
            ->selectRaw('COUNT(*) as all_count')
            ->selectRaw("SUM(CASE WHEN trip_status = 'completed' THEN 1 ELSE 0 END) as total_completed")
            ->selectRaw("SUM(CASE WHEN trip_status = 'completed' AND completed >= ? THEN 1 ELSE 0 END) as today", [$starts['today']])
            ->selectRaw("SUM(CASE WHEN trip_status = 'completed' AND completed >= ? THEN 1 ELSE 0 END) as this_week", [$starts['this_week']])
            ->selectRaw("SUM(CASE WHEN trip_status = 'completed' AND completed >= ? THEN 1 ELSE 0 END) as this_month", [$starts['this_month']]);
        foreach (self::LIST_STATUSES as $status) {
            $query->selectRaw("SUM(CASE WHEN trip_status = ? THEN 1 ELSE 0 END) as status_{$status}", [$status]);
        }
        $row = $query->toBase()->first();

        $statusCounts = ['all' => (int) ($row->all_count ?? 0)];
        foreach (self::LIST_STATUSES as $status) {
            $statusCounts[$status] = (int) ($row->{'status_'.$status} ?? 0);
        }

        return [
            'total_completed' => (int) ($row->total_completed ?? 0),
            'today' => (int) ($row->today ?? 0),
            'this_week' => (int) ($row->this_week ?? 0),
            'this_month' => (int) ($row->this_month ?? 0),
            'status_counts' => $statusCounts,
        ];
    }

    public function findForProvider(mixed $tripId, mixed $providerId, array $relations = []): ?Trips
    {
        return app(TripsService::class)->query()->where('provider_id', $providerId)
            ->where('id', $tripId)
            ->when($relations, fn ($query) => $query->with($relations))
            ->first();
    }

    public function findProviderDetail(mixed $tripId, mixed $providerId): ?Trips
    {
        $trip = $this->findForProvider($tripId, $providerId, array_merge(self::DETAIL_RELATIONS, [
            'trip_details.vehicle' => fn ($query) => $query
                ->select('id', 'name', 'thumbnail', 'hourly_price', 'distance_price', 'day_wise_price', 'discount_type', 'discount_price',
                    'driver_discount_type', 'driver_discount', 'self_discount_type', 'self_discount', 'round_way_stay_charge')
                ->with(['prices', 'storage'])
                ->withCount('vehicleIdentities as total_vehicle_count'),
        ]));

        if (! $trip) {
            return null;
        }

        $this->withProDiscount($trip);

        if ($trip->customer) {
            $trip->customer->trips_count = $trip->customer->trips()->count();
        }

        return $trip;
    }

    public function isClosed(Trips $trip): bool
    {
        return in_array($trip->trip_status, self::CLOSED_STATUSES, true);
    }

    public function hasAssignedVehicle(Trips $trip): bool
    {
        return count($trip->assignedVehicle) > 0;
    }

    public function hasDeletedVehicle(Trips $trip): bool
    {
        return $trip->trip_details->contains(fn ($detail) => ! $detail->vehicle);
    }

    /**
     * The admin and provider panels' payment-status change, in one transaction.
     *
     * Same contract as `panelUpdateStatus()`: null when it went through, otherwise the message to
     * show. `level` is part of the answer because one refusal is not an error -- marking an
     * already-paid trip paid reports success, which is what both panels have always done.
     */
    public function panelUpdatePaymentStatus(Trips $trip, string $status, array $actor): ?array
    {
        DB::beginTransaction();

        try {
            if ($status == 'paid' && ! $this->fareIsPayable($trip)) {
                DB::rollBack();

                return ['level' => 'error', 'message' => translate('messages.The fare can be marked paid after the trip is completed')];
            }

            if ($refusal = $this->paymentStatusBlocked($trip, $status)) {
                DB::rollBack();

                return ['level' => 'error', 'message' => $refusal];
            }

            if ($trip->payment_status == 'paid' && $status == 'paid') {
                DB::rollBack();

                return ['level' => 'success', 'message' => translate('messages.This trip is already paid')];
            }

            $trip->payment_method = $trip->payment_method ?? 'cash_payment';
            $trip->payment_status = $status;
            $trip->save();

            if ($trip->trip_status == 'completed' && $trip->payment_status == 'paid' && ! $trip->trip_transaction) {
                if (self::create_transaction($trip, $actor['transaction_by']) === false) {
                    DB::rollBack();

                    return ['level' => 'error', 'message' => translate('Failed to create transaction')];
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return ['level' => 'error', 'message' => translate('Something wrong')];
        }

        $this->announce(fn () => TripPaymentStatusChanged::dispatch($trip));

        return null;
    }

    /**
     * The admin and provider panels' status change, in one transaction.
     *
     * Returns null when the change went through, or `['message' => ...]` when it was refused; the
     * caller turns that into its own toast. `$actor` carries everything the two panels disagree
     * about -- which cancellation-reason list applies, the name recorded against the cancellation,
     * the document approver, the transaction's actor, and who the status event names.
     *
     * The lookup deliberately stays with the caller: the admin eager-loads `trip_details` while
     * the provider scopes the query to its own store, and a trip the caller cannot see has always
     * been a redirect with a toast rather than a 404.
     *
     * **Not `updateStatus()` above**, which is the vendor app's. That one stores the cancellation
     * reason untruncated where the panels cut it at 255 characters, and on completion it also runs
     * `completeTrip()`, recording a personalization action per vehicle that neither panel has ever
     * done. Folding either into the other would change a live surface, so the two stay apart --
     * the divergence is recorded as D-82 for a product decision.
     */
    public function panelUpdateStatus(Trips $trip, string $status, array $actor, array $input = []): ?array
    {
        DB::beginTransaction();

        try {
            $totalVehicle = count($trip->assignedVehicle);
            $hasDeletedVehicle = $this->hasDeletedVehicle($trip);

            if ($blocked = $this->statusChangeBlocked($trip, $status)) {
                DB::rollBack();

                return ['message' => $blocked['message']];
            }

            // Panel cancel / deny takes one of this panel's active reasons, as the vendor API does.
            $reason = $input['cancellation_reason'] ?? null;
            if ($status == 'canceled' && ! app(TripCancelReasonService::class)->isActiveReason($actor['reason_audience'], $reason)) {
                DB::rollBack();

                return ['message' => translate('messages.Select a valid cancellation reason')];
            }

            if ($trip->trip_status != 'pending' && $status == 'pending') {
                $trip->vehicle_identity()->delete();
            }

            if (in_array($status, ['ongoing', 'completed']) && $totalVehicle <= 0 && ! $hasDeletedVehicle) {
                DB::rollBack();

                return ['message' => translate('messages.At first assign a vehicle')];
            }

            if ($status == 'completed' && $refusal = app(TripSettlementService::class)->returnTimeRefusal($trip, $input['returned_at'] ?? null)) {
                DB::rollBack();

                return ['message' => $refusal['message']];
            }

            if ($status == 'canceled') {
                $trip->canceled_by = $actor['canceled_by'];
                // Deny / cancel popup: a reason from the list plus an optional note.
                $trip->cancellation_reason = mb_substr(trim((string) $reason), 0, 255);
                $trip->cancellation_note = mb_substr(trim((string) ($input['cancellation_note'] ?? null)), 0, 1000) ?: null;
                foreach ($trip->trip_details as $detail) {
                    $detail?->vehicle?->total_trip > 0 ? $detail?->vehicle?->decrement('total_trip', $detail->quantity) : '';
                }
                $this->releaseUnits($trip);
                Helpers::increment_order_count($trip->provider);
            }

            // Extra time (automatic), and the fuel / toll entered in the completion dialog, are
            // settled before the trip is marked completed so its commission transaction sees them.
            if ($status == 'completed') {
                app(TripSettlementService::class)->settle($trip, array_intersect_key(
                    $input,
                    array_flip(['returned_at', 'fuel_cost', 'toll_cost', 'settlement_note'])
                ));
            }

            if ($status == 'confirmed' && $trip->driven_by === RentalTripTypes::SELF) {
                app(RentalCustomerDocumentService::class)->approveForTrip($trip, $actor['documents_by'], $actor['approver_id']);
            }

            $trip->trip_status = $status;
            $trip[$status] = now();
            $trip->save();

            if ($status == 'completed' && $trip->payment_status == 'paid' && ! $trip->trip_transaction) {
                if (self::create_transaction($trip, $actor['transaction_by']) === false) {
                    DB::rollBack();

                    return ['message' => translate('Failed to create transaction')];
                }
            }

            if ($status == 'completed') {
                TripVehicleDetails::where('trip_id', $trip->id)->update(['is_completed' => 1]);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return ['message' => translate('Something wrong')];
        }

        $this->announce(fn () => TripStatusChanged::dispatch($trip, $actor['changed_by']));

        return null;
    }

    private function announce(callable $dispatch): void
    {
        try {
            $dispatch();
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function updateStatus(Trips $trip, array $data): bool
    {
        $status = $data['trip_status'];

        // Extra time, fuel and toll are settled before the trip is marked completed, so the
        // commission transaction made below already sees them.
        if ($status === 'completed') {
            app(TripSettlementService::class)->settle($trip, $data);
        }

        if ($status === 'confirmed' && $trip->driven_by === RentalTripTypes::SELF) {
            app(RentalCustomerDocumentService::class)->approveForTrip($trip, 'vendor', $data['actor_id'] ?? null);
        }

        if ($status === 'canceled') {
            $trip->canceled_by = 'vendor';
            $trip->cancellation_reason = $data['cancellation_reason'] ?? null;
            $trip->cancellation_note = ! empty($data['cancellation_note']) ? mb_substr(trim($data['cancellation_note']), 0, 1000) : null;
            foreach ($trip->trip_details as $detail) {
                if ($detail?->vehicle?->total_trip > 0) {
                    $detail->vehicle->decrement('total_trip', $detail->quantity);
                }
            }
            $this->releaseUnits($trip);
            Helpers::increment_order_count($trip->provider);
        } elseif ($trip->trip_status !== 'pending' && $status === 'pending') {
            $trip->vehicle_identity()->delete();
        } elseif ($status === 'completed' && $trip->payment_status === 'paid' && ! $trip->trip_transaction) {
            if (self::create_transaction($trip, 'vendor') === false) {
                return false;
            }
        }

        $trip->trip_status = $status;
        $trip[$status] = now();
        $trip->save();

        // A paid deposit is claimed by the customer afterwards (TripDepositService::claim), not refunded here.

        if ($status === 'completed') {
            $this->completeTrip($trip);
        }

        return true;
    }

    /**
     * Where a self-driven trip starts: the provider's own location (C-D25). Null when the provider
     * has no coordinates, in which case the customer's pickup stands.
     *
     * @return array{lat: string, lng: string, location_name: ?string}|null
     */
    public function selfDrivenPickup(mixed $providerId): ?array
    {
        $provider = $providerId ? \App\Models\Store::query()->whereKey($providerId)->first(['id', 'latitude', 'longitude', 'address']) : null;
        if (! $provider || $provider->latitude === null || $provider->longitude === null) {
            return null;
        }

        return ['lat' => (string) $provider->latitude, 'lng' => (string) $provider->longitude, 'location_name' => $provider->address];
    }

    /** Whether the provider's pickup zones cover the customer's point (no point sent = not checked). */
    public function providerServesPoint(mixed $providerId, mixed $point): bool
    {
        $lat = data_get($point, 'lat');
        $lng = data_get($point, 'lng');
        if (! $providerId || ! $lat || ! $lng) {
            return true;
        }

        $zones = app(ZoneService::class)->findIdsByCoordinates($lat, $lng);

        return $zones !== [] && \App\Models\Store::query()->whereKey($providerId)->servingPickupZones($zones)->exists();
    }

    /**
     * Self-driven needs a signed-in customer with the required documents on file and not expired
     * (meeting decision C4); the app opens its upload screen on `code: documents`.
     *
     * @return array{code: string, message: string, status_code: int}|null
     */
    public function selfDrivenDocumentsRefusal(array $context, ?\Carbon\CarbonInterface $until = null): ?array
    {
        if (! empty($context['is_guest']) || empty($context['user_id'])) {
            return ['code' => 'documents', 'message' => translate('messages.Sign in to book a self driven trip'), 'status_code' => 403];
        }

        $documents = app(RentalCustomerDocumentService::class);
        $readiness = $documents->readiness($context['user_id'], $until);

        if ($readiness['licence_ends_before_trip']) {
            return ['code' => 'documents', 'message' => translate('messages.Your driving license expires before this trip ends. Upload a renewed one to book a self driven trip'), 'status_code' => 403];
        }

        return $readiness['ready'] ? null
            : ['code' => 'documents', 'message' => $documents->missingMessage($readiness['missing'], $readiness['expired']), 'status_code' => 403];
    }

    /**
     * Deposit rules on a status change (charges plan step 3): a trip waiting for its deposit can't
     * be confirmed, started or completed, and a self-driven trip already under way can't be
     * cancelled, only completed (C-D17). Null when the change may go ahead.
     *
     * @return array{code: string, message: string}|null
     */
    public function statusChangeBlocked(Trips $trip, ?string $status): ?array
    {
        if ($blocked = $this->transitionBlocked($trip, $status)) {
            return $blocked;
        }

        // Every booked unit goes out with the trip (AP-058); a deleted vehicle can't be assigned.
        if ($status === 'ongoing' && ! $this->hasDeletedVehicle($trip) && ! $this->allUnitsAssigned($trip)) {
            return ['code' => 'vehicle', 'message' => translate('messages.Assign every booked vehicle before starting the trip')];
        }

        return null;
    }

    /**
     * The statuses a panel's dropdown offers: the next steps the trip may take. Starting it is
     * offered before every unit is assigned; choosing it then says what is missing.
     */
    public function nextStatuses(Trips $trip): array
    {
        return array_values(array_filter(
            self::NEXT_STATUSES[$trip->trip_status] ?? self::PANEL_STATUSES,
            fn ($status) => $status !== $trip->trip_status && ! $this->transitionBlocked($trip, $status)
        ));
    }

    /** Order, deposit and document rules on a status change; see statusChangeBlocked(). */
    private function transitionBlocked(Trips $trip, ?string $status): ?array
    {
        // Completed and canceled are final, as the vendor API already holds (isClosed): reopening one
        // would run a settled trip again, and a canceled trip's deposit may already be claimed or returned.
        // Re-cancelling is refused too: it would overwrite who canceled and lower total_trip again.
        if ($this->isClosed($trip)) {
            return ['code' => 'trip_status', 'message' => translate('messages.A completed or canceled trip can not change status')];
        }

        if (isset(self::NEXT_STATUSES[$trip->trip_status]) && ! in_array($status, self::NEXT_STATUSES[$trip->trip_status], true)) {
            return ['code' => 'trip_status', 'message' => translate('messages.This trip can not move from :from to :to', [
                'from' => translate('messages.'.$trip->trip_status), 'to' => translate('messages.'.(string) $status),
            ])];
        }

        if (app(TripDepositService::class)->blocks($trip, $status)) {
            return ['code' => 'deposit_unpaid', 'message' => translate('messages.The customer has not paid the security deposit yet')];
        }

        // Confirming a self-driven trip approves the customer's documents (C-D20), so they must be valid.
        if ($status === 'confirmed' && $trip->driven_by === RentalTripTypes::SELF) {
            $readiness = app(RentalCustomerDocumentService::class)->readiness($trip->is_guest ? null : $trip->user_id);
            if (! $readiness['ready']) {
                return ['code' => 'documents', 'message' => translate('messages.The customer documents are missing or expired')];
            }
        }

        if ($status === 'canceled' && $trip->trip_status === 'ongoing' && $trip->driven_by === RentalTripTypes::SELF) {
            return ['code' => 'trip_status', 'message' => translate('messages.An ongoing self driven trip can only be completed')];
        }

        return null;
    }

    public function allUnitsAssigned(Trips $trip): bool
    {
        return $trip->assignedVehicle()->count() >= (int) $trip->trip_details()->sum('quantity');
    }

    /** Units on a canceled trip go back to the provider's bookable stock. */
    public function releaseUnits(Trips $trip): void
    {
        app(TripVehicleDetailsService::class)->markCompletedForTrip($trip->id);
    }

    /**
     * A completed trip whose fare already went into the books (trip_transaction) can't go back to
     * unpaid (AP-057): the commission and wallet entries would stay. Null when the change may go ahead.
     */
    public function paymentStatusBlocked(Trips $trip, ?string $status): ?string
    {
        return $status === 'unpaid' && $trip->trip_status === 'completed' && $trip->trip_transaction()->exists()
            ? translate('messages.A paid trip with a settled transaction can not be marked unpaid')
            : null;
    }

    /**
     * Rental fares are paid once the trip ends: completion settles extra time, fuel and toll into
     * `trip_amount`, so a payment taken earlier would miss them.
     */
    public function fareIsPayable(Trips $trip): bool
    {
        // A trip marked payment_failed before the fail hook stopped doing that to completed trips
        // is still a finished trip waiting for its fare.
        return $trip->trip_status === 'completed'
            || ($trip->trip_status === 'payment_failed' && $trip->statusBeforePaymentFailure() === 'completed');
    }

    public function updatePaymentStatus(Trips $trip, array $data): bool
    {
        if (($data['payment_status'] ?? null) === 'paid' && ! $this->fareIsPayable($trip)) {
            return false;
        }

        DB::beginTransaction();

        $trip->payment_status = $data['payment_status'];
        $trip->payment_method = $data['payment_method'] ?? $trip->payment_method ?? 'cash_payment';
        $trip->transaction_reference = $data['transaction_reference'] ?? $trip->transaction_reference;
        $trip->save();

        if ($trip->trip_status === 'completed' && $trip->payment_status === 'paid' && ! $trip->trip_transaction
            && self::create_transaction($trip, 'vendor') === false) {
            DB::rollBack();

            return false;
        }

        DB::commit();

        return true;
    }

    /** A self-driven trip has no driver: the customer drives. */
    public function takesDrivers(Trips $trip): bool
    {
        return $trip->driven_by !== RentalTripTypes::SELF;
    }

    /**
     * Why these drivers can't go on this trip, or null when they can: only the trip's own store's
     * drivers, each on one vehicle row of this trip, and no inactive driver — except one already on
     * that same row, so re-saving the modal doesn't fail after a driver is switched off.
     */
    public function driverAssignmentRefusal(Trips $trip, array $driverMap): ?string
    {
        $driverMap = array_filter($driverMap, fn ($driverId) => $driverId !== null && $driverId !== '');
        $driverIds = collect($driverMap)->map(fn ($id) => (int) $id)->unique();

        $drivers = VehicleDriver::forStore($trip->provider_id)->whereIn('id', $driverIds)->pluck('status', 'id');
        if ($drivers->count() !== $driverIds->count()) {
            return translate('No data found');
        }

        if ($driverIds->count() !== count($driverMap)) {
            return translate('messages.A driver can be assigned to only one vehicle of the trip');
        }

        $current = $trip->vehicle_identity()->whereIn('id', array_keys($driverMap))->pluck('vehicle_driver_id', 'id');
        if ($current->count() !== count($driverMap)) {
            return translate('No data found');
        }

        foreach ($driverMap as $detailId => $driverId) {
            if (! $drivers[(int) $driverId] && (int) $current[$detailId] !== (int) $driverId) {
                return translate('messages.An inactive driver can not be assigned');
            }
        }

        // A driver already out on another overlapping open trip can't take this one; one kept on
        // its own row is re-saved as is.
        $newDriverIds = collect($driverMap)->filter(fn ($driverId, $detailId) => (int) $current[$detailId] !== (int) $driverId)->map(fn ($id) => (int) $id)->values()->all();
        if ($newDriverIds && $this->busyDriverIds($trip, $newDriverIds) !== []) {
            return translate('messages.A selected driver is already on another trip at this time');
        }

        return null;
    }

    public function assignDrivers(Trips $trip, array $driverMap): ?array
    {
        $rows = [];

        // Only drivers who may drive for the trip's provider: its vendor's, in its zone (decision
        // #33). The detail rows are already held to this trip; the driver ids are not, and anyone
        // else's driver would surface, contact details and all, on this trip's details.
        $driverIds = collect($driverMap)->filter()->unique();
        $ownDrivers = VehicleDriver::forStore($trip->provider_id)->whereIn('id', $driverIds)->count();
        if ($ownDrivers !== $driverIds->count()) {
            return null;
        }

        $changed = $swapped = false;
        foreach ($driverMap as $detailId => $driverId) {
            $detail = app(TripVehicleDetailsService::class)->findForTrip($trip->id, $detailId);

            if (! $detail) {
                return null;
            }

            $previous = $detail->vehicle_driver_id;
            if ((string) $previous !== (string) $driverId) {
                $changed = true;
                $swapped = $swapped || ! empty($previous);
            }

            $detail->vehicle_driver_id = $driverId;
            $detail->save();
            $rows[] = $detail;
        }

        // Re-saving the same drivers tells the customer nothing new.
        if ($changed && collect($driverMap)->filter()->isNotEmpty()) {
            TripAssignmentChanged::dispatch($trip, TripAssignmentChanged::DRIVER, $swapped);
        }

        return $rows;
    }

    public function providerOwnsVehicle(mixed $vehicleId, mixed $providerId): bool
    {
        return app(VehicleService::class)->existsForProvider($vehicleId, $providerId);
    }

    /**
     * Why these units can't go on this trip line, or null (AP-058): only a confirmed trip takes
     * units, they must be units of the line's own vehicle and this store's, exactly the line's
     * quantity, and none may be out on another open trip whose time overlaps this one.
     */
    public function vehicleAssignmentRefusal(Trips $trip, mixed $vehicleId, mixed $detailId, array $identityIds): ?string
    {
        if ($trip->trip_status !== 'confirmed') {
            return translate('messages.Vehicles can be assigned only to a confirmed trip');
        }

        $detail = $trip->trip_details()->whereKey($detailId)->first();
        if (! $detail) {
            return translate('No data found');
        }

        $identityIds = array_values(array_unique(array_filter($identityIds)));
        $ownIdentities = VehicleIdentity::whereIn('id', $identityIds)
            ->where(['vehicle_id' => $detail->vehicle_id, 'provider_id' => $trip->provider_id])
            ->count();
        if ((string) $detail->vehicle_id !== (string) $vehicleId || $ownIdentities !== count($identityIds)) {
            return translate('messages.Select units of the booked vehicle');
        }

        if (count($identityIds) !== (int) $detail->quantity) {
            return translate('messages.Select exactly :quantity vehicles for this booking', ['quantity' => (int) $detail->quantity]);
        }

        if ($this->busyIdentityIds($trip, $identityIds) !== []) {
            return translate('messages.A selected vehicle is already on another trip at this time');
        }

        return null;
    }

    /**
     * Units out on another open trip whose time window (schedule_at to its estimated end) overlaps
     * this trip's: what the assign list leaves out and assignment refuses. One query.
     */
    public function busyIdentityIds(Trips $trip, ?array $identityIds = null): array
    {
        $start = Carbon::parse($trip->schedule_at ?? $trip->created_at);
        $end = $trip->estimated_trip_end_time ? Carbon::parse($trip->estimated_trip_end_time) : $start->copy();
        // A trip with no end time still holds its start minute.
        $end = $end->gt($start) ? $end : $start->copy()->addMinute();

        return TripVehicleDetails::query()
            ->join('trips', 'trips.id', '=', 'trip_vehicle_details.trip_id')
            ->where('trip_vehicle_details.trip_id', '!=', $trip->id)
            // A unit or driver belongs to one provider, so only that provider's trips can hold one.
            ->where('trips.provider_id', $trip->provider_id)
            ->where('trip_vehicle_details.is_completed', 0)
            ->whereNotNull('trip_vehicle_details.vehicle_identity_id')
            ->whereNotIn('trips.trip_status', self::CLOSED_STATUSES)
            ->when($identityIds !== null, fn ($query) => $query->whereIn('trip_vehicle_details.vehicle_identity_id', $identityIds ?: [0]))
            ->where(fn ($query) => Trips::whereOccupies($query, $start, $end))
            ->distinct()
            ->pluck('trip_vehicle_details.vehicle_identity_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Drivers on another open trip whose time window overlaps this trip's: the same window and
     * rule as busyIdentityIds(), on the driver column. One query.
     */
    public function busyDriverIds(Trips $trip, ?array $driverIds = null): array
    {
        $start = Carbon::parse($trip->schedule_at ?? $trip->created_at);
        $end = $trip->estimated_trip_end_time ? Carbon::parse($trip->estimated_trip_end_time) : $start->copy();
        $end = $end->gt($start) ? $end : $start->copy()->addMinute();

        return TripVehicleDetails::query()
            ->join('trips', 'trips.id', '=', 'trip_vehicle_details.trip_id')
            ->where('trip_vehicle_details.trip_id', '!=', $trip->id)
            ->where('trips.provider_id', $trip->provider_id)
            ->where('trip_vehicle_details.is_completed', 0)
            ->whereNotNull('trip_vehicle_details.vehicle_driver_id')
            ->whereNotIn('trips.trip_status', self::CLOSED_STATUSES)
            ->when($driverIds !== null, fn ($query) => $query->whereIn('trip_vehicle_details.vehicle_driver_id', $driverIds ?: [0]))
            ->where(fn ($query) => Trips::whereOccupies($query, $start, $end))
            ->distinct()
            ->pluck('trip_vehicle_details.vehicle_driver_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * The panels' assign-driver modal lists provider.vehicleDriver. Drivers are the vendor's and
     * drive for every Rental provider of theirs in their zone (decision #33), which no single
     * foreign key expresses -- so the list is set here rather than eager-loaded.
     */
    public function loadAssignableDrivers(Trips $trip): void
    {
        $trip->provider?->setRelation('vehicleDriver', VehicleDriver::withStorage()->forStore($trip->provider_id)->get());
    }

    /**
     * The panels' assign-driver modal: drops the drivers busy on an overlapping trip from the
     * loaded provider.vehicleDriver list, keeping any already on this trip's rows.
     */
    public function hideBusyDrivers(Trips $trip): void
    {
        $provider = $trip->provider;
        if (! $provider || ! $provider->relationLoaded('vehicleDriver') || ! $this->takesDrivers($trip)) {
            return;
        }

        $busy = array_diff($this->busyDriverIds($trip), $trip->vehicle_identity->pluck('vehicle_driver_id')->filter()->map(fn ($id) => (int) $id)->all());
        if ($busy) {
            $provider->setRelation('vehicleDriver', $provider->vehicleDriver->reject(fn ($driver) => in_array((int) $driver->id, $busy, true))->values());
        }
    }

    /**
     * Puts the units on the trip line, replacing the line's earlier ones. Callers check
     * vehicleAssignmentRefusal() first. Null when the line or a unit is not this trip's and
     * this store's (kept as a guard: one store could otherwise book another's units).
     */
    public function assignVehicles(Trips $trip, array $data): ?array
    {
        $identityIds = array_values(array_unique(array_filter((array) $data['vehicle_identity_ids'])));
        $ownIdentities = VehicleIdentity::whereIn('id', $identityIds)
            ->where(['vehicle_id' => $data['vehicle_id'], 'provider_id' => $trip->provider_id])
            ->count();

        if ($ownIdentities !== count($identityIds) || ! $trip->trip_details()->whereKey($data['trip_details_id'])->exists()) {
            return null;
        }

        $previous = TripVehicleDetails::where(['trip_id' => $trip->id, 'trip_details_id' => $data['trip_details_id']])
            ->whereNotNull('vehicle_identity_id')->pluck('vehicle_identity_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        $rows = DB::transaction(function () use ($trip, $data, $identityIds) {
            $rows = [];

            foreach ($identityIds as $identityId) {
                $detail = app(TripVehicleDetailsService::class)->findOrNewForIdentity($trip->id, $data['vehicle_id'], $identityId);
                $detail->trip_id = $trip->id;
                $detail->vehicle_id = $data['vehicle_id'];
                $detail->trip_details_id = $data['trip_details_id'];
                $detail->vehicle_identity_id = $identityId;
                $detail->estimated_trip_end_time = $trip->estimated_trip_end_time;
                $detail->save();
                $rows[] = $detail;
            }

            // Scoped to this line: two lines of the same vehicle keep each other's units.
            TripVehicleDetails::where(['trip_id' => $trip->id, 'trip_details_id' => $data['trip_details_id']])
                ->whereNotIn('vehicle_identity_id', $identityIds)
                ->delete();

            return $rows;
        });

        $assigned = collect($identityIds)->map(fn ($id) => (int) $id)->sort()->values()->all();
        if ($assigned !== $previous) {
            TripAssignmentChanged::dispatch($trip, TripAssignmentChanged::VEHICLE, $previous !== []);
        }

        return $rows;
    }

    public function applyEdit(mixed $context, Trips $trip, array $data): Trips|array
    {
        return self::getUpdatedTrip($context, $trip, $data);
    }

    public function book(array $input, array $context): array
    {
        $scheduleAt = $this->bookingStart($input);
        $userData = app(RentalCartService::class)->findUserData($context);
        $carts = app(RentalCartService::class)->linesWithVehicles($context);

        if ($carts->isEmpty()) {
            return ['code' => 'cart', 'message' => translate('messages.No vehicle selected. Please choose a vehicle to book'), 'status_code' => 403];
        }

        if (! $userData) {
            return ['code' => 'cart', 'message' => translate('Your location is empty'), 'status_code' => 403];
        }

        // Booking prices whatever the draft holds now; a client that says what it showed is
        // refused when that is no longer it, instead of booking a car the customer never saw.
        if (($input['draft_version'] ?? null) !== null
            && $input['draft_version'] !== app(RentalCartService::class)->draftFingerprint($context)) {
            return ['code' => 'cart', 'message' => translate('messages.Your booking details changed. Please review them and book again'), 'status_code' => 403];
        }

        [$drivenBy, $measure] = $this->tripMeasure($userData, $scheduleAt);

        if ($drivenBy === RentalTripTypes::SELF && ! RentalTripTypes::selfDrivenBookable()) {
            return ['code' => 'trip_type', 'message' => translate('messages.Self driven booking is currently unavailable'), 'status_code' => 403];
        }

        if ($refusal = $this->lengthRefusal($measure)) {
            return $refusal;
        }

        $documentIds = [];
        if ($drivenBy === RentalTripTypes::SELF) {
            if ($refusal = $this->selfDrivenDocumentsRefusal($context, $measure->endTime())) {
                return $refusal;
            }
            $documentIds = app(RentalCustomerDocumentService::class)->readiness($context['user_id'], $measure->endTime())['document_ids'];
            // The customer's pickup point found this provider (search lists only providers whose
            // pickup zones cover it); the trip itself starts at the provider's location (C-D25).
            $providerId = $input['provider_id'] ?? $carts->first()?->provider_id;
            if (! $this->providerServesPoint($providerId, $userData->pickup_location)) {
                return ['code' => 'Zone', 'message' => translate('messages.This provider does not serve your pickup point'), 'status_code' => 403];
            }
            if ($pickup = $this->selfDrivenPickup($providerId)) {
                $userData->pickup_location = json_encode($pickup);
            }
        }

        // A reordered round trip carries no return time, and a draft's can pass while it waits.
        if ($measure->type === RentalTripTypes::ROUND_WAY && (! $measure->returnAt || $measure->returnAt->lte($scheduleAt))) {
            return ['code' => 'return_at', 'message' => translate('messages.Return time must be after the pickup time'), 'status_code' => 403];
        }

        $endTime = $measure->endTime();

        $check = $this->validateBooking($input, $scheduleAt, $userData);

        if (data_get($check, 'status_code') === 403) {
            return $check;
        }

        $provider = $check['store'];
        $pickupZone = $check['pickup_zone'];

        if ($carts->contains(fn ($cart) => $cart->vehicle && (int) $cart->vehicle->provider_id !== (int) $provider->id)) {
            return ['code' => 'provider', 'message' => translate('You can not add different provider vehicles'), 'status_code' => 403];
        }

        if ($limit = RentalTripLimits::violation($provider->id, $measure)) {
            return ['code' => 'trip_limits', 'message' => $limit, 'status_code' => 403];
        }

        // A trip that needs a security deposit is held until the deposit is paid (TripHoldService):
        // nobody sees it, the draft stays, and booking's side effects wait for the payment.
        $chargesSnapshot = RentalTripCharges::snapshot($carts, $drivenBy);
        $deposit = app(TripDepositService::class)->amountFor($chargesSnapshot);
        $holds = $deposit > 0 && ! $context['is_guest'] && $context['user_id'];
        $walletDeposit = $holds && ($input['deposit_payment_method'] ?? null) === 'wallet';

        if ($walletDeposit && ($refusal = $this->walletDepositRefusal($context['user_id'], $deposit))) {
            return $refusal;
        }

        $fingerprint = $holds ? app(RentalCartService::class)->draftFingerprint($context) : null;

        return DB::transaction(function () use ($input, $context, $carts, $userData, $scheduleAt, $endTime, $provider, $pickupZone, $drivenBy, $measure, $documentIds, $chargesSnapshot, $holds, $walletDeposit, $fingerprint) {
            if ($holds) {
                // One held trip per customer per device: booking again replaces this draft's last
                // attempt. clearFor() locks the customer's row for the rest of this transaction, so
                // a double tap or a second device waits here; once through, the draft must still be
                // the one priced above — a payment placing the last attempt meanwhile has cleared it.
                app(TripHoldService::class)->clearFor($context['user_id'], $context['checkout_key'] ?? null);
                if (app(RentalCartService::class)->draftFingerprint($context) !== $fingerprint) {
                    throw new BookingRejected(['code' => 'cart', 'message' => translate('messages.Your booking details changed. Please review them and book again'), 'status_code' => 403]);
                }
            }

            $coupon = null;
            $couponDiscountBy = 'none';

            if ($input['coupon_code'] ?? null) {
                $couponCheck = self::couponCheck($this->couponContext($input, $context), ! $holds);

                if (data_get($couponCheck, 'code') === 'coupon') {
                    throw new BookingRejected($couponCheck);
                }

                $coupon = data_get($couponCheck, 'coupon');
                $couponDiscountBy = data_get($couponCheck, 'coupon_discount_by');
            }

            $details = $this->buildTripDetails($input, $userData, $carts, $scheduleAt, $endTime, $provider, ! $holds, lock: true);

            if (data_get($details, 'code') === 'details_data') {
                throw new BookingRejected($details);
            }

            if ($refusal = $this->couponMinPurchaseRefusal($coupon, $details)) {
                throw new BookingRejected($refusal);
            }

            $quantity = data_get($details, 'quantity');
            $discountOnTripBy = data_get($details, 'discount_on_trip_by');
            $detailRows = data_get($details, 'details_data');

            $pricing = $this->priceDraft($details, $coupon, $context, $provider);
            $tax = $pricing['tax'];
            $taxMap = $tax['taxMap'];
            $proOffer = $pricing['pro_offer'];
            $proDiscount = $pricing['pro_discount'];

            $trip = $this->persistTrip($input, [
                'user_id' => $context['user_id'],
                'pickup_zone_id' => $pickupZone->id,
                'is_guest' => $context['is_guest'],
                'schedule_at' => $scheduleAt,
                'estimated_trip_end_time' => $endTime,
                'user_data' => $userData,
                'provider' => $provider,
                'coupon' => $coupon,
                'discount_on_trip' => $pricing['discount_on_trip'],
                'coupon_discount_amount' => $pricing['coupon_discount'],
                'coupon_discount_by' => $couponDiscountBy,
                'coupon_code' => $coupon?->code,
                'tax_amount' => $tax['tax_amount'],
                'tax_status' => $tax['tax_status'],
                'tax_included' => $tax['tax_included'],
                'tax_percentage' => data_get($tax, 'taxData.totalTaxPercent', 0),
                'trip_amount' => $pricing['total'],
                'discount_on_trip_by' => $discountOnTripBy,
                'additional_charge' => $pricing['additional_charge'],
                'distance' => $userData->distance ?? 0,
                'estimated_hours' => $userData->estimated_hours ?? 0,
                'trip_type' => $measure->type,
                'driven_by' => $drivenBy,
                'duration' => $measure->duration(),
                'return_at' => $measure->returnAt,
                'stay_days' => $measure->stayDays(),
                'charges_snapshot' => $chargesSnapshot,
                'awaiting_deposit' => $holds,
                'hold' => $holds ? array_filter([
                    'checkout_key' => $context['checkout_key'] ?? null,
                ]) + [
                    'fingerprint' => $fingerprint,
                    'pro_offer' => ($proOffer['status'] ?? false) ? $proOffer : null,
                    'pro_discount' => $proDiscount,
                    'reels' => $carts->filter(fn ($cart) => (int) $cart->reel_id > 0)
                        ->map(fn ($cart) => ['reel_id' => (int) $cart->reel_id, 'price' => (float) $cart->price])->values()->all(),
                ] : null,
                'customer_document_ids' => $documentIds ?: null,
                'ref_bonus_amount' => $pricing['referral_discount'],
                'cash_back_id' => null,
                'quantity' => $quantity,
                'pickup_location' => json_encode($userData->pickup_location),
                'destination_location' => json_encode($userData->destination_location),
                'user_info' => json_encode($context['user_info']),
                'receiver_info' => $context['receiver_info'] ?? null,
            ]);

            if (! $holds && $context['is_guest'] == 0 && $context['user_id'] && ($proOffer['status'] ?? false)) {
                $context['pro_record']($trip->id, $proOffer, $proDiscount);
            }

            foreach ($detailRows as $key => $item) {
                $detailRows[$key]['trip_id'] = $trip->id;
                if ($taxMap && isset($taxMap[$item['vehicle_id']])) {
                    $detailRows[$key]['tax_percentage'] = $taxMap[$item['vehicle_id']]['totalTaxPercent'];
                    $detailRows[$key]['tax_status'] = $taxMap[$item['vehicle_id']]['include'] == 1 ? 'included' : 'excluded';
                    $detailRows[$key]['tax_amount'] = $taxMap[$item['vehicle_id']]['totalTaxamount'];
                }
                unset($detailRows[$key]['category_id']);
            }

            app(TripDetailsService::class)->insertMany($detailRows);

            $orderTaxIds = data_get($tax, 'taxData.orderTaxIds', []);
            if (count($orderTaxIds)) {
                CalculateTaxService::updateOrderTaxData(orderId: $trip->id, orderTaxIds: $orderTaxIds);
            }

            if ($holds) {
                // Paid from the wallet in the same call: if the wallet can't pay, nothing was booked.
                if ($walletDeposit && ! app(TripDepositService::class)->payWithWallet($trip)) {
                    throw new BookingRejected(['code' => 'payment', 'message' => translate('Wallet payment could not be completed'), 'status_code' => 403]);
                }

                // Placed by a wallet deposit: place() has already told the provider.
                return ['trip' => $trip, 'held' => (bool) $trip->awaiting_deposit, 'announced' => ! $trip->awaiting_deposit];
            }

            $this->recordReelSales($carts, $trip);
            $carts->each(fn ($cart) => $cart->delete());

            if ($trip->is_guest == 0 && $trip->user_id) {
                $this->recordCashBack($trip->trip_amount, $trip->user_id, $trip->id);
            }

            $userData->delete();

            return ['trip' => $trip, 'held' => false, 'announced' => false];
        // A multi-vehicle booking can lock more than one vehicle row (C-RACE1); a retry absorbs the
        // rare deadlock from two such bookings locking the same vehicles in opposite order.
        }, 3);
    }

    /** A wallet deposit at booking: refused before anything is written when the wallet can't pay it. */
    private function walletDepositRefusal(mixed $userId, float $deposit): ?array
    {
        if ((int) Helpers::get_business_settings('wallet_status') !== 1 || storefront_wallet_disabled_for_user($userId)) {
            return ['code' => 'payment', 'message' => translate('This payment method is currently unavailable'), 'status_code' => 403];
        }

        if ((float) User::whereKey($userId)->value('wallet_balance') < $deposit) {
            return ['code' => 'payment', 'message' => translate('Insufficient balance'), 'status_code' => 403];
        }

        return null;
    }

    public function estimateTax(array $input, array $context): array
    {
        $scheduleAt = $this->bookingStart($input);
        $userData = app(RentalCartService::class)->findUserData($context);
        $carts = app(RentalCartService::class)->linesWithVehicles($context);

        if ($carts->isEmpty()) {
            return ['code' => 'cart', 'message' => translate('messages.No vehicle selected. Please choose a vehicle to book'), 'status_code' => 403];
        }

        if (! $userData) {
            return ['code' => 'cart', 'message' => translate('Your location is empty'), 'status_code' => 403];
        }

        [$drivenBy, $measure] = $this->tripMeasure($userData, $scheduleAt);

        if ($drivenBy === RentalTripTypes::SELF && ! RentalTripTypes::selfDrivenBookable()) {
            return ['code' => 'trip_type', 'message' => translate('messages.Self driven booking is currently unavailable'), 'status_code' => 403];
        }

        if ($refusal = $this->lengthRefusal($measure)) {
            return $refusal;
        }

        // A reordered round trip carries no return time, and a draft's can pass while it waits.
        if ($measure->type === RentalTripTypes::ROUND_WAY && (! $measure->returnAt || $measure->returnAt->lte($scheduleAt))) {
            return ['code' => 'return_at', 'message' => translate('messages.Return time must be after the pickup time'), 'status_code' => 403];
        }

        $endTime = $measure->endTime();

        $check = $this->validateBooking($input, $scheduleAt, $userData);

        if (data_get($check, 'status_code') === 403) {
            return $check;
        }

        $provider = $check['store'];
        $coupon = null;

        if ($input['coupon_code'] ?? null) {
            $couponCheck = self::couponCheck($this->couponContext($input, $context), false);

            if (data_get($couponCheck, 'code') === 'coupon') {
                return $couponCheck;
            }

            $coupon = data_get($couponCheck, 'coupon');
        }

        $details = $this->buildTripDetails($input, $userData, $carts, $scheduleAt, $endTime, $provider, false);

        if (data_get($details, 'code') === 'details_data') {
            return $details;
        }

        if ($refusal = $this->couponMinPurchaseRefusal($coupon, $details)) {
            return $refusal;
        }

        $pricing = $this->priceDraft($details, $coupon, $context, $provider, false);
        $tax = $pricing['tax'];
        $digits = (int) config('round_up_to_digit', 2);
        $money = fn ($value) => round((float) $value, $digits);

        return [
            'tax_amount' => $tax['tax_amount'],
            'tax_status' => $tax['tax_status'],
            'tax_included' => $tax['tax_included'],
            // What booking this draft now would charge, from the same calculation (decision 25).
            'breakdown' => [
                'subtotal' => $money($pricing['subtotal']),
                // The vehicles' own discounts and the provider's store discount; the larger is applied.
                'vehicle_discount' => $money($pricing['vehicle_discount']),
                'provider_discount' => $money($pricing['provider_discount']),
                'discount_on_trip' => $money($pricing['discount_on_trip']),
                'discount_on_trip_by' => data_get($details, 'discount_on_trip_by'),
                'coupon_discount' => $money($pricing['coupon_discount']),
                'referral_discount' => $money($pricing['referral_discount']),
                'pro_discount' => $money($pricing['pro_discount']),
                'additional_charge' => $money($pricing['additional_charge']),
                'tax_amount' => $money($tax['tax_amount']),
                'tax_status' => $tax['tax_status'],
                'total' => $money($pricing['total']),
                // Self-driven security deposit: paid separately, never part of `total`.
                'security_deposit' => $money(app(TripDepositService::class)->amountFor(RentalTripCharges::snapshot($carts, $drivenBy))),
            ],
        ];
    }

    public function useCashBackResolver(callable $resolver): void
    {
        $this->cashBackResolver = $resolver;
    }

    public function notifyTripPlaced($trip)
    {
        try {
            $trip->provider?->consumeSubscriptionOrder();
        } catch (\Exception $ex) {
            Log::error('rental.trip_service.notify_trip_placed_failed', [
                'error' => $ex->getMessage(),
                'file' => $ex->getFile().':'.$ex->getLine(),
            ]);
        }

        TripBooked::dispatch($trip);

        return true;
    }

    public function getCustomerList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $trips = app(TripsService::class)->query()->where(['user_id' => $filters['user_id'], 'is_guest' => $filters['is_guest']])
            ->NotHiddenForCustomer()
            ->with(self::CUSTOMER_LIST_RELATIONS)
            // The deposit's claim options read the zone's payment switches (TripDepositService::claimOptions).
            ->with(['zone' => fn ($query) => $query->withoutGlobalScope(ZoneScope::class)->withoutTranslation()
                ->select('id', 'cash_on_delivery', 'digital_payment', 'offline_payment')])
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(
                fn ($group) => $this->matchTripId($group, $search)
            ))
            ->when($filters['trip_status'] ?? null, fn ($query, $status) => $query->where('trip_status', $status))
            ->when(($filters['type'] ?? null) === 'completed', fn ($query) => $query->whereIn('trip_status', ['completed', 'canceled']))
            ->when(($filters['type'] ?? null) === 'running', fn ($query) => $query->whereIn('trip_status', ['pending', 'confirmed', 'ongoing', 'payment_failed']))
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        $trips->getCollection()->transform(fn ($trip) => $this->withProDiscount($trip));
        app(RentalCustomerDocumentService::class)->preloadForTrips($trips->getCollection());

        return $trips;
    }

    /** @param bool $includeHeld the deposit payment also reaches a held trip (TripHoldService) */
    public function findForCustomer(mixed $tripId, array $context, array $relations = [], bool $includeHeld = false): ?Trips
    {
        return app(TripsService::class)->query()->where(['user_id' => $context['user_id'], 'is_guest' => $context['is_guest'], 'id' => $tripId])
            ->when($includeHeld, fn ($query) => $query->withoutGlobalScope(Trips::PLACED_SCOPE))
            ->NotHiddenForCustomer()
            ->when($relations, fn ($query) => $query->with($relations))
            ->first();
    }

    public function findCustomerDetail(mixed $tripId, array $context): ?Trips
    {
        $trip = app(TripsService::class)->query()->where(['user_id' => $context['user_id'], 'is_guest' => $context['is_guest'], 'id' => $tripId])
            ->NotHiddenForCustomer()
            ->with([
                'trip_details.tripVehicleDetails.vehicle_identity_data',
                'trip_details.vehicle:id,name,thumbnail,provider_id',
                'trip_details.vehicle.storage',
                'proDiscount',
                'deposit',
                'vehicle_identity.driver_data:id,first_name,last_name,email,phone,image',
                'vehicle_identity.driver_data.storage',
                'vehicle_identity.vehicle_identity_data:id,vin_number,license_plate_number',
                'vehicle_identity.vehicles:id,name,thumbnail',
                'vehicle_identity.vehicles.storage',
                'provider' => fn ($query) => $query
                    ->select('id', 'name', 'logo', 'cover_photo', 'rating', 'phone', 'reviews_section')
                    ->with('storage')
                    ->with('store_sub')
                    ->withCount('vehicle_identity as total_vehicles'),
            ])
            ->first();

        if (! $trip) {
            return null;
        }

        $this->withProDiscount($trip);
        $this->attachLicencePlates($trip);
        $this->attachIdentityReviews($trip);
        $this->attachProviderSummary($trip);

        return $trip;
    }

    public function getLastList(array $filters = []): Collection
    {
        $trips = app(TripsService::class)->query()->where('user_id', $filters['user_id'])
            ->where('is_guest', 0)
            ->NotHiddenForCustomer()
            ->where('trip_status', 'completed')
            ->whereHas('provider', fn ($query) => $query->where('active', 1))
            ->when($filters['module_id'] ?? null, fn ($query, $id) => $query->where('module_id', $id))
            ->when($filters['provider_id'] ?? null, fn ($query, $id) => $query->where('provider_id', $id))
            ->with([
                'provider:id,name,logo,module_id,zone_id',
                'provider.storage',
                'trip_details:id,trip_id,vehicle_id,quantity',
                'trip_details.vehicle:id,name,thumbnail,provider_id',
                'trip_details.vehicle.storage',
                'proDiscount',
                'deposit',
            ])
            ->latest()
            ->take(self::LAST_TRIP_LIMIT)
            ->get();

        $trips->each(fn ($trip) => $this->withProDiscount($trip));

        return $trips;
    }

    public function findReorderSource(mixed $tripId, array $context): ?Trips
    {
        return app(TripsService::class)->query()->where('id', $tripId)
            ->where('user_id', $context['user_id'])
            ->where('is_guest', $context['is_guest'])
            ->with(['trip_details', 'provider'])
            ->first();
    }

    public function cancel(Trips $trip, ?string $reason, ?string $note = null): void
    {
        $trip->trip_status = 'canceled';
        $trip->canceled_by = 'user'; // the column's enum: admin | vendor | user | none
        $trip->cancellation_reason = $reason;
        $trip->cancellation_note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 1000) : null;
        $trip->canceled = now();
        $trip->save();

        foreach ($trip->trip_details as $detail) {
            if ($detail?->vehicle?->total_trip > 0) {
                $detail->vehicle->decrement('total_trip', $detail->quantity);
            }
        }
        $this->releaseUnits($trip);

        TripStatusChanged::dispatch($trip, TripStatusChanged::BY_CUSTOMER);
    }

    public function hideForCustomer(array $tripIds, array $context): int
    {
        return app(TripsService::class)->query()->whereIn('id', $tripIds)
            ->where(['user_id' => $context['user_id'], 'is_guest' => $context['is_guest']])
            ->whereIn('trip_status', ['completed', 'canceled'])
            ->update(['is_hidden' => 1]);
    }

    public function isPaid(Trips $trip): bool
    {
        return $trip->payment_status === 'paid';
    }

    public function findUnpaid(array $filters = []): ?Trips
    {
        $tripId = $filters['trip_id'] ?? null;

        $owner = ['user_id' => $filters['user_id'] ?? null, 'is_guest' => ($filters['is_guest'] ?? 0) === 0 ? 0 : 1];

        $trip = $tripId
            ? app(TripsService::class)->query()->where($owner + ['id' => $tripId])->first()
            : $this->findLatestUnpaid($owner);

        return $trip ? $this->loadUnpaidPaymentContext($trip) : null;
    }

    public function paymentMethodEnabled(Trips $trip, string $method): bool
    {
        $zone = $trip->relationLoaded('zone') ? $trip->zone : $trip->zone()->first();

        return match ($method) {
            'cash_payment' => (bool) data_get(Helpers::get_business_settings('cash_on_delivery'), 'status')
                && (bool) $zone?->cash_on_delivery,
            'digital_payment' => (bool) data_get(Helpers::get_business_settings('digital_payment'), 'status')
                && (bool) $zone?->digital_payment,
            'wallet' => (int) Helpers::get_business_settings('wallet_status') === 1,
            default => false,
        };
    }

    /**
     * A paid fare is what unlocks the deposit claim, so on a trip holding a deposit the customer's
     * own "I paid cash" can't mark the fare paid: the provider confirms the cash instead.
     */
    public function cashNeedsProviderConfirmation(Trips $trip): bool
    {
        return app(TripDepositService::class)->of($trip) !== null;
    }

    /** Records the customer's choice to pay cash, leaving the fare unpaid for the provider to confirm. */
    public function chooseCash(Trips $trip): bool
    {
        return $trip->update(['payment_method' => 'cash_payment']);
    }

    public function payWithCash(Trips $trip): bool
    {
        return $this->settleUnpaid($trip, fn (Trips $locked) => $locked->update([
            'payment_status' => 'paid',
            'payment_method' => 'cash_payment',
        ]));
    }

    public function payWithWallet(Trips $trip): bool
    {
        return $this->settleUnpaid($trip, function (Trips $locked) {
            $balance = (float) User::query()->whereKey($locked->user_id)->lockForUpdate()->value('wallet_balance');

            if ($balance < (float) $locked->trip_amount
                || ! $this->recordWalletTransaction($locked->user_id, $locked->trip_amount, 'trip_booking', $locked->id)) {
                return false;
            }

            return $locked->update(['payment_status' => 'paid', 'payment_method' => 'wallet']);
        });
    }

    public function payPartially(Trips $trip, mixed $walletBalance, string $gateway): bool
    {
        return $this->settleUnpaid($trip, function (Trips $locked) use ($walletBalance, $gateway) {
            if ($locked->partialPayment()->exists()) {
                return true;
            }

            $paid = min($walletBalance, $locked->trip_amount);

            $locked->update(['partially_paid_amount' => $paid, 'payment_method' => 'partial_payment']);
            $this->recordPartialPayment($locked->id, $paid, 'wallet');
            $this->recordPartialPayment($locked->id, $locked->trip_amount - $paid, $gateway);

            return true;
        });
    }

    public function paymentLink(Trips $trip, mixed $customer, array $payment): ?string
    {
        return $this->paymentRedirectLink($customer, [
            'success_hook' => 'trip_payment_success',
            'failure_hook' => 'trip_payment_fail',
            'payment_method' => $payment['gateway'],
            'payment_platform' => $payment['platform'],
            'payer_id' => $trip->user_id,
            'payer_name' => data_get($customer, 'f_name', ''),
            'payer_email' => (string) data_get($customer, 'email', ''),
            'payer_phone' => (string) data_get($customer, 'phone', ''),
            'receiver_id' => 1,
            'receiver_name' => 'Admin',
            'amount' => $trip->trip_amount - $trip->partially_paid_amount,
            'callback' => $payment['callback'],
            'attribute' => 'trip_booking',
            'attribute_id' => $trip->id,
        ]);
    }

    /** Gateway link for the self-driven security deposit; its hooks never touch the fare. */
    public function depositPaymentLink(Trips $trip, mixed $customer, array $payment): ?string
    {
        return $this->paymentRedirectLink($customer, [
            'success_hook' => 'trip_deposit_payment_success',
            'failure_hook' => 'trip_deposit_payment_fail',
            'payment_method' => $payment['gateway'],
            'payment_platform' => $payment['platform'],
            'payer_id' => $trip->user_id,
            'payer_name' => data_get($customer, 'f_name', ''),
            'payer_email' => (string) data_get($customer, 'email', ''),
            'payer_phone' => (string) data_get($customer, 'phone', ''),
            'receiver_id' => 1,
            'receiver_name' => 'Admin',
            'amount' => app(TripDepositService::class)->of($trip)?->amount ?? 0,
            'callback' => $payment['callback'],
            'attribute' => 'trip_deposit',
            'attribute_id' => $trip->id,
        ]);
    }

    public function guestContact(Trips $trip, mixed $userId): Collection
    {
        $info = $trip['user_info'];

        return collect([
            'id' => $userId,
            'f_name' => $info['contact_person_name'] ?? '',
            'l_name' => '',
            'phone' => $info['contact_person_number'] ?? '',
            'email' => $info['contact_person_email'] ?? '',
        ]);
    }

    public function ensureTransaction(Trips $trip): bool
    {
        if ($trip->trip_status !== 'completed' || $trip->payment_status !== 'paid' || $trip->trip_transaction) {
            return true;
        }

        return self::create_transaction($trip, 'vendor') !== false;
    }

    public function taxReport(array $filters = [], array $paginate = []): array
    {
        $orders = $this->taxOrderQuery($filters);
        $summary = $this->taxTotals($filters);

        return [
            'orders' => $orders->clone()->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)),
            'taxSummary' => $this->taxBreakdown($filters, $orders),
            'totalOrders' => (int) $summary->total_orders,
            'totalOrderAmount' => (float) $summary->total_order_amount,
            'totalTax' => (float) $summary->total_tax,
        ];
    }

    private function validateBooking(array $input, $schedule_at, $user_data)
    {

        $longitude =  $user_data->pickup_location['lng'] ?? 0;
        $latitude = $user_data->pickup_location['lat'] ?? 0;

        $store = app(StoreService::class)->findWithOpenStateAt($input['provider_id'], $schedule_at);

        $zone_id = isset($store) ? [$store->zone_id] : $input['zone_ids'];

        $pickup_zone = app(ZoneService::class)->findContaining($zone_id, $latitude, $longitude);


        $response = match (true) {
            !$store => [
                'code' => 'provider',
                'message' =>  'provider_not_found',
                'status' => 403
            ],
            // Temporarily closed (VP-015): its vehicles drop out of the lookup below, which would
            // otherwise answer "Vehicle not found".
            !$store->active => [
                'code' => 'provider_temporarily_closed',
                'message' =>  'messages.This provider is temporarily closed',
                'status' => 403
            ],
            !$pickup_zone  => [
                'code' => 'Zone',
                'message' =>  'out_of_zone',
                'status' => 403
            ],
            in_array($store->store_business_model, ['unsubscribed', 'none']) || (in_array($store->store_business_model, ['subscription']) && $store?->store_sub == null) || (in_array($store->store_business_model, ['subscription']) && $store?->store_sub?->max_order != "unlimited" && $store?->store_sub?->max_order <= 0) => [
                'code' => 'provider',
                'message' =>  'Sorry_the_provider_is_unable_to_take_any_trip',
                'status' => 403
            ],
            // Raw column, not the Store::schedule_order accessor -- Rental's scheduled-trip
            // toggle is per-provider only and must not be gated by the platform-wide
            // "Schedule order" business setting (that setting governs Food/Parcel).
            ($input['scheduled'] ?? 0) == 1  && !$store->getRawOriginal('schedule_order') => [
                'code' => 'schedule_at',
                'message' => 'schedule_trip_not_available',
                'status' => 403
            ],
            $store->open == false => [
                'code' => 'schedule_at',
                'message' => 'This provider isn\'t available at the selected time',
                'status' => 403
            ],
            ($input['scheduled'] ?? 0) == 1  && $schedule_at < now() => [
                'code' => 'trip_time',
                'message' =>  'you_can_not_schedule_a_trip_in_past',
                'status' => 403
            ],
            default => null
        };

        if ($response) {
            return ['code' => $response['code'], 'message' => translate($response['message']), 'status_code' => $response['status']];
        }

        return ['store' => $store, 'pickup_zone' => $pickup_zone];
    }

    private function buildTripDetails(array $input, $user_data, $carts, $schedule_at, $estimated_trip_end_time, $provider, $increment = true, $lock = false)
    {
        $price = 0;
        $discount_on_trip = 0;
        $quantity = 0;
        $details_data = [];
        $discount_on_trip_by = 'vendor';
        foreach ($carts as $cart) {

            $start = Carbon::parse($schedule_at);
            $end = $estimated_trip_end_time ? Carbon::parse($estimated_trip_end_time) : $start->copy();
            $end = $end->gt($start) ? $end : $start->copy()->addMinute();

            // Locked only when actually placing a trip (not on a read-only price estimate): two
            // concurrent bookings for the same vehicle must serialize here, or both can read the
            // same "1 left" before either commits and both insert a trip against it (C-RACE1).
            $vehicle = app(VehicleService::class)->query()->where('id', $cart->vehicle_id)->active()
                ->withAvailableCount($start, $end)->when($lock, fn ($q) => $q->lockForUpdate())->first();

            if ($lock && $vehicle) {
                // withAvailableCount()'s held-count is a correlated subquery -- FOR UPDATE above
                // keeps this vehicle row current but not that subquery's own tables (Vehicle::
                // lockedAvailableCount()'s doc comment has the proof). Overwrite it with the figure
                // that is actually guaranteed to see a trip another connection just committed.
                $vehicle->total_vehicle_count = Vehicle::lockedAvailableCount($vehicle->id, $start, $end);
            }


            $response = match (true) {
                !$vehicle => [
                    'code' => 'details_data',
                    'message' =>  'Vehicle_not_found',
                    'status' => 404
                ],
                !$cart->vehicle => [
                    'code' => 'details_data',
                    'message' =>  'Vehicle_not_found',
                    'status' => 404
                ],
                $cart->vehicle->status != 1 => [
                    'code' => 'details_data',
                    'message' =>  'Vehicle_is_unavailable',
                    'status' => 403
                ],
                $vehicle->total_vehicle_count <= 0 => [
                    'code' => 'details_data',
                    'message' =>  'This_Vehicle_is_not_available_on_this_pickup_time',
                    'status' => 403
                ],
                $vehicle->total_vehicle_count < $cart->quantity => [
                    'code' => 'details_data',
                    'message' =>  'Quantity_not_available',
                    'status' => 403
                ],

                default => null
            };

            if ($response) {
                return ['code' => $response['code'], 'message' => translate($response['message']), 'status_code' => $response['status']];
            }


            [$drivenBy, $measure] = $this->tripMeasure($user_data, $schedule_at);

            if (! RentalTripTypes::bookable($cart->vehicle, $drivenBy, $measure->type)) {
                return ['code' => 'details_data', 'message' => $cart->vehicle->name.': '.translate('messages.This vehicle does not offer this trip type'), 'status_code' => 403];
            }

            $priced = RentalPriceCalculator::base($cart->vehicle, $drivenBy, $measure);
            $getPrice = $priced['base'];
            [$flowDiscountType, $flowDiscount] = RentalPriceCalculator::discount($cart->vehicle, $drivenBy);

            $discount_data = self::getDiscount(price: $getPrice, discount_type: $flowDiscountType, discount: $flowDiscount);

            $trip_details_data = [
                'vehicle_id' => $cart->vehicle_id,
                'quantity' => $cart->quantity,
                'discount_on_trip_by' => 'vendor',
                'discount_percentage' => $flowDiscountType == 'amount' ? 0 : $flowDiscount,

                'category_id' => $cart->vehicle->category_id,
                'price' => round($discount_data['price'], config('round_up_to_digit')) *  $cart->quantity,
                'original_price' => round($discount_data['price'], config('round_up_to_digit')),
                'calculated_price' => round($discount_data['price'], config('round_up_to_digit')) *  $cart->quantity,

                'discount_on_trip' => round($discount_data['discount'], config('round_up_to_digit')),
                'discount_type' => $flowDiscountType,

                'tax_percentage' => 0,
                'tax_amount' => 0,
                'tax_status' => 'excluded',

                // The snapshot keeps the vehicle's rates (`prices`) so a later edit prices from what
                // was booked; the provider loaded for the type gate stays out of it.
                'vehicle_details' => json_encode((clone $cart->vehicle)->unsetRelation('provider')),
                'rental_type' => $measure->type,
                'driven_by' => $drivenBy,
                'duration' => $measure->duration(),
                'return_at' => $measure->returnAt,
                'stay_days' => $priced['stay_days'],
                'stay_charge' => round($priced['stay_charge'], config('round_up_to_digit')) * $cart->quantity,
                'estimated_hours' => $user_data->estimated_hours,
                'distance' => $user_data->distance,
                'scheduled' => $input['scheduled'] ?? 0,
                'schedule_at' => $schedule_at,
                'estimated_trip_end_time' => $estimated_trip_end_time,

            ];
            if ($increment == true) {
                $cart->vehicle->increment('total_trip', $cart->quantity);
            }
            $details_data[] = $trip_details_data;

            $price += $trip_details_data['price'];
            $discount_on_trip += $trip_details_data['discount_on_trip'] * $cart->quantity;
            $quantity += $cart->quantity;
        }

        $discount = $discount_on_trip;
        $admin_discount = 0;
        $provider_discount = Helpers::get_store_discount($provider);
        if (isset($provider_discount)) {
            $admin_discount = self::checkAdminDiscount(price: $price, discount: $provider_discount['discount'], max_discount: $provider_discount['max_discount'], min_purchase: $provider_discount['min_purchase']);

            $discount = max($discount_on_trip, $admin_discount);

            if ($admin_discount > 0 &&  $discount == $admin_discount) {
                $discount_on_trip_by = 'admin';
                foreach ($details_data as $key => $trip_data) {
                    $details_data[$key]['discount_on_trip_by'] = $discount_on_trip_by;
                    $details_data[$key]['discount_type'] = 'precentage';
                    $details_data[$key]['discount_percentage'] = $provider_discount['discount'];
                    $details_data[$key]['discount_on_trip'] =  self::checkAdminDiscount(price: $price, discount: $provider_discount['discount'], max_discount: $provider_discount['max_discount'], min_purchase: $provider_discount['min_purchase'], vehicle_wise_price: $trip_data['price']);
                }
            }
        }

        if (count($details_data) > 0) {
            return ['details_data' => $details_data, 'price' => $price,  'discount' => $discount, 'quantity' => $quantity, 'discount_on_trip_by' => $discount_on_trip_by,
                'vehicle_discount' => $discount_on_trip, 'provider_discount' => $admin_discount];
        }
        return ['code' => 'details_data', 'message' => translate('messages.Details data not found'), 'status_code' => 404];
    }

    /** An instant trip (`scheduled` 0) starts now, whatever time the client sent (decision 10). */
    private function bookingStart(array $input): Carbon
    {
        return (int) ($input['scheduled'] ?? 0) === 1 && ! empty($input['schedule_at'])
            ? Carbon::parse($input['schedule_at'])
            : now();
    }

    /** Hours (time trips) and kilometres (distance trips) must be above 0 (decision 11). */
    private function lengthRefusal(\Modules\Rental\Support\TripMeasure $measure): ?array
    {
        if (in_array($measure->type, RentalTripTypes::TIME_TYPES, true)) {
            return $measure->hours > 0 ? null
                : ['code' => 'estimated_hours', 'message' => translate('messages.Trip duration must be greater than 0'), 'status_code' => 422];
        }

        return $measure->km > 0 ? null
            : ['code' => 'distance', 'message' => translate('messages.Distance must be greater than 0'), 'status_code' => 422];
    }

    private function couponMinPurchaseRefusal(mixed $coupon, array $details): ?array
    {
        $minimum = (float) ($coupon?->min_purchase ?? 0);

        if ($minimum <= 0) {
            return null;
        }

        $price = (float) data_get($details, 'price');
        $payable = $price - Helpers::minDiscountCheck(productPrice: $price, discount: data_get($details, 'discount'))['discount_applied'];

        return $payable < $minimum
            ? ['code' => 'coupon', 'message' => translate('messages.Minimum purchase amount to use this coupon is').' '.Helpers::format_currency($minimum), 'status_code' => 403]
            : null;
    }

    /**
     * The money side of a booking from its priced lines, in the order booking applies it: trip
     * discount (vehicle or provider, the larger), coupon, referral bonus, Pro discount, then the
     * additional charge and tax. book() stores this and get-tax shows it, so the two can't drift.
     * `pro_apply` in the context is the Pro calculation (no side effects); without it no Pro discount.
     */
    private function priceDraft(array $details, mixed $coupon, array $context, mixed $provider, bool $storeData = true): array
    {
        $price = (float) data_get($details, 'price');
        $subtotal = $price;

        $discountOnTrip = Helpers::minDiscountCheck(productPrice: $price, discount: data_get($details, 'discount'))['discount_applied'];
        $totalDiscount = $discountOnTrip;
        $price -= $discountOnTrip;

        $couponDiscount = $coupon ? $this->calculateDiscount($coupon, $price) : 0;
        $couponDiscount = Helpers::minDiscountCheck(productPrice: $price, discount: $couponDiscount)['discount_applied'];
        $totalDiscount += $couponDiscount;
        $price -= $couponDiscount;

        $refBonus = 0;
        $proOffer = ['status' => false, 'benefit' => null];
        $proDiscount = 0.0;

        if ($context['is_guest'] == 0 && $context['user_id']) {
            $user = app(UserService::class)->findWithTripCount($context['user_id']);
            $firstOrder = Helpers::getCusromerFirstOrderDiscount(
                order_count: $user->trips_count,
                user_creation_date: $user->created_at,
                refby: $user->ref_by,
                price: $price
            );

            if (data_get($firstOrder, 'is_valid') == true && data_get($firstOrder, 'calculated_amount') > 0) {
                $refBonus = Helpers::minDiscountCheck(productPrice: $price, discount: data_get($firstOrder, 'calculated_amount'))['discount_applied'];
                $totalDiscount += $refBonus;
                $price -= $refBonus;
            }

            if (isset($context['pro_apply'])) {
                $proApply = $context['pro_apply']($subtotal, $price);
                $proOffer = $proApply['offer'];
                $proDiscount = (float) $proApply['discount'];
                $price = $proApply['total_price'];
                $totalDiscount += $proDiscount;
            }
        }

        $additionalCharge = (float) self::getAdditionalCharge();
        $tax = $this->calculateBookingTax(data_get($details, 'details_data'), [], $totalDiscount, $price, $provider->id, $storeData);

        return [
            'subtotal' => $subtotal,
            'vehicle_discount' => (float) data_get($details, 'vehicle_discount', 0),
            'provider_discount' => (float) data_get($details, 'provider_discount', 0),
            'discount_on_trip' => $discountOnTrip,
            'coupon_discount' => $couponDiscount,
            'referral_discount' => $refBonus,
            'pro_offer' => $proOffer,
            'pro_discount' => $proDiscount,
            'additional_charge' => $additionalCharge,
            'tax' => $tax,
            'total' => max(0, $price) + $tax['tax_amount'] + $additionalCharge,
        ];
    }

    /**
     * The flow and measure of the draft being booked, starting at the booking's start time.
     * A draft saved before the flow split is driver-driven and its distance_wise books as one-way.
     */
    private function tripMeasure($userData, Carbon $start): array
    {
        return app(RentalCartService::class)->measure(['pickup_time' => $start->toDateTimeString()], $userData);
    }

    private function persistTrip(array $input, $make_trip_data)
    {
        $trip = new Trips();
        $trip->user_id = $make_trip_data['user_id'];
        $trip->provider_id = $make_trip_data['provider']['id'];
        $trip->zone_id = $make_trip_data['provider']['zone_id'];
        $trip->pickup_zone_id = $make_trip_data['pickup_zone_id'];
        $trip->module_id =  $make_trip_data['provider']['module_id'];
        $trip->cash_back_id = $make_trip_data['cash_back_id'];
        $trip->trip_amount = $make_trip_data['trip_amount'];
        $trip->discount_on_trip = $make_trip_data['discount_on_trip'];
        $trip->discount_on_trip_by = $make_trip_data['discount_on_trip_by'];
        $trip->coupon_discount_amount = $make_trip_data['coupon_discount_amount'];
        $trip->coupon_discount_by = $make_trip_data['coupon_discount_by'];
        $trip->coupon_code = $make_trip_data['coupon_code'];
        $trip->trip_status = 'pending';
        $trip->payment_status = 'unpaid';
        $trip->tax_amount = $make_trip_data['tax_amount'];
        $trip->tax_status = $make_trip_data['tax_status'];
        $trip->tax_percentage = $make_trip_data['tax_percentage'] ?? 0;
        $trip->trip_type = $make_trip_data['trip_type'];
        $trip->driven_by = $make_trip_data['driven_by'];
        $trip->duration = $make_trip_data['duration'];
        $trip->return_at = $make_trip_data['return_at'];
        $trip->stay_days = $make_trip_data['stay_days'];
        $trip->charges_snapshot = $make_trip_data['charges_snapshot'] ?? null;
        $trip->awaiting_deposit = (int) ($make_trip_data['awaiting_deposit'] ?? 0);
        $trip->hold = $make_trip_data['hold'] ?? null;
        $trip->customer_document_ids = $make_trip_data['customer_document_ids'] ?? null;
        $trip->additional_charge = $make_trip_data['additional_charge'];
        $trip->distance = $make_trip_data['distance'];
        $trip->estimated_hours = $make_trip_data['estimated_hours'];
        $trip->ref_bonus_amount = $make_trip_data['ref_bonus_amount'];
        $trip->trip_note = $input['additional_note'] ?? null;
        $trip->otp = rand(1000, 9999);
        $trip->is_guest = $make_trip_data['is_guest'];
        $trip->scheduled = $input['scheduled'] ?? 0;
        $trip->schedule_at = $make_trip_data['schedule_at'];
        $trip->quantity = $make_trip_data['quantity'];
        $trip->estimated_trip_end_time = $make_trip_data['estimated_trip_end_time'];
        $trip->destination_location = $make_trip_data['destination_location'];
        $trip->pickup_location = $make_trip_data['pickup_location'];
        $trip->pending = now();
        $trip->user_info = $make_trip_data['user_info'];
        $trip->receiver_info = $make_trip_data['receiver_info'] ?? null;
        $trip->save();
        // Self-driven deposit, per vehicle × quantity, in its own row; paid before the trip can be confirmed.
        app(TripDepositService::class)->createFor($trip, app(TripDepositService::class)->amountFor((array) ($make_trip_data['charges_snapshot'] ?? [])));
        return $trip;
    }

    private function recordReelSales($carts, $trip): void
    {
        try {
            $reelService = $this->reelEngagementService();

            if (!$reelService) {
                return;
            }

            foreach ($carts ?? [] as $cart) {
                $reelId = (int) ($cart->reel_id ?? 0);

                if ($reelId <= 0) {
                    continue;
                }

                $reelService->recordOrderSale(
                    reelId: $reelId,
                    amount: (float) ($cart->price ?? 0),
                    userId: $trip->is_guest ? null : (int) $trip->user_id,
                    guestId: $trip->is_guest ? (string) $trip->user_id : null,
                );
            }
        } catch (\Throwable $exception) {
            Log::error('Reel rental sale tracking failed', [
                'trip_id' => $trip->id ?? null,
                'error' => $exception->getMessage(),
            ]);
        }
    }


    /**
     * Booking's deferred side effects for a held trip, run when its deposit is paid
     * (TripHoldService::place) — outside any controller, so the cash-back resolver falls back to
     * the service.
     *
     * @param iterable<object{reel_id: mixed, price: mixed}> $reelLines
     */
    public function recordPlacementSales(Trips $trip, iterable $reelLines): void
    {
        $this->recordReelSales($reelLines, $trip);

        if ($trip->is_guest == 0 && $trip->user_id) {
            $this->recordCashBack($trip->trip_amount, $trip->user_id, $trip->id);
        }
    }

    private function recordCashBack($trip_amount, $user_id, $trip_id)
    {
        $resolver = $this->cashBackResolver
            ?? fn (mixed $amount, mixed $customerId, mixed $type) => app(\App\Services\Marketing\CashBackService::class)
                ->calculateForCustomer(amount: $amount, customerId: $customerId, type: $type);
        $cashBack = $resolver(amount: $trip_amount, customerId: $user_id, type: 1);
        if (data_get($cashBack, 'calculated_amount') > 0) {
            $CashBackHistory = new CashBackHistory();
            $CashBackHistory->user_id = $user_id;
            $CashBackHistory->trip_id = $trip_id;
            $CashBackHistory->calculated_amount = data_get($cashBack, 'calculated_amount');
            $CashBackHistory->cashback_amount = data_get($cashBack, 'cashback_amount');
            $CashBackHistory->cash_back_id = data_get($cashBack, 'id');
            $CashBackHistory->cashback_type = data_get($cashBack, 'cashback_type');
            $CashBackHistory->min_purchase = data_get($cashBack, 'min_purchase');
            $CashBackHistory->max_discount = data_get($cashBack, 'max_discount');
            $CashBackHistory->save();

            $CashBackHistory?->trip()->update([
                'cash_back_id' => $CashBackHistory->id
            ]);
        }
        return true;
    }

    private function calculateBookingTax($details_data, $additionalCharges, $totalDiscount, $price, $provider_id, $storeData = true)
    {

        $products = [];
        $tempList = [];
        $productDiscountTotal = 0;
        $totalAfterOwnDiscounts = 0;
        if (addon_published_status('TaxModule')) {

          foreach ($details_data as $item) {
                $item_id = $item['vehicle_id'] ;
                $itemWiseDiscount = $item['discount_on_trip_by'] === 'admin'  ? $item['discount_on_trip'] : $item['discount_on_trip']  * $item['quantity'];
                $productDiscountTotal += $itemWiseDiscount;
                $itemFinal = $item['price']  - $itemWiseDiscount;
                $tempList[] = [
                    'id' => $item_id,
                    'original_price' => $item['price'],
                    'quantity' => $item['quantity'],
                    'category_id' => $item['category_id'],
                    'discount' => $item['discount_on_trip'],
                    'discount_on_trip_by' => $item['discount_on_trip_by'],
                    'base_final' => $itemFinal,
                ];

                $totalAfterOwnDiscounts += $itemFinal;

            }

            $otherDiscounts = $totalDiscount - $productDiscountTotal ;

            foreach ($tempList as $entry) {
                // Nothing left to allocate a further discount against once every line's own
                // discount already brought it to 0 -- its share of anything else is 0, not a
                // division by the same zero.
                $share = $totalAfterOwnDiscounts > 0 ? ($entry['base_final'] / $totalAfterOwnDiscounts) * $otherDiscounts : 0;
                $finalPrice = $entry['base_final'] - $share;
                    $products[] = [
                        'id' => $entry['id'],
                        'original_price' => $entry['original_price'],
                        'quantity' => $entry['quantity'],
                        'category_id' => $entry['category_id'],
                        'discount' => $entry['discount'],
                        'discount_on_trip_by' => $entry['discount_on_trip_by'],
                        'after_discount_final_price' => $finalPrice,
                    ];
            }

            $taxData =  CalculateTaxService::getCalculatedTax(
                amount: $price,
                productIds: $products,
                storeData: $storeData,
                additionalCharges: $additionalCharges,
                taxPayer: 'rental_provider',
                orderId: null,
                storeId: $provider_id
            );
            $tax_amount = $taxData['totalTaxamount'];
            $tax_included = $taxData['include'];
            $tax_status = $tax_included ?  'included' : 'excluded';


            foreach ($taxData['productWiseData'] ?? [] as $item) {
                $taxMap[$item['product_id']] = $item;
            }
        }

        return [
            'tax_amount' => $tax_amount ?? 0,
            'tax_included' => $tax_included ?? 0,
            'tax_status' => $tax_status ?? 'excluded',
            'taxMap' => $taxMap ?? [],
            'taxData' => $taxData ?? [],
        ];
    }


    private function couponContext(array $input, array $context): CouponContext
    {
        return new CouponContext(
            couponCode: $input['coupon_code'] ?? null,
            providerId: $input['provider_id'] ?? null,
            isGuest: $context['is_guest'],
            userId: $context['user_id'],
        );
    }

    private function attachLicencePlates(Trips $trip): void
    {
        $trip->trip_details->each(function ($detail) {
            $detail->license_plate_number = $detail->tripVehicleDetails
                ->pluck('vehicle_identity_data.license_plate_number')
                ->filter()
                ->values()
                ->toArray();
            unset($detail->tripVehicleDetails);
        });
    }

    private function attachIdentityReviews(Trips $trip): void
    {
        $trip->vehicle_identity->each(function ($identity) {
            $identity->license_plate_number = $identity?->vehicle_identity_data?->license_plate_number;
            $identity->vehicle_name = $identity?->vehicles?->name;
            $identity->vehicle_thumbnail = $identity?->vehicles?->thumbnail_full_url;

            $review = app(VehicleReviewService::class)->findForIdentityAndTrip($identity->vehicle_identity_data?->id, $identity->trip_id);

            $identity->rating = $review?->rating;
            $identity->comment = $review?->comment;
            $identity->reply = $review?->reply;
            $identity->replied_at = $review?->replied_at;
        });
    }

    private function attachProviderSummary(Trips $trip): void
    {
        if (! isset($trip['provider'])) {
            return;
        }

        $ratings = $this->calculateRating($trip['provider']['rating']);
        $trip['provider']['avg_rating'] = $ratings['rating'];
        $trip['provider']['rating_count'] = $ratings['total'];
        $trip['provider']['verified_seller'] = Helpers::get_verified_seller_status($trip['provider'], $trip['provider']?->storeConfig);

        if (isset($trip['provider']->store_sub)) {
            $trip['provider']['chat'] = $trip?->provider?->store_sub?->chat ?? 0;
            $trip['provider']['reviews_section'] = $trip?->provider?->store_sub?->review ?? $trip['provider']['reviews_section'] ?? 0;
            unset($trip['provider']->store_sub);

            return;
        }

        $trip['provider']['chat'] = 1;
        $trip['provider']['reviews_section'] = $trip['provider']['reviews_section'] ?? 0;
    }

    private function matchTripId(mixed $group, string $search): void
    {
        foreach (array_filter(explode(' ', $search), fn ($token) => $token !== '') as $token) {
            $group->orWhere('id', 'LIKE', '%' . $token . '%');
        }
    }

    private function settleUnpaid(Trips $trip, callable $settle): bool
    {
        return (bool) DB::transaction(function () use ($trip, $settle) {
            $locked = app(TripsService::class)->query()->whereKey($trip->getKey())->lockForUpdate()->first();

            if (! $locked || $locked->payment_status === 'paid') {
                return false;
            }

            $settled = $settle($locked);

            if ($settled !== false) {
                $this->restoreStatusAfterPaymentFailure($locked);
                $trip->setRawAttributes($locked->getAttributes(), true);
            }

            return $settled !== false;
        });
    }

    private function restoreStatusAfterPaymentFailure(Trips $trip): void
    {
        if ($trip->trip_status !== 'payment_failed') {
            return;
        }

        $trip->update(['trip_status' => $trip->statusBeforePaymentFailure()]);
    }

    private function findLatestUnpaid(array $owner): ?Trips
    {
        return app(TripsService::class)->query()
            ->where($owner)
            ->where('created_at', '>=', now()->subMonths(self::UNPAID_WINDOW_MONTHS))
            ->whereIn('trip_status', self::UNPAID_STATUSES)
            ->where('payment_status', '!=', 'paid')
            ->where(fn ($query) => $this->whereMethodNotSettled($query, self::SETTLED_METHODS))
            ->where(function ($query) {
                $query->where(function ($partial) {
                    $partial->where('payment_method', 'partial_payment')
                        ->whereHas('partialPayment', fn ($payment) => $payment->where('payment_status', 'unpaid')
                            ->whereNotIn('payment_method', self::SETTLED_METHODS));
                })
                    ->orWhere(fn ($digital) => $this->whereMethodNotSettled($digital, [...self::SETTLED_METHODS, 'partial_payment']));
            })
            ->latest()
            ->first();
    }

    private function whereMethodNotSettled(mixed $query, array $methods): mixed
    {
        return $query->where(fn ($method) => $method->whereNull('payment_method')
            ->orWhereNotIn('payment_method', $methods));
    }

    private function loadUnpaidPaymentContext(Trips $trip): Trips
    {
        $trip->load([
            'zone' => fn ($query) => $query->select('id', 'cash_on_delivery', 'digital_payment', 'offline_payment'),
            'module' => fn ($query) => $query->withoutGlobalScope('translate')->select('id', 'module_type')
                ->with(['zones' => fn ($zone) => $zone->select('zones.id')->where('zones.id', $trip->zone_id)]),
        ]);

        return $trip;
    }

    private function recordPartialPayment(mixed $tripId, mixed $amount, ?string $method): void
    {
        $payment = new PartialPayment();
        $payment->trip_id = $tripId;
        $payment->amount = $amount;
        $payment->payment_status = 'unpaid';
        $payment->payment_method = $method;
        $payment->save();
    }

    private function withProDiscount(Trips $trip): Trips
    {
        foreach (Helpers::pro_discount_data($trip) as $key => $value) {
            $trip->{$key} = $value;
        }
        $trip->unsetRelation('proDiscount');

        return $trip;
    }

    private function completeTrip(Trips $trip): void
    {
        app(TripVehicleDetailsService::class)->markCompletedForTrip($trip->id);

        if (! $trip->user_id) {
            return;
        }

        foreach ($trip->trip_details as $detail) {
            if ($detail->vehicle_id) {
                $this->recordVehicleAction(
                    (int) $trip->user_id,
                    (int) $detail->vehicle_id,
                    'order',
                    $trip->module_id ? (int) $trip->module_id : null
                );
            }
        }
    }


    private function taxOrderQuery(array $filters): Builder
    {
        return app(TripsService::class)->query()->when(addon_published_status('TaxModule'), fn ($query) => $query->with([
            'orderTaxes' => fn (MorphMany $relation) => $relation->where('order_type', Trips::class)
                ->select('id', 'order_id', 'tax_name', 'tax_amount', 'tax_type'),
        ]))
            ->whereIn('provider_id', (array) ($filters['provider_id'] ?? []))
            ->whereIn('trip_status', self::TAX_STATUSES)
            ->tap(fn ($query) => $this->applyTaxSearch($query, $filters, 'id'))
            ->tap(fn ($query) => $this->applyTaxPeriod($query, $filters))
            ->select(self::TAX_ORDER_COLUMNS)
            ->latest('created_at');
    }

    private function taxTotals(array $filters): object
    {
        return DB::table('trips')
            ->whereIn('provider_id', (array) ($filters['provider_id'] ?? []))
            ->whereIn('trip_status', self::TAX_STATUSES)
            ->tap(fn ($query) => $this->applyTaxPeriod($query, $filters))
            ->tap(fn ($query) => $this->applyTaxSearch($query, $filters, 'id'))
            ->selectRaw('COUNT(*) as total_orders, SUM(trip_amount) as total_order_amount, SUM(tax_amount) as total_tax')
            ->first();
    }

    private function taxBreakdown(array $filters, Builder $orders): Collection
    {
        return DB::table('order_taxes')
            ->select('tax_name', DB::raw('SUM(tax_amount) as total_tax'), DB::raw('CONCAT(tax_rate) as tax_label'))
            ->where('order_type', Trips::class)
            ->whereIn('store_id', (array) ($filters['provider_id'] ?? []))
            ->tap(fn ($query) => $this->applyTaxSearch($query, $filters, 'order_id'))
            // The trip ids already carry the period.
            ->whereIn('order_id', $orders->clone()->reorder()->select('trips.id'))
            ->groupBy('tax_name', 'tax_rate')
            ->get();
    }

    private function applyTaxSearch(mixed $query, array $filters, string $column): void
    {
        $tokens = array_filter(explode(' ', (string) ($filters['search'] ?? '')), fn ($token) => $token !== '');

        $query->when($tokens, fn ($builder) => $builder->where(function ($group) use ($tokens, $column) {
            foreach ($tokens as $token) {
                $group->orWhere($column, 'like', "%{$token}%");
            }
        }));
    }

    /** A trip is dated by its completion -- its transaction -- as the earning report does (QA vendor row 34). */
    private function applyTaxPeriod(mixed $query, array $filters): void
    {
        $query->when(
            ($filters['from'] ?? null) && ($filters['to'] ?? null),
            fn ($builder) => ProviderTaxReportService::completedBetween($builder, $filters['from'], $filters['to'])
        );
    }
}
