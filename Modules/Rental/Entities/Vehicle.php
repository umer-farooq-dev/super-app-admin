<?php

namespace Modules\Rental\Entities;

use App\Traits\Model\InvalidatesCacheTrait;
use App\Models\Store;
use App\Traits\Model\SlugTrait;
use App\Traits\Report\ReportFilterTrait;
use App\CentralLogics\Helpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\DB;
use App\Traits\Model\HasTranslationsTrait;
use App\Traits\Model\HasStorageTrait;

class Vehicle extends Model
{
    use HasFactory, ReportFilterTrait, SlugTrait, HasTranslationsTrait, HasStorageTrait, InvalidatesCacheTrait;

    protected static array $cacheTags = ['vehicle'];

    protected $guarded = ['id'];
    protected $casts = [
        'air_condition' => 'integer',
        'customer_bears_fuel_cost' => 'integer',
        'customer_bears_toll_cost' => 'integer',
        'security_deposit_status' => 'integer',
        'security_deposit' => 'float',
        'extra_time_charge_status' => 'integer',
        'admin_suspended' => 'integer',
        'driver_extra_time_charge' => 'float',
        'self_extra_time_charge' => 'float',
        'multiple_vehicles' => 'integer',
        'trip_hourly' => 'integer',
        'trip_day_wise' => 'integer',
        'trip_distance' => 'integer',
        'status' => 'integer',
        'new_tag' => 'integer',
        'provider_id' => 'integer',
        'brand_id' => 'integer',
        'category_id' => 'integer',
        'hourly_price' => 'float',
        'day_wise_price' => 'float',
        'avg_rating' => 'float',
        'distance_price' => 'float',
        'discount_price' => 'float',
        'driver_driven_status' => 'integer',
        'self_driven_status' => 'integer',
        'driver_discount' => 'float',
        'self_discount' => 'float',
        'round_way_stay_charge' => 'float',
        'bag_capacity' => 'integer',
        'total_trip' => 'integer',
        'total_reviews' => 'integer',
        'zone_id' => 'integer',
        'total_vehicle_count' => 'integer',
    ];

    /**
     * @param $query
     * @param $status
     * @return void
     */
    public function scopeOfStatus($query, $status): void
    {
        $query->where('status', '=', $status);
    }

    /**
     * @param $query
     * @param $providerId
     * @return void
     */
    public function scopeOfProvider($query, $providerId): void
    {
        $query->where('provider_id', '=', $providerId);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 1)
        ->whereHas('provider', function($query) {
            $query->where('status', 1)->where('active',1)
                    ->where(function($query) {
                        $query->where('store_business_model', 'commission')
                                ->orWhereHas('store_sub', function($query) {
                                    $query->where(function($query) {
                                        $query->where('max_order', 'unlimited')->orWhere('max_order', '>', 0);
                                    });
                                });
                    });
            });
    }

    /**
     * How many units of this vehicle are free for [$start, $end): every unit it has, minus the
     * quantity already held by its own other open trips whose window overlaps it -- counted per
     * booking (`trip_details.quantity`), not per manually-assigned unit, since most bookings never
     * get a specific VIN/plate assigned. Selects as `total_vehicle_count`, same key as before.
     */
    public function scopeWithAvailableCount($query, $start, $end)
    {
        $held = DB::table('trip_details')
            ->selectRaw('COALESCE(SUM(trip_details.quantity), 0)')
            ->join('trips', 'trips.id', '=', 'trip_details.trip_id')
            ->whereColumn('trip_details.vehicle_id', 'vehicles.id')
            // `trips.awaiting_deposit = 1` is a held draft -- invisible everywhere else via
            // `Trips`'s own PLACED_SCOPE until its deposit is paid -- so it must not hold stock
            // either, or a customer's own hold would block their own next cart change.
            ->where('trips.awaiting_deposit', 0)
            ->whereNotIn('trips.trip_status', ['completed', 'canceled']);
        Trips::whereOccupies($held, $start, $end);

        // Guard, not an unconditional select(): a caller chaining this after its own withCount()/
        // select() must keep those columns, not have them replaced.
        if (is_null($query->getQuery()->columns)) {
            $query->select('vehicles.*');
        }

        return $query->selectRaw('GREATEST((SELECT COUNT(*) FROM vehicle_identities WHERE vehicle_identities.vehicle_id = vehicles.id) - ('.$held->toSql().'), 0) as total_vehicle_count', $held->getBindings());
    }

    /**
     * The same figure `scopeWithAvailableCount` computes, for one vehicle, but safe to trust under
     * a concurrent booking: that scope's held-count is a correlated subquery in the SELECT list, and
     * MySQL's `FOR UPDATE` on the outer query does not extend its "read the latest committed data"
     * guarantee into a SELECT-list subquery's own tables -- proven empirically (two still-open
     * transactions, one committing a competing trip on its own connection: the locked correlated
     * subquery kept reading 0 held, same as no lock at all). Only a row lock taken directly on the
     * tables being counted is guaranteed fresh, hence the two plain, separately `lockForUpdate()`d
     * reads here instead of one subquery. Held conditions must stay identical to the ones above.
     */
    public static function lockedAvailableCount(int $vehicleId, $start, $end, ?int $exceptTripId = null): int
    {
        $identityCount = DB::table('vehicle_identities')->where('vehicle_id', $vehicleId)->lockForUpdate()->count();

        $held = DB::table('trip_details')
            ->join('trips', 'trips.id', '=', 'trip_details.trip_id')
            ->where('trip_details.vehicle_id', $vehicleId)
            // A trip being edited does not compete with itself for its own units.
            ->when($exceptTripId, fn ($q) => $q->where('trips.id', '!=', $exceptTripId))
            ->where('trips.awaiting_deposit', 0)
            ->whereNotIn('trips.trip_status', ['completed', 'canceled']);
        $held = (int) Trips::whereOccupies($held, $start, $end)->lockForUpdate()->sum('trip_details.quantity');

        return max($identityCount - $held, 0);
    }

    /**
     * @return BelongsTo
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'provider_id', 'id');
    }

    /**
     * @return BelongsTo
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(VehicleCategory::class, 'category_id', 'id');
    }

    /**
     * @return BelongsTo
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(VehicleBrand::class, 'brand_id', 'id');
    }

    /**
     * Rates per flow and trip type. Eager-load it (`with('prices')`) wherever vehicles are priced:
     * priceRow() reads the loaded relation, and lazy loading throws outside production.
     */
    public function prices(): HasMany
    {
        return $this->hasMany(VehiclePrice::class);
    }

    public function priceRow(string $drivenBy, string $tripType): ?VehiclePrice
    {
        return $this->prices->first(fn (VehiclePrice $row) => $row->driven_by === $drivenBy && $row->trip_type === $tripType);
    }

    /** The rate for one flow and type, 0 when that type is absent or switched off. */
    public function priceFor(string $drivenBy, string $tripType): float
    {
        $row = $this->priceRow($drivenBy, $tripType);

        return $row && $row->status ? (float) $row->price : 0.0;
    }

    /**
     * @return HasMany
     */
    public function vehicleIdentities(): HasMany
    {
        return $this->hasMany(VehicleIdentity::class);
    }

    /**
     * @return HasMany
     */
    public function trips(): HasMany
    {
        return $this->hasMany(Trips::class);
    }

    public function tripDetails(): HasMany
    {
        return $this->hasMany(TripDetails::class, 'vehicle_id');
    }

    /**
     * @return HasMany
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(VehicleReview::class);
    }


    /**
     * @return MorphMany
     */
    /**
     * @param $string
     * @return bool
     */
    private function isValidJson($string): bool
    {
        json_decode($string);
        return (json_last_error() === JSON_ERROR_NONE);
    }

    /**
     * @return MorphMany
     */
    /**
     * @return mixed|string|null
     */
    public function getThumbnailFullUrlAttribute(): mixed
    {
        return $this->storageFullUrl('vehicle', 'image', $this->thumbnail);
    }

    /**
     * @return array
     */
    public function getImagesFullUrlAttribute(): array
    {
        $images = [];
        $value = is_array($this->images)
            ? $this->images
            : ($this->images && is_string($this->images) && $this->isValidJson($this->images)
                ? json_decode($this->images, true)
                : []);
        if ($value){
            foreach ($value as $item){
                $item = is_array($item)?$item:(is_object($item) && get_class($item) == 'stdClass' ? json_decode(json_encode($item), true):['img' => $item, 'storage' => 'public']);
                $images[] = Helpers::get_full_url('vehicle',$item['img'],$item['storage']);
            }
        }

        return $images;
    }

    /**
     * @return array
     */
    public function getDocumentsFullUrlAttribute(): array
    {
        $images = [];
        $value = is_array($this->documents)
            ? $this->documents
            : ($this->documents && is_string($this->documents) && $this->isValidJson($this->documents)
                ? json_decode($this->documents, true)
                : []);
        if ($value){
            foreach ($value as $item){
                $item = is_array($item)?$item:(is_object($item) && get_class($item) == 'stdClass' ? json_decode(json_encode($item), true):['img' => $item, 'storage' => 'public']);
                $images[] = Helpers::get_full_url('vehicle',$item['img'],$item['storage']);
            }
        }

        return $images;
    }

    public function getNameAttribute($value)
    {
        return $this->translatedAttribute('name', $value);
    }

    public function getDescriptionAttribute($value)
    {
        return $this->translatedAttribute('description', $value);
    }


    protected static function boot()
    {
        parent::boot();
        static::created(function ($item) {
            $item->slug = $item->generateSlug($item->name);
            $item->save();
        });
        static::saved(function($model){

            self::recordStorageDisk($model, 'thumbnail', 'image');

        });
        // Rates of a deleted vehicle would otherwise stay in the search price range and the
        // app's minimum prices.
        static::deleted(function ($vehicle) {
            VehiclePrice::where('vehicle_id', $vehicle->id)->delete();
        });

    }

    public function seoData(){
        return $this->hasOne(VehicleSeoData::class,'vehicle_id','id');
    }
}

