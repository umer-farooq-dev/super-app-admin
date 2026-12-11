<?php

namespace App\Models;

use App\Traits\Model\DemoMaskableTrait;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use App\Traits\Model\HasStorageTrait;

class VendorEmployee extends Authenticatable
{
    use Notifiable, DemoMaskableTrait, HasStorageTrait;

    protected $fillable = ['remember_token','login_remember_token'];

    protected $casts = [
        'employee_role_id' => 'integer',
        'vendor_id' => 'integer',
        'store_id' => 'integer',
        'is_logged_in' => 'boolean',
    ];

    protected $hidden = [
        'password',
        'auth_token',
        'remember_token',
    ];
    public function getImageFullUrlAttribute()
    {
        return $this->storageFullUrl('vendor', 'image', $this->image);
    }
    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function role(){
        return $this->belongsTo(EmployeeRole::class,'employee_role_id');
    }

    /**
     * The stores this employee works in: every store of the vendor they work for.
     *
     * An employee is the vendor's, not a store's (decision #25), so there is nothing to assign --
     * the set is whatever the vendor owns, and it follows the vendor opening a new store without
     * anyone having to re-grant anything. This used to read a `vendor_employee_stores` pivot,
     * which is no longer written or read.
     *
     * Global scopes are dropped on purpose: ZoneScope would hide a store of the employee's own
     * vendor that happens to sit in another zone. store() above is the one store an employee
     * belonged to before employees became vendor-wide; it stays as their default landing store.
     */
    public function stores(): HasMany
    {
        return $this->hasMany(Store::class, 'vendor_id', 'vendor_id')->withoutGlobalScopes();
    }

    protected static function boot()
    {
        parent::boot();
        static::saved(function ($model) {
            self::recordStorageDisk($model, 'image', 'image');
        });
    }
}
