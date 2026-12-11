<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrescriptionOffer extends Model
{
    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_NOT_ACCEPTED = 'not_accepted';

    protected $fillable = [
        'prescription_request_id',
        'store_id',
        'status',
        'stock_reserved',
        'distance',
        'delivery_fee',
    ];

    protected $casts = [
        'prescription_request_id' => 'integer',
        'store_id' => 'integer',
        'stock_reserved' => 'boolean',
        'distance' => 'float',
        'delivery_fee' => 'float',
    ];

    public function prescriptionRequest(): BelongsTo
    {
        return $this->belongsTo(PrescriptionRequest::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PrescriptionOfferItem::class);
    }
}
