<?php

namespace Modules\Escrow\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EscrowTransaction extends Model
{
    protected $fillable = [
        'order_id',
        'classified_listing_id',
        'buyer_id',
        'seller_id',
        'gateway',
        'gateway_ref',
        'amount',
        'commission_amount',
        'net_seller_amount',
        'delivery_otp',
        'status',
        'dispute_reason',
        'admin_resolution_note',
        'hold_expires_at',
        'released_at',
    ];

    protected $casts = [
        'amount' => 'float',
        'commission_amount' => 'float',
        'net_seller_amount' => 'float',
        'hold_expires_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }
}
