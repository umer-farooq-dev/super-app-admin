<?php

namespace Modules\Escrow\Entities;

use Illuminate\Database\Eloquent\Model;

class IntercityHub extends Model
{
    protected $fillable = [
        'city_name',
        'hub_name',
        'carrier_name',
        'address_text',
        'contact_phone',
        'base_fee_xof',
        'status',
    ];

    protected $casts = [
        'base_fee_xof' => 'float',
        'status' => 'boolean',
    ];
}
