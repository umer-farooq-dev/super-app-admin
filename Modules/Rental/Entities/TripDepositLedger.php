<?php

namespace Modules\Rental\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One movement of a trip's security deposit. */
class TripDepositLedger extends Model
{
    public const PAID = 'paid';
    public const CLAIMED = 'claimed';
    public const REFUNDED = 'refunded';
    public const DEDUCTED = 'deducted';

    protected $table = 'trip_deposit_ledger';

    protected $guarded = ['id'];

    protected $casts = [
        'trip_id' => 'integer',
        'amount' => 'float',
        'created_by_id' => 'integer',
    ];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trips::class, 'trip_id');
    }
}
