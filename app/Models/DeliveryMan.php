<?php

namespace App\Models;

use App\Support\Settings\BusinessRules;
use App\CentralLogics\Helpers;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Scopes\ZoneScope;
use App\Models\Store;
use App\Models\Vendor;
use Modules\RideShare\Entities\RideReview;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RiderDetail;
use Modules\RideShare\Entities\TimeTrack;
use Modules\RideShare\Entities\UserLastLocation;
use Modules\RideShare\Entities\UserLevel;
use Modules\RideShare\Entities\UserLevelHistory;
use Modules\RideShare\Entities\RiderVehicle;
use Illuminate\Database\Eloquent\Builder;
use App\Traits\Item\MissingAddonRelationsTrait;
use App\Traits\Model\DemoMaskableTrait;
use App\Traits\Model\HasStorageTrait;

class DeliveryMan extends Authenticatable
{
    use Notifiable, DemoMaskableTrait, HasStorageTrait, MissingAddonRelationsTrait;

    protected $casts = [
        'zone_id' => 'integer',
        'status'=>'boolean',
        'active'=>'integer',
        'available'=>'integer',
        'earning'=>'integer',
        'store_id'=>'integer',
        'current_orders'=>'integer',
        'vehicle_id'=>'integer',
        'ref_by'=>'integer',
        'loyalty_point'=>'integer',
    ];

    protected $guarded = [];

    protected $hidden = [
        'password',
        'auth_token',
    ];

    protected $appends = ['image_full_url','identity_image_full_url'];

    public function getFullNameAttribute()
    {
        return $this->f_name . ' ' . $this->l_name;
    }

    public function getRefCodeAttribute($value)
    {
        if ($value) {
            return $value;
        }

        $code = Helpers::generate_referer_code('deliveryman');

        $this->newQuery()
            ->where('id', $this->id)
            ->update(['ref_code' => $code]);

        $this->attributes['ref_code'] = $code;

        return $code;
    }

    public function referalHistory()
    {
        return $this->hasMany(DeliverymanReferralHistory::class);
    }
    public function total_canceled_orders()
    {
        return $this->hasMany(Order::class)->where('order_status','canceled');
    }
    public function total_ongoing_orders()
    {
        return $this->hasMany(Order::class)->whereIn('order_status',['handover','picked_up']);
    }

    public function userinfo()
    {
        return $this->hasOne(UserInfo::class,'deliveryman_id', 'id');
    }

    /**
     * The vendor who hired this courier, or null for one of the platform's own `zone_wise`
     * riders (plan decision #33).
     */
    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * The vendor's delivery men who may carry one store's orders (decision #33, revised
     * 2026-10-18): the store's own vendor, the store's zone, and a store that runs its own
     * delivery. There is no per-store assignment -- the courier's zone decides.
     */
    public function scopeForStore($query, $storeId)
    {
        $store = Store::withoutGlobalScopes()->runsOwnDelivery()->whereKey($storeId)->first(['id', 'vendor_id', 'zone_id']);

        return $store
            ? $query->where($this->qualifyColumn('vendor_id'), $store->vendor_id)->where($this->qualifyColumn('zone_id'), $store->zone_id)
            : $query->whereRaw('0 = 1');
    }

    /** Push topic of a vendor's couriers in one zone: their self-delivery stores' new orders. */
    public static function vendorTopic(mixed $vendorId, mixed $zoneId): string
    {
        return 'vendor_dm_'.$vendorId.'_'.$zoneId;
    }

    /** Every courier a vendor hired, across their stores — the Business level's list. */
    public function scopeForVendor($query, $vendorId)
    {
        return $query->where($this->qualifyColumn('vendor_id'), $vendorId);
    }

    public function vehicle()
    {
        return $this->belongsTo(DMVehicle::class, 'vehicle_id')->withoutGlobalScope('delivery_only');
    }

    public function rider_vehicle()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasOne();
        }

        return $this->hasOne(RiderVehicle::class, 'rider_id');
    }

    public function vehicleCategory()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasOne();
        }

        return $this->hasOne(RiderVehicle::class, 'rider_id')->with('category');
    }

    public function riderDetails()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasOne();
        }

        return $this->hasOne(RiderDetail::class, 'user_id', 'id');
    }
    public function driverTrips()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(RideRequest::class, 'driver_id');
    }

    public function todays_rides()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(RideRequest::class, 'driver_id')
            ->whereDate('accepted_at', now());
    }

    public function this_week_rides()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(RideRequest::class, 'driver_id')
            ->whereBetween('accepted_at', [
                Carbon::now()->startOfWeek(),
                Carbon::now()->endOfWeek(),
            ]);
    }

    public function this_month_rides()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(RideRequest::class, 'driver_id')
            ->whereBetween('accepted_at', [
                Carbon::now()->startOfMonth(),
                Carbon::now()->endOfMonth(),
            ]);
    }
    public function driverCompletedTrips()
    {
        return $this->hasMany(RideRequest::class, 'driver_id')->where('current_status', 'completed');
    }
    public function driverCancelledTrips()
    {
        return $this->hasMany(RideRequest::class, 'driver_id')->where('current_status', 'cancelled');
    }

    public function level()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonRelation('user_level_id');
        }

        return $this->hasOneThrough(
            UserLevel::class,
            RiderDetail::class,
            'user_id',
            'id',
            'id',
            'user_level_id'
        );
    }

    public function getUserLevelIdAttribute(): mixed
    {
        return $this->riderDetails?->user_level_id;
    }

    public function levelHistory()
    {
        return $this->hasMany(UserLevelHistory::class, 'user_id');
    }

    public function latestLevelHistory()
    {
        return $this->hasOne(UserLevelHistory::class, 'user_id')->latestOfMany();
    }

    public function givenReviews()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(RideReview::class, 'given_by')->where('review_for', CUSTOMER);
    }

    public function receivedReviews()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(RideReview::class, 'received_by')->where('review_for', DRIVER);
    }

    public function rideRating()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(RideReview::class, 'received_by')->where('review_for', DRIVER)
            ->where('status', 1)
            ->select(DB::raw('avg(rating) average, count(received_by) rating_count, received_by'))
            ->groupBy('received_by');
    }

    public function getCombinedRatingAttribute()
    {
        $ride = DB::table('ride_reviews')
            ->where('review_for', 'driver')
            ->where('received_by', $this->id)
            ->where('status', 1)
            ->select('rating');

        $dm = DB::table('d_m_reviews')
            ->where('delivery_man_id', $this->id)
            ->where('status', 1)
            ->select('rating');

        $union = $ride->unionAll($dm);

        return DB::query()
            ->fromSub($union, 'all_reviews')
            ->selectRaw('AVG(rating) as average, COUNT(*) as total')
            ->first();
    }

    public function lastLocations()
    {
        return $this->hasOne(UserLastLocation::class, 'user_id')->where('type', 'rider');
    }

    public function getDriverLastTrip()
    {
        return $this->driverTrips()
            ->whereIn('current_status', ['accepted', 'ongoing'])->get();
    }

    public function getDriverOngoingTrip() {
        return $this->driverTrips()
            ->where('current_status', 'ongoing')->first();
    }

    public function getDriverAcceptedTrip()
    {
        return $this->driverTrips()
            ->where('current_status', 'accepted')->first();
    }

    public function driverDetails()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasOne();
        }

        return $this->hasOne(RiderDetail::class, 'user_id');
    }

    public function latestTrack()
    {
        if (! addon_published_status('RideShare')) {
            return $this->missingAddonHasOne();
        }

        return $this->hasOne(TimeTrack::class, 'user_id')->latestOfMany();
    }

    public function timeTrack()
    {
        return $this->hasMany(TimeTrack::class, 'user_id');
    }


    public function wallet()
    {
        return $this->hasOne(DeliveryManWallet::class, 'delivery_man_id');
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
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
        return $this->hasMany(Order::class)->whereDate('accepted',now());
    }

    public function total_delivered_orders()
    {
        return $this->hasMany(Order::class)->where('order_status','delivered');
    }

    public function this_week_orders()
    {
        return $this->hasMany(Order::class)->whereBetween('accepted', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]);
    }

    public function delivery_history()
    {
        return $this->hasMany(DeliveryHistory::class, 'delivery_man_id');
    }

    public function last_location()
    {
        return $this->hasOne(DeliveryHistory::class, 'delivery_man_id')->latestOfMany();
    }

    public function zone()
    {
        return $this->belongsTo(Zone::class);
    }

    public function reviews()
    {
        return $this->hasMany(DMReview::class);
    }

    public function disbursement_method()
    {
        return $this->hasOne(DisbursementWithdrawalMethod::class)->where('is_default',1);
    }

    public function rating()
    {
        return $this->hasMany(DMReview::class)
            ->select(DB::raw('avg(rating) average, count(delivery_man_id) rating_count, delivery_man_id'))
            ->groupBy('delivery_man_id');
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1)->where('application_status','approved');
    }
    public function scopeInActive($query)
    {
        return $query->where('active', 0)->where('application_status','approved');
    }

    public function scopeEarning($query)
    {
        return $query->where('earning', 1);
    }

    public function scopeAvailable($query)
    {
        return $query->where('current_orders', '<' ,BusinessRules::dmMaximumOrders());
    }

    public function scopeUnavailable($query)
    {
        return $query->where('current_orders', '>' ,BusinessRules::dmMaximumOrders());
    }

    public function scopeZonewise($query)
    {
        return $query->where('type','zone_wise');
    }

    public function getImageFullUrlAttribute()
    {
        return $this->storageFullUrl('delivery-man', 'image', $this->image);
    }
    public function getIdentityImageFullUrlAttribute(){
        $images = [];
        $value = is_array($this->identity_image)
            ? $this->identity_image
            : ($this->identity_image && is_string($this->identity_image) && $this->isValidJson($this->identity_image)
                ? json_decode($this->identity_image, true)
                : []);
        if ($value){
            foreach ($value as $item){
                $item = is_array($item)?$item:(is_object($item) && get_class($item) == 'stdClass' ? json_decode(json_encode($item), true):['img' => $item, 'storage' => 'public']);
                $images[] = Helpers::get_full_url('delivery-man',$item['img'],$item['storage']);
            }
        }

        return $images;
    }

    private function isValidJson($string)
    {
        json_decode($string);
        return (json_last_error() === JSON_ERROR_NONE);
    }

    public function scopeRider($query)
    {
        return $query->withoutGlobalScope('delivery_only')->where('is_ride', 1);
    }

    protected static function booted()
    {
        static::addGlobalScope(new ZoneScope);


        static::addGlobalScope('delivery_only', function (Builder $builder) {
            if (request()->is('api/*') || request()->is('deliveryman-earning-report-invoice/*') || ! addon_published_status('RideShare')) {
                return;
            }

            $builder->where('is_delivery', 1);
        });
    }

    protected static function boot()
    {
        parent::boot();
        static::saved(function ($model) {
            self::recordStorageDisk($model, 'image', 'image');
        });
        static::deleting(fn ($model) => $model->delivery_history()->delete());

    }
}
