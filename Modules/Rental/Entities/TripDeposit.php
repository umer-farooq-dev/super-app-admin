<?php

namespace Modules\Rental\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A self-driven trip's security deposit: one row per trip that asks for one (TripDepositService).
 *
 * @property float $amount
 * @property string $status unpaid | paid | claimed | settled
 */
class TripDeposit extends Model
{
    public const UNPAID = 'unpaid';
    public const PAID = 'paid';
    public const CLAIMED = 'claimed';
    public const SETTLED = 'settled';

    protected $guarded = ['id'];

    protected $casts = [
        'trip_id' => 'integer',
        'user_id' => 'integer',
        'provider_id' => 'integer',
        'amount' => 'float',
        'refunded_amount' => 'float',
        'deduction_amount' => 'float',
        'approved_by_id' => 'integer',
        'claim_info' => 'array',
        'paid_at' => 'datetime',
        'claimed_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // The admin sidebar counts requests under review: refresh it when one starts or ends.
        static::saved(function (self $deposit) {
            if ($deposit->wasChanged('status') && in_array(self::CLAIMED, [$deposit->status, $deposit->getOriginal('status')], true)) {
                \App\Services\Admin\AdminSidebarCountService::flush();
            }
        });
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trips::class, 'trip_id');
    }

    public function ledger(): HasMany
    {
        return $this->hasMany(TripDepositLedger::class, 'trip_id', 'trip_id')->orderBy('id');
    }

    /** Paid, or further along (claimed, settled): the money was taken. */
    public function isPaid(): bool
    {
        return $this->status !== self::UNPAID;
    }
}
