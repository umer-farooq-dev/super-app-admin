<?php

namespace App\Models;

use App\Services\System\ModuleService;
use App\Listeners\Notifications\SendOrderStatusNotification;
use App\CentralLogics\Helpers;
use Carbon\Carbon;
use App\Scopes\ZoneScope;
use App\Traits\Model\DemoMaskableTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\Report\ReportFilterTrait;
use Modules\TaxModule\Entities\OrderTax;
use App\Traits\Model\HasStorageTrait;

class Order extends Model
{
    use HasFactory, ReportFilterTrait, DemoMaskableTrait, HasStorageTrait;

    protected $casts = [
        'order_amount' => 'float',
        'coupon_discount_amount' => 'float',
        'total_tax_amount' => 'float',
        'store_discount_amount' => 'float',
        'flash_admin_discount_amount' => 'float',
        'flash_store_discount_amount' => 'float',
        'delivery_address_id' => 'integer',
        'delivery_man_id' => 'integer',
        'delivery_charge' => 'float',
        'delivery_type_charge' => 'float',
        'surge_amount' => 'float',
        'additional_charge' => 'float',
        'original_delivery_charge' => 'float',
        'user_id' => 'integer',
        'zone_id' => 'integer',
        'scheduled' => 'integer',
        'store_id' => 'integer',
        'details_count' => 'integer',
        'module_id' => 'integer',
        'dm_vehicle_id' => 'integer',
        'processing_time' => 'integer',

        'delivery_duration' => 'integer',

        'eta_snapshot' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'extra_packaging_amount' => 'float',
        'receiver_details' => 'array',
        'dm_tips' => 'float',
        'distance' => 'float',
        'tax_percentage' => 'float',
        'prescription_order' => 'boolean',
        'cutlery' => 'boolean',
        'is_guest' => 'boolean',
        'ref_bonus_amount' => 'float',
        'bring_change_amount'=>'integer',
        'edited' => 'boolean',
        'adjusment' => 'float',
        'is_hidden' => 'boolean',
        'is_pos' => 'boolean',
        'is_self_delivery' => 'boolean',
        'parcel_category_id' => 'integer',
        'weight_id' => 'integer',
        'dimension_id' => 'integer',
    ];

    protected $appends = ['module_type','order_attachment_full_url','order_proof_full_url','distance_label'];

    public function getDistanceLabelAttribute(): ?string
    {
        $kilometres = (float) ($this->attributes['distance'] ?? 0);

        return $kilometres > 0 ? app(\App\Services\System\DistanceService::class)->format($kilometres) : null;
    }

    public ?array $eta = null;

    public const REPEAT_FINISHED_STATUSES = ['delivered', 'canceled', 'failed', 'refunded', 'refund_requested', 'refund_request_canceled'];

    public const REPEAT_REFUND_STATUSES = ['refund_requested', 'refunded', 'refund_request_canceled'];

    public static function repeatDisplayId(int $rootId, int $index): string
    {
        $label = '';

        for ($position = $index; $position >= 0; $position = intdiv($position, 26) - 1) {
            $label = chr(65 + $position % 26).$label;
        }

        return $rootId.'-'.$label;
    }

    public const REPEAT_DONE = ['delivered', 'refund_requested', 'refunded', 'refund_request_canceled', 'canceled', 'failed'];

    public function isRepeatOverdue(): bool
    {
        if (array_key_exists('repeat_overdue', $this->attributes)) {
            return (bool) $this->attributes['repeat_overdue'];
        }

        if ($this->repeat_type && ! $this->parent_order_id) {
            return static::withoutGlobalScopes()
                ->where('parent_order_id', $this->id)
                ->whereNotIn('order_status', self::REPEAT_DONE)
                ->where('schedule_at', '<', now())
                ->exists();
        }

        return (bool) $this->parent_order_id
            && $this->schedule_at
            && ! in_array($this->order_status, self::REPEAT_DONE, true)
            && Carbon::parse($this->schedule_at)->lt(now());
    }

    public const SERIES_SUM_COLUMNS = [
        'order_amount',
        'coupon_discount_amount',
        'store_discount_amount',
        'total_tax_amount',
        'delivery_charge',
        'original_delivery_charge',
        'delivery_type_charge',
        'dm_tips',
        'additional_charge',
        'extra_packaging_amount',
        'flash_admin_discount_amount',
        'flash_store_discount_amount',
        'ref_bonus_amount',
        'bogo_discount_amount',
    ];

    public const SERIES_PARENT_COLUMNS = [
        'pending',
        'accepted',
        'confirmed',
        'processing',
        'handover',
        'picked_up',
        'delivered',
        'canceled',
        'refund_requested',
        'refunded',
        'failed',
    ];

    public ?self $seriesParent = null;

    public array $seriesSummary = [];

    public function seriesRowFields(): array
    {
        $active = [
            'active_order_id' => (int) $this->id,
            'active_display_id' => $this->display_id,
            'active_order_status' => $this->order_status,
            'active_schedule_at' => $this->schedule_at,
        ];

        if (! $this->seriesParent) {
            return ['is_repeat_parent' => false, 'child_orders_count' => 0] + $active;
        }

        return [
            'id' => (int) $this->seriesParent->id,
            'display_id' => $this->seriesParent->display_id,
            'parent_order_id' => null,
            'is_repeat_parent' => true,
            'child_orders_count' => (int) $this->repeat_total_orders,
            'order_status' => $this->seriesParent->order_status,
            'schedule_at' => $this->seriesParent->schedule_at,
            'otp' => null,
        ] + $active;
    }

    public function scopeWithoutRepeatContainer($query)
    {
        return $query->where(fn ($orders) => $orders->whereNull('orders.repeat_type')->orWhereNotNull('orders.parent_order_id'));
    }

    public static function isRepeatContainerId(mixed $id): bool
    {
        return static::withoutGlobalScopes()->whereKey($id)->whereNotNull('repeat_type')->whereNull('parent_order_id')->exists();
    }

    public static function seriesOrderId(mixed $id): mixed
    {
        return static::isRepeatContainerId($id) ? (static::withoutGlobalScopes()->where('parent_order_id', $id)->seriesCurrent()->value('id') ?? $id) : $id;
    }

    public function syncRepeatContainerStatus(): void
    {
        $statuses = static::withoutGlobalScopes()->where('parent_order_id', $this->parent_order_id)->pluck('order_status');

        if ($statuses->contains(fn ($status) => ! in_array($status, self::REPEAT_FINISHED_STATUSES, true))) {
            return;
        }

        $status = $statuses->every(fn ($status) => in_array($status, ['canceled', 'failed'], true)) ? 'canceled' : 'delivered';
        $parent = static::withoutGlobalScopes()->with(['customer', 'store', 'module'])->find($this->parent_order_id);

        if (! $parent || $parent->order_status === $status) {
            return;
        }

        // A canceled series keeps why: its one push to the customer shows the reason.
        $changes = ['order_status' => $status] + ($status === 'canceled'
            ? ['canceled' => now(), 'canceled_by' => $this->canceled_by, 'cancellation_reason' => $this->cancellation_reason]
            : []);
        static::withoutGlobalScopes()->whereKey($parent->id)->update($changes);
        $parent->forceFill($changes);

        // Runs inside the child order's status update: a failed push must not undo that update.
        try {
            app(SendOrderStatusNotification::class)->repeatOrderStatusChanged($parent);
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    public function repeatRootId(): ?int
    {
        return $this->repeat_type ? (int) ($this->parent_order_id ?: $this->id) : null;
    }

    public function scopeSeriesCurrent($query)
    {
        return $query->whereRaw(self::seriesCurrentSql());
    }

    public static function seriesCurrentSql(): string
    {
        $finished = "'".implode("','", self::REPEAT_FINISHED_STATUSES)."'";

        return "(orders.repeat_type is null or orders.id = (select series.id from orders series where series.parent_order_id = orders.parent_order_id
                order by series.order_status in ({$finished}), series.order_status in ('canceled', 'failed'), if(series.order_status in ({$finished}), 0, unix_timestamp(series.schedule_at)), series.schedule_at desc limit 1))";
    }

    public function keptCouponDiscount(float $base): float
    {
        return round(min((float) $this->coupon_discount_amount, max(0, $base)), config('round_up_to_digit'));
    }

    public function scopeNotRepeatLocked($query)
    {
        $finished = "'".implode("','", ['delivered', 'canceled', 'failed', 'refunded'])."'";

        return $query->where(fn ($orders) => $orders->whereNull('orders.parent_order_id')->orWhereRaw(
            "not exists (select 1 from orders earlier where earlier.parent_order_id = orders.parent_order_id
                and earlier.schedule_at < orders.schedule_at and earlier.order_status not in ({$finished}) and earlier.delivered is null)
                and not exists (select 1 from orders parent where parent.id = orders.parent_order_id and parent.order_status = 'pending')"
        ));
    }

    public function repeatParentPending(): bool
    {
        return $this->parent_order_id && static::withoutGlobalScopes()->whereKey($this->parent_order_id)->value('order_status') === 'pending';
    }

    public function repeatLockMessage(): string
    {
        return $this->repeatParentPending()
            ? translate('messages.Accept the repeat order before updating its orders')
            : translate('messages.Complete or cancel the earlier order of this repeat series first');
    }

    public function hasOpenEarlierRepeat(): bool
    {
        if (! $this->parent_order_id) {
            return false;
        }

        if ($this->repeatParentPending()) {
            return true;
        }

        return $this->hasOpenEarlierSibling();
    }

    /**
     * Whether a status change to $target is held back by the repeat-series lock.
     *
     * Canceling an order that has not started yet is let through the "earlier order still open"
     * half of the lock: that half exists so a series is worked through in order, and dropping one
     * future delivery does not jump the queue -- the rest of the series is untouched. A series the
     * store has not accepted yet still blocks everything, cancel included, because accepting or
     * canceling it is a decision on the whole series.
     */
    public static function repeatLockApplies(string $current, ?string $target, bool $parentPending, bool $openEarlier): bool
    {
        if ($target === 'canceled' && $current === 'pending') {
            return $parentPending;
        }

        return $parentPending || $openEarlier;
    }

    public function repeatLockBlocks(?string $target): bool
    {
        if (! $this->parent_order_id) {
            return false;
        }

        return static::repeatLockApplies((string) $this->order_status, $target, $this->repeatParentPending(), $this->hasOpenEarlierSibling());
    }

    private function hasOpenEarlierSibling(): bool
    {
        return static::withoutGlobalScopes()
            ->where('parent_order_id', $this->parent_order_id)
            ->where('schedule_at', '<', $this->schedule_at)
            ->whereNotIn('order_status', ['delivered', 'canceled', 'failed', 'refunded'])
            ->whereNull('delivered')
            ->exists();
    }

    /**
     * Whether this order was self-delivery at placement time. Orders created before the
     * is_self_delivery column existed have it as null — for those, and only those, fall back
     * to the store's current setting rather than reporting a false "not self-delivery".
     */
    public function wasSelfDelivery(): bool
    {
        if (!is_null($this->is_self_delivery)) {
            return (bool) $this->is_self_delivery;
        }

        return (bool) ($this->store?->sub_self_delivery ?? false);
    }

    public function getOrderAttachmentFullUrlAttribute(){
        $images = [];
        $attachment = $this->order_attachment;

        $value = is_array($attachment)
            ? $attachment
            : ($attachment && is_string($attachment) && $this->isValidJson($attachment)
                ? json_decode($attachment, true)
                : []);

        if ($value) {
            foreach ($value as $item) {
                $item = is_array($item) ? $item : (is_object($item) && get_class($item) == 'stdClass' ? json_decode(json_encode($item), true) : ['img' => $item, 'storage' => 'public']);
                $images[] = Helpers::get_full_url('order', $item['img'], $item['storage'] ?? 'public');
            }
        }

        return $images;
    }

    public function getOrderProofFullUrlAttribute(){
        $images = [];
        $value = is_array($this->order_proof)
            ? $this->order_proof
            : ($this->order_proof && is_string($this->order_proof) && $this->isValidJson($this->order_proof)
                ? json_decode($this->order_proof, true)
                : []);
        if ($value){
            foreach ($value as $item){
                $item = is_array($item)?$item:(is_object($item) && get_class($item) == 'stdClass' ? json_decode(json_encode($item), true):['img' => $item, 'storage' => 'public']);
                $images[] = Helpers::get_full_url('order',$item['img'],$item['storage'] ?? 'public');
            }
        }

        return $images;
    }

    public function getDeliveryAddressAttribute($value)
    {
        if ($this->shouldMask()) {
            if (is_array($value)) {
                $address = $value;
            } elseif ($value instanceof \stdClass) {
                $address = (array) $value;
            } elseif (is_string($value)) {
                $address = json_decode($value, true);
            } else {
                $address = [];
            }

            if (!empty($address['contact_person_email'])) {
                $address['contact_person_email'] = $this->maskEmail($address['contact_person_email']);
            }

            if (!empty($address['contact_person_number'])) {
                $address['contact_person_number'] = $this->maskPhone($address['contact_person_number']);
            }
            return json_encode($address);
        }
        return $value;
    }

    public function getReceiverDetailsAttribute($value)
    {
        if (is_null($value)) {
            return null;
        }

        $address = is_array($value) ? $value : json_decode($value, true);
        if ($this->shouldMask()) {
            if (!empty($address['contact_person_email'])) {
                $address['contact_person_email'] = $this->maskEmail($address['contact_person_email']);
            }
            if (!empty($address['contact_person_number'])) {
                $address['contact_person_number'] = $this->maskPhone($address['contact_person_number']);
            }
        }

        return $address;
    }

    private function isValidJson($value)
    {
        json_decode($value);
        return (json_last_error() === JSON_ERROR_NONE);
    }

    public function setDeliveryChargeAttribute($value)
    {
        $this->attributes['delivery_charge'] = round($value, 3);
    }

    public function cashback_history()
    {
        return $this->hasOne(CashBackHistory::class, 'order_id');
    }
    public function orderProDiscount()
    {
        return $this->hasOne(OrderProDiscount::class, 'order_id');
    }
    public function parcelCancellation()
    {
        return $this->hasOne(ParcelCancellation::class, 'order_id');
    }

    public function offline_payments()
    {
        return $this->belongsTo(OfflinePayments::class,'id','order_id');
    }

    public function details()
    {
        return $this->hasMany(OrderDetail::class);
    }
    public function reviews()
    {
        return $this->hasMany(Review::class , 'order_id');
    }

    public function dmReviews()
    {
        return $this->hasMany(DMReview::class, 'order_id');
    }

    public function payments()
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function delivery_man()
    {
        return $this->belongsTo(DeliveryMan::class, 'delivery_man_id');
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function guest()
    {
        return $this->belongsTo(Guest::class, 'user_id','id');
    }

    public function coupon()
    {
        return $this->belongsTo(Coupon::class, 'coupon_code', 'code');
    }

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function zone()
    {
        return $this->belongsTo(Zone::class, 'zone_id');
    }

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function delivery_history()
    {
        return $this->hasMany(DeliveryHistory::class, 'order_id');
    }

    public function dm_last_location()
    {
        return $this->delivery_man?->last_location();
    }

    public function transaction()
    {
        return $this->hasOne(OrderTransaction::class);
    }

    public function parcel_category()
    {
        return $this->belongsTo(ParcelCategory::class);
    }

    /**
     * The weight band and the size class this parcel was charged by.
     *
     * Snake_case to match `parcel_category()` above — the three are read together everywhere and
     * a lone camelCase sibling would be the odd one out in every `with()` this codebase writes.
     *
     * Both are null on a non-parcel order, on a parcel placed before the tiers existed, and on one
     * whose (zone, module) does not price by that tier. Every reader has to handle that.
     */
    public function weight()
    {
        return $this->belongsTo(Weight::class);
    }

    public function dimension()
    {
        return $this->belongsTo(Dimension::class);
    }

    public function refund()
    {
        return $this->hasOne(Refund::class, 'order_id');
    }
    public function OrderReference()
    {
        return $this->hasOne(OrderReference::class, 'order_id');
    }

    public function getModuleTypeAttribute()
    {
        if (! $this->relationLoaded('module')) {
            $this->setRelation('module', app(ModuleService::class)->cachedById($this->module_id));
        }

        return $this->module ? $this->module->module_type : null;
    }

    public function getIsEditableAttribute(): bool
    {
        $campaignOrder = !empty(optional($this->details->first())->item_campaign_id);

        return in_array($this->order_status, ['pending'])
            && $this->order_type != 'pos'
            && isset($this->store)
            && !$campaignOrder
            && $this->prescription_order == 0
            && $this->payments->count() == 0
            && $this->ref_bonus_amount == 0
            && $this->flash_admin_discount_amount == 0
            && $this->payment_method == 'cash_on_delivery'
            && ! $this->hasOpenEarlierRepeat();
    }

    public function getCanReorderAttribute(): bool
    {
        $details = collect($this->details);
        $campaignOrder = $details->contains(fn ($detail) => !empty($detail->item_campaign_id));

        // A BOGO bundle or a Bundle package is assembled at checkout from an offer that may since
        // have been edited, ended or withdrawn -- there is no line here to drop back into a cart,
        // so an order holding one cannot be reordered.
        //
        // contains(), not every(): this asked whether EVERY line was part of a bundle, so an order
        // with a bundle alongside an ordinary item reordered happily and silently lost the bundle
        // half. And bundle_group_id was never looked at, so Bundle packages were never caught at
        // all -- only all-BOGO orders were.
        $hasPromotionGroup = $details->contains(
            fn ($detail) => !empty($detail->bogo_group_id) || !empty($detail->bundle_group_id)
        );

        return $this->order_type != 'parcel'
            && !$this->repeat_type
            // A prescription order that only carries the uploaded prescription has nothing to put
            // back in a cart; one built from an accepted pharmacy offer has real medicine lines.
            && ($this->prescription_order == 0 || $details->isNotEmpty())
            && $this->flash_admin_discount_amount == 0
            && $this->flash_store_discount_amount == 0
            && !$campaignOrder
            && !$hasPromotionGroup;
    }

    public function getIsBogoAttribute(): bool
    {
        return collect($this->details)->contains(fn ($detail) => !empty($detail->bogo_group_id));
    }

    public function getIsHappyHourAttribute(): bool
    {
        return ! is_null($this->happy_hour_id);
    }

    /**
     * Whether the vendor's own standing store discount (as opposed to a happy hour, a bundle, or
     * a BOGO offer) is what produced store_discount_amount -- see
     * StoreDiscountResolver::bearerFor(): a happy hour always resolves to 'vendor', so this is
     * false whenever getIsHappyHourAttribute() is true, even though both share the same column.
     */
    public function getIsStoreDiscountAttribute(): bool
    {
        return $this->discount_on_product_by === 'admin' && $this->store_discount_amount > 0;
    }

    public function scopeAccepteByDeliveryman($query)
    {
        return $query->where('order_status', 'accepted');
    }

    public function scopePreparing($query)
    {
        return $query->whereIn('order_status', ['confirmed', 'processing', 'handover']);
    }

    public function scopeModule($query, $module_id)
    {
        return $query->where('module_id', $module_id);
    }

    public function scopeOngoing($query)
    {
        return $query->whereIn('order_status', ['accepted', 'confirmed', 'processing', 'handover', 'picked_up']);
    }

    public function scopeItemOnTheWay($query)
    {
        return $query->where('order_status', 'picked_up');
    }

    public function scopePending($query)
    {
        return $query->where('order_status', 'pending');
    }

    public function scopeFailed($query)
    {
        return $query->where('order_status', 'failed')->whereDoesntHave('offline_payments');
    }

    public function scopeCanceled($query)
    {
        return $query->where('order_status', 'canceled');
    }

    public function scopeDelivered($query)
    {
        return $query->where('order_status', 'delivered');
    }

    public function scopeNotRefunded($query)
    {
        return $query->where(function ($query) {
            $query->whereNotIn('order_status', ['refunded']);
        });
    }

    public function scopeRefunded($query)
    {
        return $query->where('order_status', 'refunded');
    }
    public function scopeRefund_requested($query)
    {
        return $query->where('order_status', 'refund_requested');
    }

    public function scopeRefund_request_canceled($query)
    {
        return $query->where('order_status', 'refund_request_canceled');
    }

    public function scopeSearchingForDeliveryman($query)
    {
        return $query->whereNull('delivery_man_id')->whereIn('order_type', ['delivery', 'parcel'])->whereNotIn('order_status', ['delivered', 'failed', 'canceled', 'refund_requested', 'refund_request_canceled', 'refunded']);
    }

    public function scopeDelivery($query)
    {
        return $query->where('order_type', '=', 'delivery');
    }

    public function scopeScheduled($query)
    {
        return $query->whereRaw('created_at <> schedule_at')->where('scheduled', '1');
    }

    public function scopeOrderScheduledIn($query, $interval)
    {
        return $query->where(function ($query) use ($interval) {
            $query->whereRaw('created_at <> schedule_at')->where(function ($q) use ($interval) {
                $q->whereBetween('schedule_at', [Carbon::now()->toDateTimeString(), Carbon::now()->addMinutes($interval)->toDateTimeString()]);
            })->orWhere('schedule_at', '<', Carbon::now()->toDateTimeString());
        })->orWhereRaw('created_at = schedule_at');
    }

    public function scopeStoreOrder($query)
    {
        return $query->whereIn('order_type', ['take_away', 'delivery']);
    }

    public function scopeDmOrder($query)
    {
        return $query->whereIn('order_type', ['parcel', 'delivery']);
    }

    public function scopeParcelOrder($query)
    {
        return $query->where('order_type', 'parcel');
    }

    public function scopePos($query)
    {
        return $query->where('order_type', '=', 'pos');
    }

    public function scopeNotpos($query)
    {
        return $query->where('order_type', '<>', 'pos');
    }

    public function scopeNotHiddenForCustomer($query)
    {
        return $query->where($this->getTable() . '.is_hidden', 0);
    }

    public function scopeNotDigitalOrder($query)
    {
        return $query->where(function ($q){
            $q->whereNotIn('payment_method', ['digital_payment','offline_payment'])->orwhereNot('order_status' , 'pending');
        });
    }

    public function getCreatedAtAttribute($value)
    {
        return date('Y-m-d H:i:s', strtotime($value));
    }

    protected static function booted()
    {
        static::addGlobalScope(new ZoneScope);
        static::addGlobalScope('repeat_container', fn ($query) => $query->withoutRepeatContainer());

        static::saved(function ($order) {
            if ($order->parent_order_id && $order->wasChanged('order_status')) {
                $order->syncRepeatContainerStatus();
            }
        });

        static::creating(function ($order) {
            // Parcel is admitted alongside delivery here too — EtaService::forOrder() and
            // snapshotFor() both resolve Parcel's own timings (see EtaService::effectiveTimings()),
            // so refusing it here would leave every Parcel order without a frozen snapshot while
            // Delivery orders get one, and an admin editing (or deactivating) the ETA configuration
            // later would move a Parcel order's estimate — or blank it — when it should hold still.
            if ($order->eta_snapshot !== null || ! in_array($order->order_type, ['delivery', 'parcel'], true)) {
                return;
            }

            try {
                $order->eta_snapshot = app(\App\Services\Order\EtaService::class)->snapshotFor($order);
            } catch (\Throwable $e) {
                info(['eta_snapshot_failed' => $e->getMessage()]);
            }
        });
    }
    protected static function boot()
    {
        parent::boot();
    }
    public function orderTaxes()
    {
        return $this->morphMany(OrderTax::class, 'order');
    }

    public function orderEditLogs()
    {
        return $this->hasMany(OrderEditLog::class, 'order_id')->latest();
    }
}
