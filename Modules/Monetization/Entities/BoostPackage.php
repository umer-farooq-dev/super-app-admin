<?php

namespace Modules\Monetization\Entities;

use Illuminate\Database\Eloquent\Model;

class BoostPackage extends Model
{
    protected $fillable = ['name', 'duration_hours', 'price_xof', 'priority_weight', 'status'];

    protected $casts = [
        'duration_hours' => 'integer',
        'price_xof' => 'float',
        'priority_weight' => 'integer',
        'status' => 'boolean',
    ];
}
