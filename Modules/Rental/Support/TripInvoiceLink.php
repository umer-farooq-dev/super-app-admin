<?php

namespace Modules\Rental\Support;

use Illuminate\Support\Facades\URL;

/**
 * The public trip invoice PDF (`admin.trip_invoice`, ReportController::tripInvoice). The route
 * takes no login, so the link is signed and expires: a guessed or edited id answers 403
 * (decision 8, round 5). Every place that hands the link out builds it here.
 */
final class TripInvoiceLink
{
    /** Long enough for a booking mail read days later; the app gets a fresh link on every call. */
    public const VALID_DAYS = 7;

    public static function url(int|string $tripId): string
    {
        return URL::temporarySignedRoute(
            'admin.trip_invoice',
            now()->addDays(self::VALID_DAYS),
            ['id' => base64_encode((string) $tripId), 'type' => 'trip']
        );
    }
}
