<?php

namespace Modules\Monetization\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoostOrder extends Model
{
    protected $fillable = [
        'user_id',
        'boost_package_id',
        'target_type',
        'target_id',
        'amount_paid_xof',
        'starts_at',
        'expires_at',
        'status',
    ];

    protected $casts = [
        'amount_paid_xof' => 'float',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(BoostPackage::class, 'boost_package_id');
    }
}
