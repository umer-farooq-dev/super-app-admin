<?php

namespace App\Models;

use App\Traits\Model\InvalidatesCacheTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PharmacyItemDetails extends Model
{
    use HasFactory, InvalidatesCacheTrait;

    protected static array $cacheTags = ['common_condition'];

    protected $guarded = ['id'];

    protected $casts = [
        'common_condition_id' => 'integer',
        'medicine_form_id' => 'integer',
        'is_basic' => 'integer',
        'is_prescription_required' => 'integer',
        'is_rejected' => 'integer',
    ];

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function common_condition()
    {
        return $this->belongsTo(CommonCondition::class);
    }

    public function medicine_form()
    {
        return $this->belongsTo(MedicineForm::class);
    }
}
