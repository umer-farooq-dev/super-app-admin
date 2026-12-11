<?php

namespace Modules\Rental\Support;

class TripNotificationMessages
{
    public static function forTripPayment($trip, string $description): array
    {
        return [
            'title' => translate('Trip notification payment'),
            'description' => $description,
            'order_id' => $trip->id,
            'module_id' => $trip->module_id,
            'order_type' => 'trip',
            'image' => '',
            'type' => 'trip_status',
            'zone_id' => $trip->zone_id,
        ];
    }

    public static function forTrip($trip, string $title, string $description, string $type): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'order_id' => $trip->id,
            'module_id' => $trip->module_id,
            'order_type' => 'trip',
            'status' => $trip->trip_status,
            'image' => '',
            'type' => $type,
            'zone_id' => $trip->zone_id,
        ];
    }

    /** Units or drivers put on the trip, or swapped for others (customer). */
    public static function forAssignment($trip, string $what, bool $swapped): array
    {
        $description = match (true) {
            $what === 'driver' && $swapped => translate('messages.The driver of your trip #:id has been changed', ['id' => $trip->id]),
            $what === 'driver' => translate('messages.A driver has been assigned to your trip #:id', ['id' => $trip->id]),
            $swapped => translate('messages.The vehicle of your trip #:id has been changed', ['id' => $trip->id]),
            default => translate('messages.A vehicle has been assigned to your trip #:id', ['id' => $trip->id]),
        };

        return self::forTrip($trip, translate('Trip Notification'), $description, type: 'trip_status');
    }

    /** The admin or the provider saved changes to a pending trip (customer). */
    public static function forEdit($trip): array
    {
        return self::forTrip($trip, translate('Trip Notification'), translate('messages.Your trip #:id has been updated. Please check the new details.', ['id' => $trip->id]), type: 'trip_status');
    }

    /** A status change the provider didn't make itself: the customer canceled, or the admin changed it. */
    public static function forProviderStatus($trip, string $changedBy): array
    {
        $description = $trip->trip_status === 'canceled'
            ? ($changedBy === 'admin'
                ? translate('messages.Trip #:id has been canceled by the admin', ['id' => $trip->id])
                : translate('messages.Trip #:id has been canceled by the customer', ['id' => $trip->id]))
            : translate('messages.The admin changed trip #:id status to :status', ['id' => $trip->id, 'status' => translate('messages.'.$trip->trip_status)]);

        return self::forTrip($trip, translate('Trip Notification'), self::withReason($trip, $description), type: 'trip_status');
    }

    /** A cancel / deny message with the chosen reason appended, when there is one. */
    public static function withReason($trip, string $description): string
    {
        $reason = $trip->trip_status === 'canceled' ? trim((string) $trip->cancellation_reason) : '';

        return $reason === '' ? $description : rtrim($description, '. ').'. '.translate('messages.Reason: :reason', ['reason' => $reason]);
    }

    /** Security deposit notices; `trip_status` so the apps open the trip, where the deposit block is. */
    public static function forDeposit($trip, string $description, ?string $title = null): array
    {
        return self::forTrip($trip, $title ?? translate('messages.Security deposit'), $description, type: 'trip_status');
    }
}
