<?php

namespace Modules\Classifieds\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassifiedAttribute extends Model
{
    protected $fillable = [
        'classified_category_id',
        'name',
        'field_key',
        'field_type',
        'options_json',
        'is_required',
        'status',
        'sort_order',
    ];

    protected $casts = [
        'options_json' => 'array',
        'is_required' => 'boolean',
        'status' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClassifiedCategory::class, 'classified_category_id');
    }
}
