<?php

namespace Modules\Classifieds\Entities;

use App\CentralLogics\Helpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class ClassifiedCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'vertical_type',
        'icon',
        'voice_prompt_key',
        'status',
        'sort_order',
    ];

    protected $casts = [
        'status' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $appends = ['icon_full_url'];

    public function attributes(): HasMany
    {
        return $this->hasMany(ClassifiedAttribute::class, 'classified_category_id')->orderBy('sort_order');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(ClassifiedListing::class, 'classified_category_id');
    }

    public function getIconFullUrlAttribute(): ?string
    {
        if (! $this->icon) {
            return null;
        }

        return Helpers::getDisk() === 's3'
            ? Storage::disk('s3')->url('classifieds/categories/' . $this->icon)
            : asset('storage/app/public/classifieds/categories/' . $this->icon);
    }
}
