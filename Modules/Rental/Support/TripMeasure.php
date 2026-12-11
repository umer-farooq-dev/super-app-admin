<?php

namespace Modules\Rental\Support;

use Carbon\Carbon;
use Modules\Rental\Entities\Trips;

/**
 * How long or how far one trip is, normalised from whatever the client sent.
 *
 * New clients send `duration` in the type's own unit (hours, days, months) and `return_at` for
 * round-way. Builds released before the flow split send `estimated_hours` (in hours even for
 * day-wise) and, for distance trips, `destination_time` in hours. Both shapes land here, so the
 * calculator never has to know which client it is serving.
 */
final class TripMeasure
{
    public const HOURS_PER_DAY = 24;

    /** A month is 30 days for pricing, end time and availability (decided 13 Oct, A1). */
    public const DAYS_PER_MONTH = 30;

    private function __construct(
        public readonly string $type,
        public readonly float $units,
        public readonly float $hours,
        public readonly float $km,
        public readonly float $destinationHours,
        public readonly Carbon $start,
        public readonly ?Carbon $returnAt,
    ) {}

    public static function from(string $type, array $input, ?Carbon $start = null): self
    {
        $start = $start ? $start->copy() : now();
        $duration = self::number($input['duration'] ?? null);
        $estimatedHours = self::number($input['estimated_hours'] ?? null);
        $km = (float) (self::number($input['distance'] ?? null) ?? 0);
        $destinationHours = (float) (self::number($input['destination_time'] ?? null) ?? 0);
        $returnAt = ! empty($input['return_at']) ? Carbon::parse($input['return_at']) : null;

        [$units, $hours] = match ($type) {
            RentalTripTypes::HOURLY => self::span($duration ?? $estimatedHours, 1),
            // Whole days only, and at least one — the booking always charged a day minimum; the
            // cart now agrees with it (A4).
            RentalTripTypes::DAY_WISE => self::span(
                $duration ?? ($estimatedHours !== null ? round($estimatedHours / self::HOURS_PER_DAY) : null),
                self::HOURS_PER_DAY,
                true
            ),
            RentalTripTypes::MONTHLY => self::span(
                $duration ?? ($estimatedHours !== null ? round($estimatedHours / (self::HOURS_PER_DAY * self::DAYS_PER_MONTH)) : null),
                self::HOURS_PER_DAY * self::DAYS_PER_MONTH,
                true
            ),
            RentalTripTypes::ROUND_WAY => [0.0, $returnAt ? max(0.0, $start->diffInMinutes($returnAt, false) / 60) : 0.0],
            default => [0.0, $destinationHours],
        };

        return new self($type, $units, $hours, max(0.0, $km), max(0.0, $destinationHours), $start, $returnAt);
    }

    /**
     * Round-way stay: calendar days between the start date and the return date, so 3 Sep → 5 Sep
     * is two days and a same-day return pays none (A2).
     */
    public function stayDays(): int
    {
        if ($this->type !== RentalTripTypes::ROUND_WAY || ! $this->returnAt) {
            return 0;
        }

        return max(0, (int) $this->start->copy()->startOfDay()->diffInDays($this->returnAt->copy()->startOfDay(), false));
    }

    public function endTime(): Carbon
    {
        return match ($this->type) {
            RentalTripTypes::ROUND_WAY => $this->returnAt?->copy() ?? $this->start->copy(),
            RentalTripTypes::HOURLY, RentalTripTypes::DAY_WISE, RentalTripTypes::MONTHLY => $this->start->copy()->addMinutes((int) ceil($this->hours * 60)),
            // One-way and legacy distance trips end after the drive time the client estimated,
            // rounded up to the hour as before.
            default => $this->start->copy()->addHours((int) ceil($this->destinationHours)),
        };
    }

    /**
     * When an edited trip ends. Admin, vendor web and vendor app edits used to read
     * `$trip->rental_type` and `destination_time`, neither of which exists on a trip, so every edit
     * ended the trip at its start. Distance trips keep their original drive time unless a new one
     * is given; round-way keeps its return time.
     */
    public static function editedEndTime(Trips $trip, Carbon $scheduleAt, mixed $estimatedHours, mixed $destinationTime = null): Carbon
    {
        $originalDriveHours = $trip->schedule_at && $trip->estimated_trip_end_time
            ? max(0, Carbon::parse($trip->schedule_at)->diffInMinutes(Carbon::parse($trip->estimated_trip_end_time), false) / 60)
            : 0;

        return self::from($trip->trip_type ?? RentalTripTypes::HOURLY, [
            'estimated_hours' => $estimatedHours,
            'destination_time' => $destinationTime ?? $originalDriveHours,
            'return_at' => $trip->return_at,
        ], $scheduleAt)->endTime();
    }

    /** The value stored in `duration`: the count in the type's unit, null for distance types. */
    public function duration(): ?float
    {
        return in_array($this->type, RentalTripTypes::TIME_TYPES, true) ? $this->units : null;
    }

    private static function span(?float $units, int $hoursPerUnit, bool $whole = false): array
    {
        $units = max(0.0, (float) $units);
        if ($whole) {
            $units = max(1.0, round($units));
        }

        return [$units, $units * $hoursPerUnit];
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
