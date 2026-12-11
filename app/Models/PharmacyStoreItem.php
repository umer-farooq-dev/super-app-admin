<?php

namespace App\Models;

use App\Events\Pharmacy\PharmacyItemRestocked;
use App\Scopes\StoreScope;
use App\Scopes\ZoneScope;
use App\Services\Promotion\BundleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyStoreItem extends Model
{
    protected $fillable = [
        'item_id',
        'store_id',
        'store_category_id',
        'price',
        'discount',
        'discount_type',
        'stock',
        'maximum_cart_quantity',
        'variations',
        'status',
        'recommended',
    ];

    protected $casts = [
        'item_id' => 'integer',
        'store_id' => 'integer',
        'store_category_id' => 'integer',
        'price' => 'float',
        'discount' => 'float',
        'stock' => 'integer',
        'maximum_cart_quantity' => 'integer',
        'variations' => 'array',
        'status' => 'boolean',
        'recommended' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new ZoneScope);

        static::updated(function (self $listing) {
            $prices = fn ($variations) => array_column((array) $variations, 'price', 'type');

            if ($listing->wasChanged('price') || $prices($listing->getOriginal('variations')) != $prices($listing->variations)) {
                app(BundleService::class)->repriceForItems([$listing->item_id]);
            }

            if ($listing->wasChanged('stock') && (int) $listing->getOriginal('stock') <= 0 && $listing->stock > 0 && $listing->status) {
                PharmacyItemRestocked::dispatch($listing);
            }
        });
    }

    public function scopeSellableIn($query, array $zoneIds, int $moduleId)
    {
        return $query->where('pharmacy_store_items.status', 1)
            ->whereHas('store', fn ($store) => $store->where('status', 1)
                ->where('module_id', $moduleId)
                ->whereIn('zone_id', $zoneIds)
                ->whereHas('zone.modules', fn ($modules) => $modules->where('modules.id', $moduleId))
                ->where(fn ($model) => $model->where('store_business_model', 'commission')
                    ->orWhereHas('store_sub', fn ($sub) => $sub->where('max_order', 'unlimited')->orWhere('max_order', '>', 0))));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScopes([StoreScope::class, ZoneScope::class]);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function storeCategory(): BelongsTo
    {
        return $this->belongsTo(StoreCategory::class);
    }
}
