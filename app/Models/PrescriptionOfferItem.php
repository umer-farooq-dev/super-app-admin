<?php

namespace App\Models;

use App\Scopes\StoreScope;
use App\Scopes\ZoneScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionOfferItem extends Model
{
    public const TYPE_AVAILABLE = 'available';

    public const TYPE_UNAVAILABLE = 'unavailable';

    public const TYPE_ALTERNATIVE = 'alternative';

    protected $fillable = [
        'prescription_offer_id',
        'parent_id',
        'type',
        'item_id',
        'variant',
        'name',
        'quantity',
        'price',
        'discount',
        'discount_type',
    ];

    protected $casts = [
        'prescription_offer_id' => 'integer',
        'parent_id' => 'integer',
        'item_id' => 'integer',
        'quantity' => 'integer',
        'price' => 'float',
        'discount' => 'float',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScopes([StoreScope::class, ZoneScope::class]);
    }

    public function discountedPrice(): ?float
    {
        if ($this->price === null) {
            return null;
        }

        $discount = $this->discount_type === 'percent' ? $this->price * $this->discount / 100 : $this->discount;

        return max(0, round($this->price - $discount, 2));
    }
}
