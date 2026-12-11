<?php

namespace Modules\Rental\Entities;

use App\Traits\Model\InvalidatesCacheTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One vehicle's rate for one flow (driver / self) and one trip type. The unit follows the type:
 * per hour, per day, per month, or per distance unit for one-way and round-way.
 */
class VehiclePrice extends Model
{
    use InvalidatesCacheTrait;

    /** A price change moves the search price slider and the config minimums with it. */
    protected static array $cacheTags = ['vehicle', 'vehicle_price'];

    protected $guarded = ['id'];

    protected $casts = [
        'vehicle_id' => 'integer',
        'price' => 'float',
        'status' => 'integer',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
