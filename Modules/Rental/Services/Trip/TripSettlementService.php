<?php

namespace Modules\Rental\Services\Trip;

use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\Trips;
use Modules\TaxModule\Entities\OrderTax;

/**
 * What a trip owes beyond its fare when it completes (charges plan, step 2, D5–D7):
 *
 *  - extra time: from the scheduled end to the return, rounded UP to each vehicle's unit (minute
 *    or hour), no grace (D10), at the flow's rate snapshotted at booking, taxed at the line's rate;
 *  - fuel and toll: actual amounts the provider enters, only when the customer bears them; the
 *    provider's in full, outside commission and tax ("pass-through").
 *
 * The extras join `trip_amount` (extra-time tax also `tax_amount`). Rental fares are paid only
 * after the trip ends (TripService::fareIsPayable), so the amount the customer pays is the actual one.
 *
 * Trips booked before this change carry no snapshot and owe nothing extra.
 */
class TripSettlementService extends BaseService
{
    public const UNIT_HOUR = 'hour';

    /** Leeway for a device clock a little ahead of the server's. */
    private const RETURN_CLOCK_LEEWAY_MINUTES = 5;

    /**
     * Why the return time can't be settled, or null. It must be a real time between the trip's
     * start (when it went ongoing, else its schedule) and now: a future time would add unlimited
     * extra time, and settlement runs once, so it can't be corrected later. None sent means now.
     *
     * @return array{code: string, message: string}|null
     */
    public function returnTimeRefusal(Trips $trip, mixed $returnedAt): ?array
    {
        if (blank($returnedAt)) {
            return null;
        }

        try {
            $at = is_string($returnedAt) ? Carbon::parse($returnedAt) : null;
        } catch (\Throwable) {
            $at = null;
        }

        if (! $at) {
            return ['code' => 'returned_at', 'message' => translate('messages.Enter a valid return time')];
        }

        if ($at->gt(now()->addMinutes(self::RETURN_CLOCK_LEEWAY_MINUTES))) {
            return ['code' => 'returned_at', 'message' => translate('messages.The return time can not be in the future')];
        }

        // The panel input has minute precision, so compare from the start's minute.
        $start = $trip->ongoing ?: $trip->schedule_at;
        if ($start && $at->lt(Carbon::parse($start)->startOfMinute())) {
            return ['code' => 'returned_at', 'message' => translate('messages.The return time can not be before the trip started')];
        }

        return null;
    }

    /**
     * @param array{returned_at?: mixed, fuel_cost?: mixed, toll_cost?: mixed} $input
     * @return array{returned_at: string, late_minutes: int, extra_time_charge: float, extra_time_tax: float, fuel_cost: float, toll_cost: float, extras_total: float, customer_bears_fuel_cost: bool, customer_bears_toll_cost: bool, lines: list<array>}
     */
    public function preview(Trips $trip, array $input = []): array
    {
        $trip->loadMissing('trip_details:id,trip_id,vehicle_id,tax_percentage,tax_status');

        $returnedAt = ! empty($input['returned_at']) ? Carbon::parse($input['returned_at']) : now();
        $due = $trip->estimated_trip_end_time ? Carbon::parse($trip->estimated_trip_end_time) : null;
        $lateMinutes = $due && $returnedAt->gt($due) ? (int) ceil($due->diffInSeconds($returnedAt) / 60) : 0;

        $terms = (array) data_get($trip->charges_snapshot, 'lines', []);
        $lines = [];
        $charge = 0.0;
        $tax = 0.0;

        foreach ($terms as $term) {
            $rate = (float) ($term['extra_time_charge'] ?? 0);
            if ($rate <= 0 || $lateMinutes <= 0) {
                continue;
            }

            $units = ($term['extra_time_unit'] ?? 'minute') === self::UNIT_HOUR ? (int) ceil($lateMinutes / 60) : $lateMinutes;
            $amount = round($rate * $units * max(1, (int) ($term['quantity'] ?? 1)), 2);
            $detail = $trip->trip_details->firstWhere('vehicle_id', $term['vehicle_id'] ?? null);
            // An "included" rate already carries its tax; only an excluded one adds it on top.
            $lineTax = $detail && $detail->tax_status !== 'included'
                ? round($amount * (float) $detail->tax_percentage / 100, 2)
                : 0.0;

            $lines[] = ['vehicle_id' => $term['vehicle_id'] ?? null, 'units' => $units, 'unit' => $term['extra_time_unit'] ?? 'minute', 'rate' => $rate, 'amount' => $amount, 'tax' => $lineTax];
            $charge += $amount;
            $tax += $lineTax;
        }

        $bearsFuel = collect($terms)->contains(fn ($term) => ! empty($term['customer_bears_fuel_cost']));
        $bearsToll = collect($terms)->contains(fn ($term) => ! empty($term['customer_bears_toll_cost']));
        $fuel = $bearsFuel ? round(max(0.0, (float) ($input['fuel_cost'] ?? 0)), 2) : 0.0;
        $toll = $bearsToll ? round(max(0.0, (float) ($input['toll_cost'] ?? 0)), 2) : 0.0;
        $extras = round($charge + $tax + $fuel + $toll, 2);

        return [
            'returned_at' => $returnedAt->toDateTimeString(),
            'late_minutes' => $lateMinutes,
            'extra_time_charge' => round($charge, 2),
            'extra_time_tax' => round($tax, 2),
            'fuel_cost' => $fuel,
            'toll_cost' => $toll,
            'extras_total' => $extras,
            'customer_bears_fuel_cost' => $bearsFuel,
            'customer_bears_toll_cost' => $bearsToll,
            'lines' => $lines,
        ] + $this->depositPreview($trip);
    }

    /**
     * Tax reports read the per-tax breakdown (`order_taxes`: one row per tax on each vehicle), not
     * the trip's total, so each line's extra-time tax is added to that vehicle's rows, split by their
     * rates. The base and total grow by the extra-time amount on every row, as at booking.
     */
    private function addExtraTimeToTaxBreakdown(Trips $trip, array $lines): void
    {
        foreach ($lines as $line) {
            if ((float) $line['tax'] <= 0) {
                continue;
            }

            $rows = OrderTax::query()
                ->where(['order_id' => $trip->id, 'order_type' => Trips::class, 'taxable_id' => $line['vehicle_id'], 'tax_on' => 'basic'])
                ->get();
            $totalRate = (float) $rows->sum('tax_rate');
            if ($totalRate <= 0) {
                continue;
            }

            foreach ($rows as $row) {
                $share = round((float) $line['tax'] * (float) $row->tax_rate / $totalRate, 8);
                $row->tax_amount = (float) $row->tax_amount + $share;
                $row->before_tax_amount = (float) $row->before_tax_amount + (float) $line['amount'];
                $row->after_tax_amount = (float) $row->after_tax_amount + (float) $line['amount'] + $share;
                $row->save();
            }
        }
    }

    /** The deposit held, settled apart from the bill: the customer claims it after the trip (TripDepositService::claim). */
    private function depositPreview(Trips $trip): array
    {
        return ['security_deposit' => app(TripDepositService::class)->heldAmount($trip)];
    }

    /**
     * Writes the settlement onto the trip, once: a trip already settled is left as it is, so a
     * second press of Complete (or a retry) never charges twice. Call before the trip is marked
     * completed, so the commission transaction made on completion sees the extras.
     */
    public function settle(Trips $trip, array $input = []): Trips
    {
        return DB::transaction(function () use ($trip, $input) {
            $locked = Trips::query()->whereKey($trip->getKey())->lockForUpdate()->first();

            if (! $locked || $locked->settled_at) {
                return $trip->setRawAttributes($locked?->getAttributes() ?? $trip->getAttributes(), true);
            }

            $result = $this->preview($locked, $input);

            $locked->returned_at = $result['returned_at'];
            $locked->extra_time_minutes = $result['late_minutes'];
            $locked->extra_time_charge = $result['extra_time_charge'];
            $locked->extra_time_tax = $result['extra_time_tax'];
            $locked->fuel_cost = $result['fuel_cost'];
            $locked->toll_cost = $result['toll_cost'];
            $locked->pass_through_amount = $result['fuel_cost'] + $result['toll_cost'];
            $locked->settlement_note = $input['settlement_note'] ?? null;
            $locked->settled_at = now();

            // A fare paid before completion (only possible on trips from before this rule) is left as
            // it was: such trips carry no booking terms, so they owe no extras anyway.
            if ($result['extras_total'] > 0 && $locked->payment_status !== 'paid') {
                $locked->trip_amount = round((float) $locked->trip_amount + $result['extras_total'], 8);
                $locked->tax_amount = round((float) $locked->tax_amount + $result['extra_time_tax'], 8);
                $this->addExtraTimeToTaxBreakdown($locked, $result['lines']);
            }

            $locked->save();
            $trip->setRawAttributes($locked->getAttributes(), true);

            return $trip;
        });
    }
}
