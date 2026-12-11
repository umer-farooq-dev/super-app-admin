<?php

namespace App\Models;

use App\CentralLogics\Helpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrescriptionRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_CANCELLED = 'cancelled';

    public const IMAGE_DIR = 'prescription_request';

    protected $fillable = [
        'user_id',
        'module_id',
        'zone_id',
        'order_type',
        'images',
        'instructions',
        'address',
        'latitude',
        'longitude',
        'status',
        'assigned_store_id',
        'assigned_at',
        'cancelled_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'module_id' => 'integer',
        'zone_id' => 'integer',
        'images' => 'array',
        'address' => 'array',
        'assigned_store_id' => 'integer',
        'assigned_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(PrescriptionOffer::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function assignedStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'assigned_store_id');
    }

    public function imageUrls(): array
    {
        return array_map(
            fn (array $image) => Helpers::get_full_url(self::IMAGE_DIR, $image['img'] ?? null, $image['storage'] ?? 'public'),
            $this->images ?? [],
        );
    }
}
