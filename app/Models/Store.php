<?php

namespace App\Models;

use App\Traits\Model\InvalidatesCacheTrait;
use App\CentralLogics\Helpers;
use App\Scopes\ZoneScope;
use App\Services\Marketing\AdvertisementService;
use App\Services\Store\StoreDeletionService;
use App\Traits\Item\ItemFilterTrait;
use App\Traits\Report\ReportFilterTrait;
use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use App\Traits\Model\DemoMaskableTrait;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\TripTransaction;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Entities\VehicleDriver;
use Modules\Rental\Entities\VehicleIdentity;
use Modules\Rental\Entities\VehicleReview;
use Modules\Service\Entities\Service;
use Modules\Service\Entities\ServiceBooking;
use Modules\Service\Entities\ServiceReview;
use Modules\TaxModule\Entities\OrderTax;
use App\Traits\Model\SlugTrait;
use App\Traits\Item\MissingAddonRelationsTrait;
use App\Traits\Model\HasStorageTrait;
use App\Traits\Model\HasTranslationsTrait;
use App\Traits\System\SidebarCountsTrait;
use App\Traits\Store\StoreSubscriptionValidityTrait;

/**
 * Class Store
 *
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property string|null $logo
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $address
 * @property string|null $footer_text
 * @property float $minimum_order
 * @property float|null $comission
 * @property bool $schedule_order
 * @property bool $status
 * @property int $vendor_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property bool $free_delivery
 * @property string|null $rating
 * @property string|null $cover_photo
 * @property bool $delivery
 * @property bool $take_away
 * @property bool $item_section
 * @property float $tax
 * @property int|null $zone_id
 * @property bool $reviews_section
 * @property bool $active
 * @property string $off_day
 * @property string|null $gst
 * @property bool $self_delivery_system
 * @property bool $pos_system
 * @property float $minimum_shipping_charge
 * @property string|null $delivery_time
 * @property bool $veg
 * @property bool $non_veg
 * @property int $order_count
 * @property int $total_order
 * @property int $module_id
 * @property string $pickup_zone_id
 * @property int $order_place_to_schedule_interval
 * @property bool $featured
 * @property float $per_km_shipping_charge
 * @property bool $prescription_order
 * @property string|null $slug
 * @property float|null $maximum_shipping_charge
 * @property bool $cutlery
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $meta_image
 * @property bool $announcement
 * @property string|null $announcement_message
 * @property string|null $comment
 */
class Store extends Model
{
    use ReportFilterTrait, DemoMaskableTrait, SlugTrait, ItemFilterTrait, MissingAddonRelationsTrait, HasStorageTrait, HasTranslationsTrait, SidebarCountsTrait, InvalidatesCacheTrait;

    protected static array $cacheTags = ['store'];

    public const IMAGE_URL_APPENDS = ['logo_full_url', 'cover_photo_full_url', 'meta_image_full_url', 'tin_certificate_image_full_url'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'name',
        'phone',
        'email',
        'logo',
        'latitude',
        'longitude',
        'address',
        'footer_text',
        'minimum_order',
        'comission',
        'schedule_order',
        'status',
        'vendor_id',
        'free_delivery',
        'rating',
        'cover_photo',
        'delivery',
        'take_away',
        'item_section',
        'tax',
        'zone_id',
        'reviews_section',
        'active',
        'off_day',
        'gst',
        'self_delivery_system',
        'pos_system',
        'minimum_shipping_charge',
        'delivery_time',
        'veg',
        'non_veg',
        'order_count',
        'total_order',
        'module_id',
        'pickup_zone_id',
        'order_place_to_schedule_interval',
        'featured',
        'per_km_shipping_charge',
        'prescription_order',
        'slug',
        'maximum_shipping_charge',
        'cutlery',
        'meta_title',
        'meta_description',
        'meta_image',
        'announcement',
        'announcement_message',
        'comment',
        'tin',
        'tin_expire_date',
        'tin_certificate_image',
    ];

    /**
     * @var string[]
     */
    protected $casts = [
        'minimum_order' => 'float',
        'comission' => 'float',
        'tax' => 'float',
        'minimum_shipping_charge' => 'float',
        'maximum_shipping_charge' => 'float',
        'per_km_shipping_charge' => 'float',
        'schedule_order' => 'boolean',
        'free_delivery' => 'boolean',
        'vendor_id' => 'integer',
        'status' => 'integer',
        'delivery' => 'boolean',
        'take_away' => 'boolean',
        'zone_id' => 'integer',
        'module_id' => 'integer',
        'item_section' => 'boolean',
        'reviews_section' => 'boolean',
        'active' => 'boolean',
        'gst_status' => 'boolean',
        'pos_system' => 'boolean',
        'cutlery' => 'boolean',
        'self_delivery_system' => 'integer',
        'open' => 'integer',
        'gst_code' => 'string',
        'off_day' => 'string',
        'gst' => 'string',
        'veg' => 'integer',
        'non_veg' => 'integer',
        'order_place_to_schedule_interval' => 'integer',
        'featured' => 'integer',
        'items_count' => 'integer',
        'prescription_order' => 'boolean',
        'announcement' => 'integer',
        'rating_count' => 'integer',
        'reviews_comments_count' => 'integer',
        'package_id' => 'integer',
        'distance' => 'float',
        'meta_data' => 'array',
    ];

    /**
     * @var string[]
     */
    protected $appends = ['gst_status', 'gst_code', 'ad'];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'gst',
        'storeConfig',
    ];

    protected $with = ['storeConfig'];

    /**
     * @return mixed
     */
    public function getNameAttribute($value)
    {
        return $this->translatedAttribute('name', $value);
    }

    public function getAddressAttribute($value): mixed
    {
        return $this->translatedAttribute('address', $value);
    }

    /**
     * A commission store whose "Store-managed delivery" the admin turned off does not offer home
     * delivery: the vendor panel hides the switch and the POS takes away only.
     */
    public function homeDeliveryAllowed(): bool
    {
        return ! ($this->store_business_model == 'commission' && ! $this->self_delivery_system);
    }

    public function getSubSelfDeliveryAttribute(): mixed
    {
        // A subscription plan only permits self delivery; the store's own "Store-managed delivery"
        // switch still decides. Reading the plan alone ignored an admin turning the switch off, so
        // the store kept self-delivery checkout, charges and the free-delivery option.
        if ($this->store_business_model == 'subscription' && isset($this->store_sub)) {
            return (int) ($this->store_sub?->self_delivery && $this->self_delivery_system);
        }

        return $this->self_delivery_system;
    }

    public function getChatPermissionAttribute(): mixed
    {
        if ($this->store_business_model == 'subscription' && isset($this->store_sub)) {
            return (int) $this->store_sub->chat;
            unset($this->store_sub);
        }

        return 0;
    }

    public function getReviewPermissionAttribute(): mixed
    {
        if ($this->store_business_model == 'subscription' && isset($this->store_sub)) {
            return (int) $this->store_sub->review;
            unset($this->store_sub);
        }

        return $this->reviews_section;
    }

    public function canAccessServiceReviews(): bool
    {
        if ($this->store_business_model == 'subscription' && isset($this->store_sub)) {
            return (bool) $this->store_sub->review;
        }

        return (bool) ($this->storeConfig?->show_reviews_provider_panel ?? true);
    }

    public function getIsValidSubscriptionAttribute(): mixed
    {
        if ($this->store_business_model == 'subscription' && isset($this->store_sub)) {
            return (int) 1;
            unset($this->store_sub);
        }

        return 0;
    }

    public function consumeSubscriptionOrder(): void
    {
        if ($this->is_valid_subscription == 1 && $this->store_sub?->max_order != 'unlimited' && $this->store_sub?->max_order > 0) {
            $this->store_sub->decrement('max_order', 1);
        }
    }

    public function getModuleTypeAttribute(): mixed
    {
        if ($this->relationLoaded('module')) {
            return $this->module?->module_type;
        }

        return Helpers::module_type_by_id($this->module_id);
    }

    /**
     * The plan that governs this store right now.
     *
     * A store awaiting approval holds the plan it was created with: `applyPlan` saves it with
     * `status = 0` and no expiry, and `StoreApprovalService::startSubscriptionPeriod` starts the
     * period on approval (decision #15). `store_sub` only sees status-1 rows, so until then the
     * plan lives in `store_sub_update_application`. The `Subscription` middleware already read
     * exactly this fallback to decide which pages a pending store may open; naming it here is what
     * keeps the item cap and the middleware from disagreeing.
     */
    public function getEffectiveSubscriptionAttribute(): mixed
    {
        return $this->store_sub ?? ($this->isApproved() ? null : $this->store_sub_update_application);
    }

    public function getProductUploaadCheckAttribute(): mixed
    {
        // Resolved only for a subscription store, so a commission one costs no extra query.
        $sub = $this->store_business_model == 'subscription' ? $this->effective_subscription : null;

        if (isset($sub)) {

            if ($sub->max_product == 'unlimited') {
                return 'unlimited';
            } else {
                if ($this->module_type == 'rental') {
                    return $this->vehicles()->where('status', 1)->count() - $sub->max_product;
                }

                if ($this->module_type == 'pharmacy') {
                    return $this->pharmacyStoreItems()->where('status', 1)->count() - $sub->max_product;
                }

                return $this->items()->where('status', 1)->withoutGlobalScope(\App\Scopes\StoreScope::class)->count() - $sub->max_product;
            }
        }

        return 'commission';
    }

    public function getLogoFullUrlAttribute()
    {
        return $this->storageFullUrl('store', 'logo', $this->logo);
    }

    public function getTinCertificateImageFullUrlAttribute()
    {
        return $this->storageFullUrl('store', 'tin_certificate_image', $this->tin_certificate_image);
    }

    public function getCoverPhotoFullUrlAttribute()
    {
        return $this->storageFullUrl('store/cover', 'cover_photo', $this->cover_photo);
    }

    public function getMetaImageFullUrlAttribute()
    {
        return $this->storageFullUrl('store', 'meta_image', $this->meta_image);
    }


    public function wallet()
    {
        return $this->hasOne(StoreWallet::class,'vendor_id','vendor_id');
    }


    public function package(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPackage::class, 'package_id');
    }

    public function store_sub(): HasOne
    {
        return $this->hasOne(StoreSubscription::class)->where('status', 1)->latestOfMany();
    }

    public function store_subs(): HasMany
    {
        return $this->hasMany(StoreSubscription::class, 'store_id');
    }

    public function store_sub_trans(): HasOne
    {
        return $this->hasOne(SubscriptionTransaction::class)->latest();
    }

    public function store_all_sub_trans(): HasMany
    {
        return $this->hasMany(SubscriptionTransaction::class);
    }

    public function store_sub_update_application(): HasOne
    {
        return $this->hasOne(StoreSubscription::class)->latestOfMany();
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * Called when the admin switches this store off. A token belongs to a person, not a store,
     * so it is revoked only when that person has no other active store left to work in —
     * otherwise suspending one store logged the owner out of all of them. With one store per
     * vendor this revokes exactly as before.
     */
    public function revokeApiTokens(): void
    {
        $hasOtherActiveStore = self::withoutGlobalScopes()
            ->where('vendor_id', $this->vendor_id)
            ->where('id', '!=', $this->id)
            ->where('status', 1)
            ->exists();

        if ($hasOtherActiveStore) {
            return;
        }

        $this->vendor?->forceFill(['auth_token' => null])->save();

        // Every employee of the vendor works in every one of its stores (decision #25), so their
        // tokens go at the same moment the owner's does, on the same test, and not before.
        VendorEmployee::where('vendor_id', $this->vendor_id)->update(['auth_token' => null]);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function advertisements(): HasMany
    {
        return $this->hasMany(Advertisement::class)->valid();
    }

    public function getAdAttribute(): int
    {
        if (array_key_exists('ad', $this->attributes)) {
            return (int) $this->attributes['ad'];
        }

        // Present only when the caller opted in with withAdExists().
        if (array_key_exists('advertisements_exists', $this->attributes)) {
            return (int) $this->attributes['advertisements_exists'];
        }

        if ($this->relationLoaded('advertisements')) {
            return $this->advertisements->isNotEmpty() ? 1 : 0;
        }

        // One cached set for the whole request instead of a per-row EXISTS
        // subquery on every store query, or a per-model exists() N+1 here.
        return (int) in_array((int) $this->getKey(), app(AdvertisementService::class)->validStoreIds(), true);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function pharmacyStoreItems(): HasMany
    {
        return $this->hasMany(PharmacyStoreItem::class);
    }

    public function getItemsCountAttribute($value): int
    {
        return (int) $value + (int) ($this->attributes['pharmacy_items_count'] ?? 0);
    }

    public function visibleItems(): HasMany
    {
        return $this->items()->where('status', 1)->where('is_approved', 1);
    }

    public function storeCategories(): HasMany
    {
        return $this->hasMany(StoreCategory::class);
    }

    public function itemsForReorder(): HasMany
    {
        return $this->items()->orderby('avg_rating', 'desc')->orderby('recommended', 'desc');
    }

    public function activeCoupons(): HasMany
    {
        // Bare column comparison, not whereDate() -- see Advertisement::scopeValid().
        $today = date('Y-m-d');

        return $this->hasMany(Coupon::class)->where('status', '=', 1)->where('expire_date', '>=', $today)->where('start_date', '<=', $today);
    }

    public function coupon(): HasMany
    {
        return $this->hasMany(Coupon::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(StoreSchedule::class)->orderBy('opening_time');
    }

    public function deliverymen(): HasMany
    {
        return $this->hasMany(DeliveryMan::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trips::class, 'provider_id');
    }

    public function serviceBookings(): HasMany
    {
        if (! service_addon_active()) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(ServiceBooking::class, 'provider_id');
    }

    public function todays_trip_earning()
    {
        return $this->hasMany(TripTransaction::class, 'provider_id')->whereDate('created_at', now());
    }

    public function this_week_trip_earning()
    {
        // Monday week clamped to the month, the vendor app's one period rule.
        return $this->hasMany(TripTransaction::class, 'provider_id')
            ->where('created_at', '>=', \Modules\Rental\Services\Report\ProviderEarningStatisticsService::periodStarts()['this_week']);
    }

    public function this_month_trip_earning()
    {
        return $this->hasMany(TripTransaction::class, 'provider_id')->whereMonth('created_at', date('m'))->whereYear('created_at', date('Y'));
    }

    public function discount(): HasOne
    {
        return $this->hasOne(Discount::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function getPickupZones()
    {
        $zoneIds = is_array($this->pickup_zone_id)
            ? $this->pickup_zone_id
            : json_decode($this->pickup_zone_id ?? '', true);

        return Zone::whereIn('id', is_array($zoneIds) ? $zoneIds : [])->get();
    }

    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class);
    }

    public function itemCampaigns(): HasMany
    {
        return $this->hasMany(ItemCampaign::class);
    }

    /**
     * The store's side of the two promotion enrolment conversations.
     *
     * Both return every enrolment whatever its state, not just the approved ones: the vendor
     * panel has to show a pending request and a rejection with its reason, and filtering here
     * would make "approved" the only thing the relation can express. Callers narrow with
     * ->approved() when they mean live.
     */
    public function happyHourEnrollments(): HasMany
    {
        return $this->hasMany(HappyHourStore::class);
    }

    public function bogoOfferEnrollments(): HasMany
    {
        return $this->hasMany(BogoOfferStore::class);
    }

    public function bundles(): HasMany
    {
        return $this->hasMany(Bundle::class);
    }

    public function reviews(): HasManyThrough
    {
        return $this->hasManyThrough(Review::class, Item::class);
    }

    public function storeReviews(): HasMany|HasManyThrough
    {
        return $this->module_type === 'pharmacy' ? $this->hasMany(Review::class) : $this->reviews();
    }

    public function vehicle_reviews(): HasMany
    {
        return $this->hasMany(VehicleReview::class, 'provider_id');
    }

    public function service_reviews(): HasMany
    {
        if (! service_addon_active()) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(ServiceReview::class, 'store_id');
    }

    public function services(): HasMany
    {
        if (! service_addon_active()) {
            return $this->missingAddonHasMany();
        }

        return $this->hasMany(Service::class, 'store_id');
    }

    public function module_items()
    {
        return $this->module?->module_type === 'service' ? $this->services() : $this->items();
    }

    public function module_reviews()
    {
        return $this->module?->module_type === 'service' ? $this->service_reviews() : $this->reviews();
    }

    public function reviews_comments()
    {
        return $this->storeReviews()->whereNotNull('comment');
    }

    // No disbursement_method() here: payout methods belong to the vendor (Vendor::disbursement_method).

    public function pickupZoneIds(): array
    {
        $stored = $this->pickup_zone_id;

        if (empty($stored)) {
            return [];
        }

        return is_string($stored) ? ((array) json_decode($stored, true)) : (array) $stored;
    }

    /**
     * `pickup_zone_id` is written as a JSON array of zone ids, but not consistently typed: the
     * vendor panel casts each id to int before encoding, the admin panel does not, so existing
     * rows mix `[1]` and `["1"]`. MySQL's JSON_CONTAINS is type-strict, so matching only one
     * form silently excludes every store saved under the other -- check both per zone id.
     */
    public function scopeServingPickupZones($query, array $zoneIds): void
    {
        $query->when($zoneIds, fn ($builder) => $builder->where(function ($group) use ($zoneIds) {
            foreach (array_values($zoneIds) as $zoneId) {
                $group->orWhereJsonContains('pickup_zone_id', (int) $zoneId)
                    ->orWhereJsonContains('pickup_zone_id', (string) $zoneId);
            }
        }));
    }

    public function scopeWithoutModule($query, $moduleType)
    {
        return $query->whereHas('module', function ($q) use ($moduleType) {
            $q->whereNot('module_type', $moduleType);
        });
    }

    public function getScheduleOrderAttribute($value): bool
    {
        return (bool) (Helpers::schedule_order() ? $value : 0);
    }

    public function getRatingAttribute($value): array
    {
        $ratings = $value ? json_decode($value, true) : [];
        $rating5 = $ratings ? $ratings[5] : 0;
        $rating4 = $ratings ? $ratings[4] : 0;
        $rating3 = $ratings ? $ratings[3] : 0;
        $rating2 = $ratings ? $ratings[2] : 0;
        $rating1 = $ratings ? $ratings[1] : 0;

        return [$rating5, $rating4, $rating3, $rating2, $rating1];
    }

    private function decodedGst(): array
    {
        if (blank($this->gst)) {
            return [];
        }

        $decoded = is_array($this->gst) ? $this->gst : json_decode($this->gst, true);

        return is_array($decoded) ? $decoded : [];
    }

    public function getGstStatusAttribute(): bool
    {
        return (bool) ($this->decodedGst()['status'] ?? 0);
    }

    public function getGstCodeAttribute(): string
    {
        return (string) ($this->decodedGst()['code'] ?? '');
    }

    public function scopeModule($query, $module_id): mixed
    {
        return $query->where('module_id', $module_id);
    }

    public function scopeWithModuleType($query, $moduleType)
    {
        return $query->whereHas('module', function ($q) use ($moduleType) {
            $q->where('module_type', $moduleType);
        });
    }

    /**
     * Stores whose own delivery men carry their orders (decision #33): a module that sells items,
     * with self-delivery on -- the package's flag for a subscription store, as dispatch reads it.
     */
    public function scopeRunsOwnDelivery($query)
    {
        $itemModules = array_values(array_filter(
            config('module.module_type', []),
            fn ($type) => (bool) (config('module.'.$type.'.item_catalog') ?? false)
        ));

        return $query
            ->whereHas('module', fn ($module) => $module->whereIn('module_type', $itemModules))
            ->where(fn ($flag) => $flag
                ->where(fn ($own) => $own->where('store_business_model', '!=', 'subscription')->where('self_delivery_system', 1))
                ->orWhere(fn ($subscribed) => $subscribed->where('store_business_model', 'subscription')
                    ->whereHas('store_sub', fn ($package) => $package->where('self_delivery', 1))));
    }

    public function scopeDelivery($query): void
    {
        $query->where('delivery', 1);
    }

    public function scopeTakeaway($query): void
    {
        $query->where('take_away', 1);
    }

    public function scopeActive($query): mixed
    {
        $query = $query->where('status', 1)
            ->where(function ($query) {
                $query->where('store_business_model', 'commission')
                    ->orWhereHas('store_sub', function ($query) {
                        $query->where(function ($query) {
                            $query->where('max_order', 'unlimited')->orWhere('max_order', '>', 0);
                        });
                    });
            });

        return $query;
    }

    public function scopeFeatured($query): mixed
    {
        return $query->where('featured', '=', 1);
    }

    public function scopeOpened($query): mixed
    {
        return $query->where('active', 1);
    }

    /*
     * Each store is approved on its own (multi-store plan §2.1). Until now a store's approval
     * was read off vendors.status (null pending · 0 denied · 1 approved), which no longer works
     * once one vendor can have an approved store and a pending one. stores.status stays the
     * admin's on/off switch and is only ever 1 for an approved store, so customer-facing
     * queries keep filtering on status alone.
     */
    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_DENIED = 'denied';

    public function scopeApproved($query): mixed
    {
        return $query->where($this->qualifyColumn('approval_status'), self::APPROVAL_APPROVED);
    }

    public function scopePendingApproval($query): mixed
    {
        return $query->where($this->qualifyColumn('approval_status'), self::APPROVAL_PENDING);
    }

    public function scopeDeniedApproval($query): mixed
    {
        return $query->where($this->qualifyColumn('approval_status'), self::APPROVAL_DENIED);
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

    /**
     * Can this store open its chat inbox? The same two gates `vendor.message.list` has:
     * VendorMiddleware refuses a store under review, and the Subscription middleware refuses an
     * unsubscribed store or a plan without chat. The sidebar link and the chat poll read this, so
     * they no longer offer (or call) a route that would refuse them.
     */
    public function canOpenChat(): bool
    {
        if (! $this->isApproved()) {
            return false;
        }

        return match ($this->store_business_model) {
            'subscription' => (int) $this->effective_subscription?->chat === 1,
            'unsubscribed', 'none' => false,
            default => true,
        };
    }

    /** Rental and Service stores are "providers" in their own modules, and the panel says so. */
    public function isProvider(): bool
    {
        return in_array($this->module_type, ['rental', 'service'], true);
    }

    /**
     * Module ids whose stores are always open (`always_open` in config/module.php: online shops).
     * They keep no opening hours that matter -- no schedule row closes them -- so every open check
     * counts them open. The vendor's own "temporarily closed" switch (`active`) still applies.
     *
     * @return int[]
     */
    public static function alwaysOpenModuleIds(): array
    {
        return once(fn () => Module::withoutGlobalScopes()
            ->whereIn('module_type', collect(config('module'))->filter(fn ($type) => is_array($type) && ($type['always_open'] ?? false))->keys())
            ->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function isAlwaysOpen(): bool
    {
        return in_array((int) $this->module_id, self::alwaysOpenModuleIds(), true);
    }

    /** An online shop's hours, whatever its rows say: every day, all day. */
    public static function allDaySchedule(int $storeId): array
    {
        return array_map(fn (int $day) => [
            'id' => 0,
            'store_id' => $storeId,
            'day' => $day,
            'opening_time' => '00:00:00',
            'closing_time' => '23:59:59',
        ], range(0, 6));
    }

    /**
     * Every API that sends a store with its `schedules` loaded sends an online shop's as
     * allDaySchedule(), so no client reads it as closed for missing or edited rows.
     */
    public function relationsToArray(): array
    {
        $relations = parent::relationsToArray();

        if (array_key_exists('schedules', $relations) && $this->isAlwaysOpen()) {
            $relations['schedules'] = self::allDaySchedule((int) $this->id);
        }

        return $relations;
    }

    /** alwaysOpenModuleIds() as SQL, for the raw open checks. The ids are integers. */
    public static function alwaysOpenSql(): string
    {
        return '`stores`.`module_id` IN ('.(implode(',', self::alwaysOpenModuleIds()) ?: '0').')';
    }

    public function scopeWithOpen($query, $longitude, $latitude): void
    {
        $longitude = (float) $longitude;
        $latitude = (float) $latitude;

        $query->selectRaw('*, IF(((select count(*) from `store_schedule` where `stores`.`id` = `store_schedule`.`store_id` and `store_schedule`.`day` = '.now()->dayOfWeek.' and `store_schedule`.`opening_time` < "'.now()->format('H:i:s').'" and `store_schedule`.`closing_time` >"'.now()->format('H:i:s').'") > 0) OR '.self::alwaysOpenSql().', true, false) as open,ST_Distance_Sphere(point(longitude, latitude),point('.$longitude.', '.$latitude.')) as distance');
    }

    public function scopeWithOpenWithDeliveryTime($query, $longitude, $latitude): void
    {
        $longitude = (float) $longitude;
        $latitude = (float) $latitude;

        $query->selectRaw('*, IF(((select count(*) from `store_schedule` where `stores`.`id` = `store_schedule`.`store_id` and `store_schedule`.`day` = '.now()->dayOfWeek.' and `store_schedule`.`opening_time` < "'.now()->format('H:i:s').'" and `store_schedule`.`closing_time` >"'.now()->format('H:i:s').'") > 0) OR '.self::alwaysOpenSql().', true, false) as open,ST_Distance_Sphere(point(longitude, latitude),point('.$longitude.', '.$latitude.')) as distance, CASE WHEN delivery_time IS NULL THEN 9999  WHEN delivery_time LIKE  "%hours%" THEN CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(delivery_time, "-", 1), " ", 1) AS UNSIGNED) * 60 WHEN delivery_time LIKE "%min%" OR delivery_time LIKE "%minute%" THEN CAST(SUBSTRING_INDEX(delivery_time, "-", 1) AS UNSIGNED) ELSE 9999 END AS min_delivery_time');
    }

    public function scopeOpenNow($query): void
    {
        $query->where(fn ($open) => $open->whereRaw(self::alwaysOpenSql())->orWhereExists(function ($schedule) {
            $schedule->selectRaw('1')
                ->from('store_schedule')
                ->whereColumn('store_schedule.store_id', 'stores.id')
                ->where('store_schedule.day', now()->dayOfWeek)
                ->where('store_schedule.opening_time', '<', now()->format('H:i:s'))
                ->where('store_schedule.closing_time', '>', now()->format('H:i:s'));
        }));
    }

    public function scopeWeekday($query): mixed
    {
        return $query->where('off_day', 'not like', '%'.now()->dayOfWeek.'%');
    }

    public function scopeWithAdExists($query): mixed
    {
        return $query->withExists('advertisements');
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new ZoneScope);

        // Everything the store owns goes with it. The four delete paths -- vendor panel, admin
        // Store Management, and the Rental and Service provider pages -- each cleaned a slightly
        // different five things, and the rest survived pointing at a row that no longer existed.
        // `deleting`, not `deleted`: the content goes first, so a failure leaves the store and its
        // content both intact and re-running the delete finishes the job. StoreDeletionService
        // carries the delete/keep list and the reason for every line of it.
        static::deleting(fn (Store $store) => app(StoreDeletionService::class)->purge($store));

        static::deleted(fn (Store $store) => PharmacyStoreItem::withoutGlobalScopes()->where('store_id', $store->id)->delete());

        static::retrieved(function () {
            static $checkedDate = null;

            $today = date('Y-m-d');
            if ($checkedDate === $today) {
                return;
            }
            $checkedDate = $today;

            try {
                (new class { use StoreSubscriptionValidityTrait; })->expireDueStoreSubscriptions();
            } catch (\Throwable $e) {
                info('store_subscription_validity_sweep: '.$e->getMessage());
            }
        });

    }

    public function scopeType($query, $type): mixed
    {
        if ($type == 'veg') {
            return $query->where('veg', true);
        } elseif ($type == 'non_veg') {
            return $query->where('non_veg', true);
        }

        return $query;

    }

    public function scopeHalal($query, $type): mixed
    {
        if ($type == 1) {
            return $query->whereHas('storeConfig', function ($query) {
                $query->where('halal_tag_status', 1);
            });
        }

        return $query;

    }

    public function scopeApplyFilters($query, array $filters)
    {
        return $query->when(isset($filters['filter_by']) && is_array($filters['filter_by']), function ($q) use ($filters) {
            foreach ($filters['filter_by'] as $item) {
                $this->applyStoreFilterAction($q, $item);
            }
        });
    }

    public function scopeApplySorting($query, $sortBy)
    {
        return $query->when($sortBy && $sortBy !== 'default', function ($q) use ($sortBy) {
            $this->applySortValue($q, $sortBy);
        });
    }

    public function scopeApplyRating($query, $request)
    {
        if (!$request) {
            return $query;
        }

        $ratingPlus = $request->rating_plus ?? null;
        if ($ratingPlus && !is_array($ratingPlus)) {
            $ratingPlus = str_getcsv(trim($ratingPlus, "[]"), ',');
        }
        $ratingPlus = is_array($ratingPlus)
            ? array_values(array_filter(array_map('intval', $ratingPlus), fn ($v) => $v > 0))
            : [];

        return $query->when($request->rating == 1, function ($query) {
            return $query->withCount('reviews')->orderBy('reviews_count', 'desc');
        })
        ->when((!empty($ratingPlus) || $request->rating_count || $request->rating_1 == 1 || $request->rating_1_plus == 1 || $request->rating_2 == 1 || $request->rating_2_plus == 1 || $request->rating_3 == 1 || $request->rating_3_plus == 1 || $request->rating_4 == 1 || $request->rating_4_plus == 1 || $request->rating_5 == 1), function ($query) use ($request, $ratingPlus) {
            $query->withRatingAvg('avg_rating_all')
            ->when(!empty($ratingPlus), function ($query) use ($ratingPlus) {
                $query->whereRatingAvg('>=', min($ratingPlus));
            })
            ->when($request->rating_count, function ($query) use ($request) {
                $query->whereRatingAvg('>=', (float) $request->rating_count);
            })
            ->when(($request->rating_1 == 1 || $request->rating_1_plus == 1), function ($query) {
                $query->whereRatingAvg('>=', 1);
            })
            ->when(($request->rating_2 == 1 || $request->rating_2_plus == 1), function ($query) {
                $query->whereRatingAvg('>=', 2);
            })
            ->when(($request->rating_3 == 1 || $request->rating_3_plus == 1), function ($query) {
                $query->whereRatingAvg('>=', 3);
            })
            ->when(($request->rating_4 == 1 || $request->rating_4_plus == 1), function ($query) {
                $query->whereRatingAvg('>=', 4);
            })
            ->when($request->rating_3_plus == 1, function ($query) {
                $query->whereRatingAvg('>', 3);
            })
            ->when(($request->rating_4_plus == 1 && !($request->rating_5 == 1 || $request->rating_3_plus == 1) || ($request->rating_4_plus == 1 && $request->rating_5 == 1 && $request->rating_3_plus != 1)), function ($query) {
                $query->whereRatingAvg('>', 4);
            })
            ->when($request->rating_5 == 1 && !($request->rating_4_plus == 1 || $request->rating_3_plus == 1), function ($query) {
                $query->whereRatingAvg('>=', 5);
            });
        });
    }

    public function scopeApplyPriceRange($query, $request)
    {
        if (!$request) {
            return $query;
        }

        $price = $request->price ?? null;
        if (is_string($price)) {
            $price = str_replace(['[', ']'], '', $price);
            $price = explode(',', $price);
        }

        return $query->when(($price && count($price) == 2 && is_numeric($price[0]) && is_numeric($price[1])) || $request->min_price || $request->max_price, function ($query) use ($request) {
            $query->whereHas('items', function ($q) use ($request) {
                $q->applyPriceRange($request);
            });
        });
    }


    public function scopeApplyStoreFilter($query, array $filters)
    {
        $handlers = [
            'search' => 'searchFilter',
            'sort_by' => 'sortByFilter',
            'quick_action' => 'quickActionFilter',
            'price_min' => 'priceMinFilter',
            'price_max' => 'priceMaxFilter',
            'type' => 'typeFilter',
            'category_ids' => 'categoryIdsFilter',
            'rating' => 'ratingFilter',
        ];

        foreach ($handlers as $key => $scope) {
            if (! array_key_exists($key, $filters)) {
                continue;
            }

            $value = $filters[$key];
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $query->{$scope}($value);
        }

        return $query;
    }

    public function scopeSortByFilter($query, $value): void
    {
        $this->applySortValue($query, $value);
    }

    public function scopeQuickActionFilter($query, $value): void
    {
        foreach (static::normalizeFilterValues($value) as $action) {
            match ($action) {
                'offers' => $query->whereHas('discount', function ($q) {
                    $q->validate();
                }),
                'free_delivery' => $query->where('free_delivery', 1),
                'top_rated' => $query
                    ->withRatingAvg('top_rated_avg')
                    ->whereRatingAvg('>', 0)
                    ->reorder()
                    ->orderByDesc('top_rated_avg'),
                'nearby' => $query->reorder()->orderBy('distance', 'asc'),
                'verified_seller' => $query
                    ->whereHas('storeConfig', fn ($q) => $q->where('verified_seller', 1))
                    ->reorder()
                    ->orderBy('name', 'asc'),
                // stores.total_order rather than withCount('orders'), which counted the
                // orders table per candidate store and, alongside
                // applyStoreFilterAction('popular'), added orders_count twice -- failing the
                // request with "Duplicate column name orders_count".
                'popular' => $query
                    ->reorder()
                    ->orderByDesc('total_order'),
                'newly_joined' => $query->reorder()->latest(),
                default => null,
            };
        }
    }

    protected function applySortValue($query, $sortBy): void
    {
        $sortBy = self::normalizeSortValue($sortBy);

        match ($sortBy) {
            'fast_delivery' => $query->reorder()->orderBy('min_delivery_time'),
            'a_to_z' => $query->reorder()->orderBy('name', 'asc'),
            'z_to_a' => $query->reorder()->orderBy('name', 'desc'),
            'distance' => $query->reorder()->orderBy('distance'),
            'high_rated' => $query->withRatingAvg('avg_rating_all')->reorder()->orderBy('avg_rating_all', 'desc'),
            'price_low_to_high' => $query->withItemPriceAggregate('MIN', 'min_item_price')->reorder()->orderBy('min_item_price', 'asc'),
            'price_high_to_low' => $query->withItemPriceAggregate('MAX', 'max_item_price')->reorder()->orderBy('max_item_price', 'desc'),
            default => null,
        };
    }

    protected function applyStoreFilterAction($query, string $action): void
    {
        $action = $action === 'newly_joined' ? 'new_arrivals' : $action;

        match ($action) {
            'free_delivery' => $query->where('free_delivery', 1),
            'discounted' => $query->whereHas('discount', function ($q) {
                $q->validate();
            }),
            'popular' => $query->orderBy('total_order', 'desc'),
            'new_arrivals' => $query->latest(),
            'top_rated' => $query->withRatingAvg('avg_rating_all')->whereRatingAvg('>', 0)->orderBy('avg_rating_all', 'desc'),
            'veg' => $query->where('veg', 1),
            'non_veg' => $query->where('non_veg', 1),
            'currently_available' => $query->whereHas('schedules', function ($q) {
                $q->where('day', now()->dayOfWeek)
                    ->where('opening_time', '<', now()->format('H:i:s'))
                    ->where('closing_time', '>', now()->format('H:i:s'));
            }),
            'halal' => $query->whereHas('items', function ($q) {
                $q->where('is_halal', 1);
            }),
            'coupon' => $query->has('activeCoupons'),
            'currently_open' => $query->openNow(),
            'nearby' => $query->orderBy('distance'),
            'fast_delivery' => $query->orderBy('min_delivery_time'),
            'offers' => $query->whereHas('items', function ($q) {
                $q->Discounted();
            }),
            'verified_seller' => $query->whereHas('storeConfig', function ($q) {
                $q->where('verified_seller', 1);
            }),
            default => null,
        };
    }

    public function scopePriceMinFilter($query, $value): void
    {
        $query->whereHas('items', fn ($q) => $q->where('price', '>=', (float) $value));
    }

    public function scopePriceMaxFilter($query, $value): void
    {
        $query->whereHas('items', fn ($q) => $q->where('price', '<=', (float) $value));
    }

    public function scopeTypeFilter($query, $value): void
    {
        $module_type = config('module.current_module_data')['module_type'] ?? null;
        if (! $module_type) {
            return;
        }

        $halal_supported = (bool) config("module.{$module_type}.halal", false);
        $veg_supported = (bool) config("module.{$module_type}.veg_non_veg", false);

        if (! $halal_supported && ! $veg_supported) {
            return;
        }

        $allowed = array_filter(static::normalizeFilterValues($value), function ($t) use ($halal_supported, $veg_supported) {
            return ($t === 'halal' && $halal_supported)
                || (($t === 'veg' || $t === 'non_veg') && $veg_supported);
        });

        if (empty($allowed)) {
            return;
        }

        $query->where(function ($query) use ($allowed) {
            foreach ($allowed as $t) {
                match ($t) {
                    'halal' => $query->orWhereHas('storeConfig', fn ($q) => $q->where('halal_tag_status', 1)),
                    'veg' => $query->orWhere('veg', 1),
                    'non_veg' => $query->orWhere('non_veg', 1),
                    default => null,
                };
            }
        });
    }

    public function scopeCategoryIdsFilter($query, $value): void
    {
        $ids = array_filter(array_map('intval', static::normalizeFilterValues($value)));
        if (empty($ids)) {
            return;
        }

        $query->whereHas('items.category', function ($q) use ($ids) {
            $q->whereIn('id', $ids)->orWhereIn('parent_id', $ids);
        });
    }

    public function scopeRatingFilter($query, $value): void
    {
        $exact5 = self::ratingIsExact($value);
        $threshold = self::ratingThreshold($value);

        if ($threshold <= 0) {
            return;
        }

        $query->withRatingAvg('store_rating_avg')
            ->whereRatingAvg($exact5 ? '=' : '>=', $threshold);
    }

    public function scopeSearchFilter($query, $value): void
    {
        $term = trim(is_array($value)
            ? implode(' ', array_filter($value, fn ($v) => ! is_array($v) && $v !== null && $v !== ''))
            : (string) $value);
        if ($term === '') {
            return;
        }

        $relationships = [
            'translations' => 'value',
            'visibleItems' => 'name',
            'visibleItems.nutritions' => 'nutrition',
            'visibleItems.allergies' => 'allergy',
            'visibleItems.generic' => 'generic_name',
            'visibleItems.ecommerce_item_details.brand' => 'name',
            'visibleItems.pharmacy_item_details.common_condition' => 'name',
            'pharmacyStoreItems.item' => 'name',
            'pharmacyStoreItems.item.generic' => 'generic_name',
            'pharmacyStoreItems.item.pharmacy_item_details.common_condition' => 'name',
        ];

        $query->search(keywords: $term, relations: $relationships);
    }

    public function scopeWithRatingAvg($query, string $alias = 'avg_rating_all'): void
    {
        if (static::hasSelectAlias($query, $alias)) {
            return;
        }

        $query->selectRaw(static::ratingAvgSql().' as '.$query->getQuery()->getGrammar()->wrap($alias));
    }

    public function scopeWhereRatingAvg($query, string $operator, float $value): void
    {
        if (! in_array($operator, ['=', '>', '>='], true)) {
            throw new \InvalidArgumentException('Unsupported rating operator: '.$operator);
        }

        $query->whereRaw(static::ratingAvgSql().' '.$operator.' ?', [$value]);
    }

    protected static function ratingAvgSql(): string
    {
        $stars = fn (int $star) => "COALESCE(CAST(JSON_EXTRACT(stores.rating, '$.\"{$star}\"') AS UNSIGNED), 0)";
        $weighted = implode(' + ', array_map(fn ($star) => $star.' * '.$stars($star), range(1, 5)));
        $total = implode(' + ', array_map($stars, range(1, 5)));

        return "CASE WHEN JSON_VALID(stores.rating) THEN ({$weighted}) / NULLIF({$total}, 0) END";
    }

    protected static function hasSelectAlias($query, string $alias): bool
    {
        $base = $query->getQuery();
        $grammar = $base->getGrammar();
        $suffix = ' as '.$grammar->wrap($alias);

        foreach ($base->columns ?? [] as $column) {
            $sql = $column instanceof ExpressionContract ? $column->getValue($grammar) : $column;
            if (is_string($sql) && str_ends_with($sql, $suffix)) {
                return true;
            }
        }

        return false;
    }

    public function scopeWithItemPriceAggregate($query, string $aggregate, string $alias): void
    {
        if (static::hasSelectAlias($query, $alias)) {
            return;
        }

        $aggregate = strtoupper($aggregate) === 'MAX' ? 'MAX' : 'MIN';

        $query->selectSub(function ($q) use ($aggregate) {
            $q->selectRaw("{$aggregate}(price)")
                ->from('items')
                ->whereColumn('items.store_id', 'stores.id');
        }, $alias);
    }

    protected static function boot(): void
    {
        parent::boot();
        static::created(function ($store) {
            $store->slug = $store->generateSlug($store->name);
            $store->save();
        });
        static::saved(function ($model) {
            foreach (['logo', 'cover_photo', 'meta_image', 'tin_certificate_image'] as $key) {
                self::recordStorageDisk($model, $key, $key);
            }
        });
    }

    public function storeConfig(): HasOne
    {
        return $this->hasOne(StoreConfig::class);
    }

    public function getVerifiedSellerAttribute(): int
    {
        return Helpers::get_verified_seller_status($this, $this->storeConfig);
    }

    public function vehicle_identity(): HasManyThrough
    {
        return $this->hasManyThrough(VehicleIdentity::class, Vehicle::class, 'provider_id', 'vehicle_id', 'id', 'id');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'provider_id');
    }

    public function vehicleDriver(): HasMany
    {
        return $this->hasMany(VehicleDriver::class, 'provider_id');
    }

    public function scopeStoreModel($query, $type): mixed
    {
        if ($type == 'commission') {
            return $query->where('store_business_model', 'commission');
        } elseif ($type == 'subscribed') {
            return $query->where('store_business_model', 'subscription');
        } elseif ($type == 'unsubscribed') {
            return $query->where('store_business_model', 'unsubscribed');
        } elseif ($type == 'none') {
            return $query->where('store_business_model', 'none');
        }

        return $query;
    }

    public function orderTaxes(): MorphMany
    {
        return $this->morphMany(OrderTax::class, 'store');
    }
}
