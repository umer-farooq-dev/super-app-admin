<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Settings decided once per vendor and copied onto every store
 * (Documentation/multi-store/multi-store-implementation.md §2.3). Readers keep reading the
 * store columns; only the write-through reads this.
 */
class VendorConfig extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'vendor_id' => 'integer',
        'item_section' => 'boolean',
        'reviews_section' => 'boolean',
        'pos_system' => 'boolean',
        'self_delivery_system' => 'boolean',
        'can_edit_order' => 'boolean',
        'website_builder_status' => 'boolean',
        'store_specific_hours' => 'boolean',
    ];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}
