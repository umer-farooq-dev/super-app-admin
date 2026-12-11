<?php

namespace Modules\Rental\Entities;

use App\Traits\Model\HasTranslationsTrait;
use Illuminate\Database\Eloquent\Model;

/**
 * A reason a trip may be cancelled with, offered to one user type. Mirrors OrderCancelReason.
 */
class TripCancelReason extends Model
{
    use HasTranslationsTrait;

    public const ADMIN = 'admin';

    public const PROVIDER = 'provider';

    public const CUSTOMER = 'customer';

    public const USER_TYPES = [self::ADMIN, self::PROVIDER, self::CUSTOMER];

    protected $guarded = ['id'];

    protected $casts = [
        'id' => 'integer',
        'status' => 'integer',
    ];

    public function getReasonAttribute($value)
    {
        return $this->translatedAttribute('reason', $value);
    }

    public static function userTypeLabel(?string $type): string
    {
        return match ($type) {
            self::ADMIN => translate('messages.admin'),
            self::PROVIDER => translate('messages.Provider'),
            default => translate('messages.Customer'),
        };
    }
}
