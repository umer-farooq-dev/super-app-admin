<?php

namespace App\Support\Location;

final class GpsPoints
{
    private const MAX_INPUT = 100;

    public const MAX_OUTPUT = 60;

    public static function parse(array $data, ?float $receivedAt = null): array
    {
        $arrivalMs = (int) round(($receivedAt ?? microtime(true)) * 1000);
        $raw = $data['points'] ?? null;
        $list = is_string($raw) ? json_decode($raw, true) : $raw;
        $rows = is_array($list) && $list !== [] ? array_slice(array_values($list), -self::MAX_INPUT) : [$data];

        $points = [];

        foreach ($rows as $row) {
            $point = is_array($row) ? self::point($row, $arrivalMs) : null;

            if ($point !== null) {
                $points[] = $point;
            }
        }

        usort($points, fn (array $a, array $b) => $a['device_time_ms'] <=> $b['device_time_ms']);

        return $points;
    }

    public static function newest(array $points): ?array
    {
        return $points === [] ? null : $points[array_key_last($points)];
    }

    public static function sample(array $point, array $data): array
    {
        return array_filter([
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'speed_mps' => $point['speed_mps'],
            'heading' => $point['heading'] ?? $data['heading'] ?? $data['driver_heading'] ?? null,
            'accuracy_m' => $point['accuracy_m'],
            'sequence' => $data['sequence'] ?? null,
            'recorded_at' => $data['recorded_at'] ?? null,
        ], fn ($value) => $value !== null);
    }

    public static function output(array $points): array
    {
        return array_map(fn (array $point) => [
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'accuracy_m' => $point['accuracy_m'],
            'device_time_ms' => $point['device_time_ms'],
        ], array_values(array_slice($points, -self::MAX_OUTPUT)));
    }

    private static function point(array $row, int $arrivalMs): ?array
    {
        $latitude = $row['latitude'] ?? null;
        $longitude = $row['longitude'] ?? null;

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }

        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        if (abs($latitude) > 90 || abs($longitude) > 180 || ($latitude === 0.0 && $longitude === 0.0)) {
            return null;
        }

        $deviceTime = $row['device_time_ms'] ?? null;

        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'speed_mps' => self::positive($row['speed_mps'] ?? $row['speed'] ?? null),
            'heading' => self::number($row['heading'] ?? $row['driver_heading'] ?? null),
            'accuracy_m' => self::positive($row['accuracy_m'] ?? $row['accuracy'] ?? null),
            'device_time_ms' => is_numeric($deviceTime) && $deviceTime > 0 ? (int) $deviceTime : $arrivalMs,
        ];
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private static function positive(mixed $value): ?float
    {
        $number = self::number($value);

        return $number !== null && $number >= 0.0 ? $number : null;
    }
}
