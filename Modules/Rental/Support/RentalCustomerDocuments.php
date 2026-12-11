<?php

namespace Modules\Rental\Support;

use App\Services\System\BusinessSettingService;

/**
 * What a customer must show to book a self-driven trip: a driving licence, and which identity
 * documents are accepted. Set on the admin Rental Booking Setup tab beside the self-driven switch.
 *
 * Enforced by RentalCustomerDocumentService: a self-driven booking needs these on file and not
 * expired, and confirming the trip approves them.
 */
class RentalCustomerDocuments
{
    public const SETTING_KEY = 'rental_self_driven_documents';

    public const DRIVING_LICENSE = 'driving_license';

    public const NATIONAL_ID = 'national_id';

    public const PASSPORT = 'passport';

    public const IDENTITY_TYPES = [self::NATIONAL_ID, self::PASSPORT];

    /**
     * @return array{driving_license: int, identity: array{status: int, types: list<string>}}
     */
    public static function settings(): array
    {
        $value = app(BusinessSettingService::class)->value(self::SETTING_KEY);
        $value = is_array($value) ? $value : [];
        $identity = is_array($value['identity'] ?? null) ? $value['identity'] : [];

        return [
            'driving_license' => (int) ($value['driving_license'] ?? 1),
            'identity' => [
                'status' => (int) ($identity['status'] ?? 1),
                'types' => is_array($identity['types'] ?? null)
                    ? array_values(array_intersect(self::IDENTITY_TYPES, $identity['types']))
                    : self::IDENTITY_TYPES,
            ],
        ];
    }

    /** The one name for a document type, used on every screen ("National ID", "Passport", "Driving license"). */
    public static function label(string $type): string
    {
        return match ($type) {
            self::DRIVING_LICENSE => translate('messages.Driving license'),
            self::PASSPORT => translate('messages.Passport'),
            default => translate('messages.National ID'),
        };
    }

    /** The label for a document's number, named after its type. */
    public static function numberLabel(string $type): string
    {
        return match ($type) {
            self::DRIVING_LICENSE => translate('messages.License number'),
            self::PASSPORT => translate('messages.Passport number'),
            default => translate('messages.NID number'),
        };
    }
}
