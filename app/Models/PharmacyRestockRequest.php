<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyRestockRequest extends Model
{
    protected $fillable = [
        'user_id',
        'store_id',
        'item_id',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'store_id' => 'integer',
        'item_id' => 'integer',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
