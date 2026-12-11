<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\Model\HasTranslationsTrait;

class CashBack extends Model
{
    use HasFactory, HasTranslationsTrait;
    protected $guarded = ['id'];
    protected $casts = [
        'same_user_limit' => 'integer',
        'total_used' => 'integer',
        'cashback_amount' => 'float',
        'min_purchase' => 'float',
        'max_discount' => 'float',
        'status' => 'boolean',
    ];



    public function orders()
    {
        return $this->hasMany(Order::class,'cash_back_id')->where('is_guest',0);
    }
    /**
     * `?string`, not `string`: `translatedAttribute()` answers `$otherLocale ?? $value` for an
     * empty stored title, which is **null** when the row has no translation at all -- so a cashback
     * whose title is blank used to make a `string` return type throw a TypeError, and every screen
     * that read it was a 500 (defect D-44). The two admin screens now refuse a blank default title,
     * and this no longer crashes if one arrives another way.
     */
    public function getTitleAttribute($value): ?string
    {
        return $this->translatedAttribute('title', $value);
    }

       /**
     * @param $query
     * @return mixed
     */
    public function scopeActive($query): mixed
    {
        return $query->where('status', 1);
    }
    
    public function scopeRental($query): mixed
    {
        return $query->where('is_rental', 1);
    }

    public function scopeService($query): mixed
    {
        return $query->where('is_service', 1);
    }

    /**
     * @param $query
     * @return mixed
     */

    public function scopeRunning($query): mixed
    {
        return $query->where(function($q){
                $q->whereDate('end_date', '>=', date('Y-m-d'))->orWhereNull('end_date');
            })->where(function($q){
                $q->whereDate('start_date', '<=', date('Y-m-d'))->orWhereNull('start_date');
            });
    }

}
