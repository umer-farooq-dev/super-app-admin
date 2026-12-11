<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Notification preferences decided once per vendor, per module type. Same shape as
 * StoreNotificationSetting.
 */
class VendorNotificationSetting extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'vendor_id' => 'integer',
    ];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}
