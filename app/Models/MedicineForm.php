<?php

namespace App\Models;

use App\Traits\Model\HasTranslationsTrait;
use App\Traits\Report\ReportFilterTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicineForm extends Model
{
    use HasFactory, HasTranslationsTrait, ReportFilterTrait;

    protected $fillable = [
        'name',
        'status',
    ];

    protected $casts = [
        'id' => 'integer',
        'status' => 'boolean',
    ];

    public array $translatable = ['name'];

    public function getNameAttribute($value)
    {
        return $this->translatedAttribute('name', $value);
    }

    public function pharmacyItemDetails(): HasMany
    {
        return $this->hasMany(PharmacyItemDetails::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 1);
    }
}
