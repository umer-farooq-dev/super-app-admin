<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Models\Store;
use App\Traits\Model\DemoMaskableTrait;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Traits\Model\HasStorageTrait;
use App\Traits\System\SidebarCountsTrait;


class Vendor extends Authenticatable
{
    use Notifiable, DemoMaskableTrait, HasStorageTrait, SidebarCountsTrait;

    protected $guarded = ['id'];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    protected $hidden = [
        'password',
        'auth_token',
        'remember_token',
    ];
    protected $appends = [];

    public function getImageFullUrlAttribute()
    {
        return $this->storageFullUrl('vendor', 'image', $this->image);
    }

    public function scopeOfStatus($query, $status): void
    {
        $query->where('status', '=', $status);
    }

    /*
     * Approval of the vendor ACCOUNT (multi-store plan §2.1), separate from each store's.
     * status is the admin's on/off switch and is only ever 1 for an approved vendor, so the
     * many "vendor.status = 1" checks keep meaning "an approved vendor the admin has not
     * switched off".
     */
    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_DENIED = 'denied';

    public function scopeApproved($query): void
    {
        $query->where($this->qualifyColumn('approval_status'), self::APPROVAL_APPROVED);
    }

    public function scopePendingApproval($query): void
    {
        $query->where($this->qualifyColumn('approval_status'), self::APPROVAL_PENDING);
    }

    public function scopeDeniedApproval($query): void
    {
        $query->where($this->qualifyColumn('approval_status'), self::APPROVAL_DENIED);
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVAL_APPROVED;
    }

    public function isPendingApproval(): bool
    {
        return $this->approval_status === self::APPROVAL_PENDING;
    }

    public function isDenied(): bool
    {
        return $this->approval_status === self::APPROVAL_DENIED;
    }

    public function order_transaction()
    {
        return $this->hasMany(OrderTransaction::class);
    }

    public function todays_earning()
    {
        return $this->hasMany(OrderTransaction::class)->whereDate('created_at',now());
    }

    public function this_week_earning()
    {
        return $this->hasMany(OrderTransaction::class)->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
    }

    public function this_month_earning()
    {
        return $this->hasMany(OrderTransaction::class)->whereMonth('created_at', date('m'))->whereYear('created_at', date('Y'));
    }

    public function todaysorders()
    {
        return $this->hasManyThrough(Order::class, Store::class)->whereDate('orders.created_at',now());
    }

    public function this_week_orders()
    {
        return $this->hasManyThrough(Order::class, Store::class)->whereBetween('orders.created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
    }

    public function this_month_orders()
    {
        return $this->hasManyThrough(Order::class, Store::class)->whereMonth('orders.created_at', date('m'))->whereYear('orders.created_at', date('Y'));
    }

    public function orders()
    {
        return $this->hasManyThrough(Order::class, Store::class);
    }

    public function stores()
    {
        return $this->hasMany(Store::class);
    }
    public function store()
    {
        return $this->hasOne(Store::class);
    }
    public function withdrawrequests()
    {
        return $this->hasMany(WithdrawRequest::class);
    }
    public function wallet()
    {
        return $this->hasOne(StoreWallet::class);
    }

    /** The vendor's default payout method; one for all their stores (multi-store plan, decision #17). */
    public function disbursement_method()
    {
        return $this->hasOne(DisbursementWithdrawalMethod::class)->where('is_default', 1);
    }

    public function userinfo()
    {
        // The vendor's own identity (for the admin); each store has its own (multi-store plan, Phase 6).
        return $this->hasOne(UserInfo::class,'vendor_id', 'id')->whereNull('store_id');
    }

    /** The zone the vendor operates from (their own location, not any store's). */
    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }

    public function config()
    {
        return $this->hasOne(VendorConfig::class);
    }

    public function schedules()
    {
        return $this->hasMany(VendorSchedule::class);
    }

    public function notificationSettings()
    {
        return $this->hasMany(VendorNotificationSetting::class);
    }

    public function employees()
    {
        return $this->hasMany(VendorEmployee::class);
    }

    protected static function boot()
    {
        parent::boot();
        static::saved(function ($model) {
            self::recordStorageDisk($model, 'image', 'image');
        });

    }


}
