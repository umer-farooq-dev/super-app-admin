<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The vendor's common opening hours. Copied into store_schedule for every store that follows
 * them, so open/closed checks keep reading store_schedule.
 */
class VendorSchedule extends Model
{
    protected $casts = [
        'day' => 'integer',
        'vendor_id' => 'integer',
    ];

    protected $fillable = ['vendor_id', 'day', 'opening_time', 'closing_time'];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}
