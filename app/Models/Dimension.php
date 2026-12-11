<?php

namespace App\Models;

use App\Services\System\MeasurementUnitService;
use App\Traits\Model\HasTranslationsTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property float $max_length
 * @property float $max_width
 * @property float $max_height
 * @property bool $status
 */
class Dimension extends Model
{
    use HasFactory, HasTranslationsTrait;

    protected $fillable = [
        'name',
        'max_length',
        'max_width',
        'max_height',
        'status',
    ];

    protected $casts = [
        'id' => 'integer',
        'max_length' => 'float',
        'max_width' => 'float',
        'max_height' => 'float',
        'status' => 'boolean',
    ];

    public array $translatable = ['name'];

    public function getNameAttribute($value)
    {
        return $this->translatedAttribute('name', $value);
    }

    public function deliveryRules(): BelongsToMany
    {
        return $this->belongsToMany(DeliveryRule::class, 'delivery_rule_dimension_charges');
    }

    public function getSizeLabelAttribute(): string
    {
        return $this->max_length.' × '.$this->max_width.' × '.$this->max_height
            .' '.app(MeasurementUnitService::class)->dimensionUnitLabel();
    }

    public function getVolumeLabelAttribute(): string
    {
        $volume = rtrim(rtrim(number_format($this->max_length * $this->max_width * $this->max_height, 2), '0'), '.');

        return $volume.' '.app(MeasurementUnitService::class)->dimensionUnitLabel().'³';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 1);
    }

    public function scopeInSizeOrder(Builder $query): Builder
    {
        return $query->orderByRaw('(max_length * max_width * max_height) asc');
    }
}
