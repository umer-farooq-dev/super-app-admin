<?php

namespace App\Services\DeliveryMan;

use App\Events\Account\DeliveryManStatusChanged;
use App\Events\Account\DeliveryManReferralCodeUsed;
use App\CentralLogics\Helpers;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\Store;
use App\Traits\Auth\SetsHashedPasswordTrait;
use App\Traits\System\UploadsImageCollectionTrait;
use App\Services\BaseService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderTransactionService;
use App\Services\Parcel\ParcelCancellationService;
use App\Services\System\DataSettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\RideShare\Services\User\UserLevelService;
use App\Services\System\BusinessSettingService;
use App\Support\Storage\FileStorage;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RiderDetail;
use App\Models\DeliverymanLoyaltyPointHistory;
use App\Models\DeliverymanReferralHistory;
use App\Models\DisbursementDetails;
use App\Models\WithdrawRequest;
use App\Models\DeliveryManWallet;
use App\Scopes\ZoneScope;

class DeliveryManService extends BaseService
{
    use UploadsImageCollectionTrait;
    use SetsHashedPasswordTrait;

    private const ONGOING_STATUSES = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'];

    private const IMAGE_DIR = 'delivery-man/';

    public function contactKey(mixed $deliveryMan): array
    {
        return filled($deliveryMan->email)
            ? ['email' => $deliveryMan->email]
            : ['phone' => $deliveryMan->phone];
    }

    public function findFcmToken(mixed $id): mixed
    {
        return $this->findBasic($id)?->fcm_token;
    }

    public function rideShareMetrics(mixed $deliveryMan, array $metrics): array
    {
        $trips = $deliveryMan->driverTrips->where('payment_status', 'paid');
        $tips = $trips->sum('tips');
        $totalEarning = $trips->sum('paid_fare');
        $totalCommission = 0;

        foreach ($trips as $trip) {
            $totalCommission += $trip?->admin_commission ?? 0;
        }

        return [
            'trip_income' => $totalEarning - $totalCommission - $tips,
            'total_trip_commission' => $totalCommission,
            'total_trip_earning' => $totalEarning,
            'total_trip_tips' => $tips,
            'paid_amount' => 0,
            'level_up_reward_amount' => 0,
            'total_income' => ($totalEarning - $totalCommission - $tips) + $metrics['total_delivery_income'],
            'total_tips' => $tips + $metrics['total_delivery_tips'],
            'ride_count' => (int) $deliveryMan->driverTrips->count(),
            'todays_ride_count' => (int) $deliveryMan->todays_rides->count(),
            'this_week_ride_count' => (int) $deliveryMan->this_week_rides->count(),
            'todays_earning' => $metrics['todays_earning'] + $this->rideEarning($deliveryMan->todays_rides),
            'this_week_earning' => $metrics['this_week_earning'] + $this->rideEarning($deliveryMan->this_week_rides),
            'this_month_earning' => $metrics['this_month_earning'] + $this->rideEarning($deliveryMan->this_month_rides),
        ];
    }

    public function getAddData(array $input): array
    {
        if (array_key_exists('image', $input)) {
            $imageName = FileStorage::upload('delivery-man/', ($input['image'] ?? null));
        } else {
            $imageName = 'def.png';
        }

        $identityImageNames = [];
        if (! empty(($input['identity_image'] ?? null))) {
            foreach (($input['identity_image'] ?? null) as $img) {
                $identityImage = FileStorage::upload('delivery-man/', $img);
                array_push($identityImageNames, ['img' => $identityImage, 'storage' => FileStorage::getDisk()]);
            }
            $identityImage = json_encode($identityImageNames);
        } else {
            $identityImage = json_encode([]);
        }

        if (($input['referral_code'] ?? null)) {
            $referal_user = DeliveryMan::where('ref_code', ($input['referral_code'] ?? null))->first();

            if ($referal_user) {
                DeliveryManReferralCodeUsed::dispatch($referal_user);
            }
        }

        $data = [
            'f_name' => ($input['f_name'] ?? null),
            'l_name' => ($input['l_name'] ?? null),
            'email' => ($input['email'] ?? null),
            'phone' => ($input['phone'] ?? null),
            'identity_number' => ($input['identity_number'] ?? null),
            'identity_type' => ($input['identity_type'] ?? null),
            'vehicle_id' => ($input['vehicle_id'] ?? null),
            'zone_id' => ($input['zone_id'] ?? null),
            'identity_image' => $identityImage,
            'image' => $imageName,
            'active' => 0,
            'earning' => ($input['earning'] ?? null),
            'password' => bcrypt(($input['password'] ?? null)),
            'ref_by' => ($input['earning'] ?? null) ? $referal_user?->id ?? null : null,
            'ref_code' => Helpers::generate_referer_code('deliveryman'),
            'is_delivery' => in_array('delivery', ($input['serve_for'] ?? null) ?? []) ? 1 : 0,
            'is_ride' => in_array('ride', ($input['serve_for'] ?? null) ?? []) ? 1 : 0,
        ];

        return $data;
    }

    public function getUpdateData(array $input, object $deliveryMan): array
    {
        if (array_key_exists('image', $input)) {
            $imageName = FileStorage::update('delivery-man/', $deliveryMan->image, ($input['image'] ?? null));
        } else {
            $imageName = $deliveryMan['image'];
        }

        $currentImages = json_decode($deliveryMan['identity_image'], true) ?? [];

        if (array_key_exists('delete_identity_image', $input)) {
            foreach (($input['delete_identity_image'] ?? null) as $delImg) {
                foreach ($currentImages as $key => $imgData) {
                    $imgName = is_array($imgData) ? $imgData['img'] : $imgData;
                    if ($imgName === $delImg) {
                        FileStorage::delete('delivery-man/', $imgData);
                        unset($currentImages[$key]);
                    }
                }
            }
            $currentImages = array_values($currentImages);
        }

        if (array_key_exists('identity_image', $input)) {
            foreach (($input['identity_image'] ?? null) as $img) {
                $identityImage = FileStorage::upload('delivery-man/', $img);
                array_push($currentImages, ['img' => $identityImage, 'storage' => FileStorage::getDisk()]);
            }
        }

        $identityImage = json_encode($currentImages);

        return [
            'f_name' => ($input['f_name'] ?? null),
            'l_name' => ($input['l_name'] ?? null),
            'email' => ($input['email'] ?? null),
            'phone' => ($input['phone'] ?? null),
            'identity_number' => ($input['identity_number'] ?? null),
            'vehicle_id' => ($input['vehicle_id'] ?? null),
            'identity_type' => ($input['identity_type'] ?? null),
            'zone_id' => ($input['zone_id'] ?? null),
            'identity_image' => $identityImage,
            'image' => $imageName,
            'earning' => ($input['earning'] ?? null),
            'password' => strlen(($input['password'] ?? null)) > 1 ? bcrypt(($input['password'] ?? null)) : $deliveryMan['password'],
            'application_status' => in_array($deliveryMan['application_status'], ['pending', 'denied']) ? 'approved' : $deliveryMan['application_status'],
            'status' => in_array($deliveryMan['application_status'], ['pending', 'denied']) ? 1 : $deliveryMan['status'],
            'is_delivery' => in_array('delivery', ($input['serve_for'] ?? null) ?? []) ? 1 : 0,
            'is_ride' => in_array('ride', ($input['serve_for'] ?? null) ?? []) ? 1 : 0,
        ];
    }

    public function loadProfileRelations(DeliveryMan $deliveryMan): DeliveryMan
    {
        $deliveryMan->loadMissing(['storage', 'rating', 'userinfo.storage', 'wallet']);
        $deliveryMan->loadCount(['orders', 'todaysorders', 'this_week_orders']);

        return $deliveryMan;
    }

    public function profileMetrics(DeliveryMan $deliveryMan): array
    {
        $wallet = $deliveryMan->wallet;
        $earnings = $this->earningTotals($deliveryMan->id);
        $returnFees = $this->parcelReturnFeeTotals($deliveryMan->id);

        $balance = $wallet ? $wallet->total_earning - ($wallet->total_withdrawn + $wallet->pending_withdraw) : 0;
        $collectedCash = $wallet?->collected_cash;
        $payableBalance = (float) ($collectedCash ?? 0);
        $withdrawAble = (float) ($balance - $collectedCash > 0 ? abs($balance - $collectedCash) : 0);
        $overFlowBalance = $balance - $collectedCash;
        $walletEarning = round($wallet?->total_earning - ($wallet?->total_withdrawn + $wallet?->pending_withdraw), 8);

        $metrics = $this->ratingMetrics($deliveryMan) + [
            'order_count' => (int) $deliveryMan->orders_count,
            'todays_order_count' => (int) $deliveryMan->todaysorders_count,
            'this_week_order_count' => (int) $deliveryMan->this_week_orders_count,
            'member_since_days' => (int) $deliveryMan->created_at->diffInDays(),
            'referal_earning' => (float) $deliveryMan->referalHistory()->sum('amount'),
            'todays_earning' => (float) ($earnings['today_charge'] + $earnings['today_tips'] + $returnFees['today']),
            'this_week_earning' => (float) ($earnings['week_charge'] + $earnings['week_tips'] + $returnFees['week']),
            'this_month_earning' => (float) ($earnings['month_charge'] + $earnings['month_tips']) + $returnFees['month'],
            'cash_in_hands' => $collectedCash ?? 0,
            'balance' => $balance,
            'total_withdrawn' => (float) ($wallet?->total_withdrawn ?? 0),
            'total_earning' => (float) ($wallet?->total_earning ?? 0),
            'pending_withdraw' => (float) ($wallet?->pending_withdraw ?? 0),
            'withdraw_able_balance' => $withdrawAble,
            'Payable_Balance' => $payableBalance,
            'total_delivery_income' => (float) $earnings['total_charge'],
            'total_delivery_tips' => (float) $earnings['total_tips'],
            'adjust_able' => $this->isAdjustable($wallet, $overFlowBalance, $balance, $walletEarning),
            'show_pay_now_button' => false,
            'show_withdraw_button' => $withdrawAble > $payableBalance,
        ];

        $metrics += $this->cashOverflowFlags($overFlowBalance, $collectedCash);
        $metrics += $this->dynamicBalance($balance, $walletEarning, $wallet?->balance, $collectedCash);

        if ($this->minimumPayableAmount() <= $collectedCash
            && app(BusinessSettingService::class)->value('digital_payment')['status'] == 1
            && $payableBalance > $withdrawAble) {
            $metrics['show_pay_now_button'] = true;
        }

        return $metrics;
    }

    public function updateProfile(DeliveryMan $deliveryMan, array $data): bool
    {
        $imageName = isset($data['image'])
            ? FileStorage::update(self::IMAGE_DIR, $deliveryMan->image, $data['image'])
            : $deliveryMan->image;

        $deliveryMan->vehicle_id = $data['vehicle_id'] ?? $deliveryMan->vehicle_id ?? null;
        $deliveryMan->f_name = $data['f_name'];
        $deliveryMan->l_name = $data['l_name'];
        $deliveryMan->email = $data['email'];
        $deliveryMan->image = $imageName;
        $deliveryMan->password = strlen((string) ($data['password'] ?? '')) > 5 ? bcrypt($data['password']) : $deliveryMan->password;
        $deliveryMan->updated_at = now();
        $deliveryMan->save();

        if ($userInfo = $deliveryMan->userinfo) {
            $userInfo->f_name = $data['f_name'];
            $userInfo->l_name = $data['l_name'];
            $userInfo->email = $data['email'];
            $userInfo->image = $imageName;
            $userInfo->save();
        }

        return true;
    }

    public function toggleActive(DeliveryMan $deliveryMan): bool
    {
        $deliveryMan->active = $deliveryMan->active ? 0 : 1;

        return $deliveryMan->save();
    }

    public function updateFcmToken(mixed $deliveryManId, mixed $fcmToken): bool
    {
        return (bool) DeliveryMan::where('id', $deliveryManId)->update(['fcm_token' => $fcmToken]);
    }

    public function ongoingOrderCount(mixed $deliveryManId): int
    {
        return app(OrderService::class)->countByStatuses(['delivery_man_id' => $deliveryManId], self::ONGOING_STATUSES);
    }

    public function removeAccount(DeliveryMan $deliveryMan): void
    {
        FileStorage::delete(self::IMAGE_DIR, $deliveryMan['image']);

        foreach ($this->decodeIdentityImages($deliveryMan['identity_image']) as $image) {
            FileStorage::delete(self::IMAGE_DIR, $image);
        }

        $deliveryMan->userinfo?->delete();
        $deliveryMan->delete();
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storeScopedQuery($filters)
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function searchList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $terms = explode(' ', $filters['search'] ?? '');

        return $this->ownedQuery($filters)->with(['storage', 'zone:id,name'])
            ->where(function ($query) use ($terms) {
                foreach ($terms as $term) {
                    $query->orWhere('f_name', 'like', "%{$term}%")
                        ->orWhere('l_name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('identity_number', 'like', "%{$term}%");
                }
            })
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function findWithoutReviews(mixed $id): ?DeliveryMan
    {
        return $this->findBasic($id);
    }

    public function find(mixed $id, array $filters = []): ?DeliveryMan
    {
        return $this->storeScopedQuery($filters)->with(['reviews.customer.storage'])->find($id);
    }

    public function login(array $credentials): ?object
    {
        return auth('delivery_men')->attempt($credentials) ? auth('delivery_men')->user() : null;
    }

    public function findByPhoneAndType(mixed $phone, string $type): ?DeliveryMan
    {
        return $this->byPhoneQuery($phone)->where($type, 1)->first();
    }

    public function issueAuthToken(DeliveryMan $deliveryMan): string
    {
        $token = Str::random(120);
        $deliveryMan->auth_token = $token;
        $deliveryMan->save();

        return $token;
    }

    public function notificationTopics(DeliveryMan $deliveryMan, string $type): array
    {
        $zone = $deliveryMan->zone;

        if ($type == 'is_delivery') {
            $topic = DeliveryMan::vendorTopic($deliveryMan->vendor_id, $deliveryMan->zone_id);

            if (! $zone) {
                return ['topic' => $topic, 'zone_topic' => ''];
            }

            return [
                'topic' => $deliveryMan->vehicle_id
                    ? 'delivery_man_'.$zone->id.'_'.$deliveryMan->vehicle_id
                    : ($deliveryMan->type == 'zone_wise' ? $zone->deliveryman_wise_topic : $topic),
                'zone_topic' => $deliveryMan->type == 'zone_wise' ? $zone->deliveryman_wise_topic.'_push' : '',
            ];
        }

        if (! $zone) {
            return ['topic' => 'admin', 'zone_topic' => ''];
        }

        return [
            'topic' => $deliveryMan->vehicle_id ? 'rider_'.$zone->id.'_'.$deliveryMan->vehicle_id : 'admin',
            'zone_topic' => $deliveryMan->type == 'zone_wise' ? 'zone_'.$zone->id.'_rider' : '',
        ];
    }

    public function createFromRegistration(array $data, array $identityFiles, mixed $imageFile): DeliveryMan
    {
        return DB::transaction(function () use ($data, $identityFiles, $imageFile) {
            return $this->persistRegistration($data, $identityFiles, $imageFile);
        });
    }

    public function findByPhone(mixed $phone): ?DeliveryMan
    {
        return $this->byPhoneQuery($phone)->first();
    }

    /**
     * The vendor's approved stores whose orders their own delivery men carry (decision #33).
     * Couriers are not assigned to these: each one takes the orders of every store here that
     * sits in their zone. Parcel and ride-share have no stores and never reach this (F6).
     */
    public function eligibleStores(mixed $vendorId): Collection
    {
        return Store::withoutGlobalScopes()
            ->where('vendor_id', $vendorId)
            ->runsOwnDelivery()
            ->approved()
            ->get(['id', 'name', 'zone_id']);
    }

    /**
     * Does any of the vendor's stores show reviews -- the package's flag for a subscription store,
     * as Store::review_permission reads it. A courier's profile is the vendor's, not one store's.
     */
    public function vendorShowsReviews(mixed $vendorId): bool
    {
        return Store::withoutGlobalScopes()
            ->where('vendor_id', $vendorId)
            ->where(fn ($flag) => $flag
                ->where(fn ($own) => $own->where('store_business_model', '!=', 'subscription')->where('reviews_section', 1))
                ->orWhere(fn ($subscribed) => $subscribed->where('store_business_model', 'subscription')
                    ->whereHas('store_sub', fn ($package) => $package->where('review', 1))))
            ->exists();
    }

    public function create(array $data): DeliveryMan
    {
        $deliveryMan = new DeliveryMan;
        $deliveryMan->fill($this->writablePayload($data) + [
            'vendor_id' => $data['vendor_id'] ?? null,
            'active' => 0,
            'earning' => 0,
            'type' => 'restaurant_wise',
            'image' => isset($data['image']) ? FileStorage::upload(self::IMAGE_DIR, $data['image']) : 'def.png',
            'identity_image' => json_encode($this->uploadImageCollection($data['identity_image'] ?? [], self::IMAGE_DIR)),
            'password' => bcrypt($data['password']),
        ]);
        $deliveryMan->save();

        return $deliveryMan;
    }

    public function update(mixed $id, array $data, array $filters = []): ?DeliveryMan
    {
        $deliveryMan = $this->ownedQuery($filters)->find($id);

        if (! $deliveryMan) {
            return null;
        }

        $deliveryMan->fill($this->writablePayload($data) + [
            'image' => isset($data['image'])
                ? FileStorage::update(self::IMAGE_DIR, $deliveryMan->image, $data['image'])
                : $deliveryMan->image,
            'identity_image' => $this->replaceIdentityImages($deliveryMan, $data),
            'password' => strlen((string) ($data['password'] ?? '')) > 1 ? bcrypt($data['password']) : $deliveryMan->password,
        ]);

        $deliveryMan->save();

        return $deliveryMan;
    }

    public function updateStatus(mixed $id, mixed $status, array $filters = []): ?DeliveryMan
    {
        $deliveryMan = $this->ownedQuery($filters)->find($id);

        if (! $deliveryMan) {
            return null;
        }

        $deliveryMan->status = $status;

        if (! $status) {
            $deliveryMan->auth_token = null;
        }

        $deliveryMan->save();
        DeliveryManStatusChanged::dispatch($deliveryMan, active: (bool) $status);

        return $deliveryMan;
    }

    public function delete(mixed $id, array $filters = []): bool
    {
        $deliveryMan = $this->ownedQuery($filters)->find($id);

        if (! $deliveryMan) {
            return false;
        }

        FileStorage::delete(self::IMAGE_DIR, $deliveryMan['image']);

        foreach ($this->decodeIdentityImages($deliveryMan['identity_image']) as $image) {
            FileStorage::delete(self::IMAGE_DIR, $image);
        }

        return (bool) $deliveryMan->delete();
    }

    /**
     * The panel's delivery-man list.
     *
     * Not `getList()`: that one eager-loads what the API resource needs and counts only *delivered*
     * orders, while this screen shows the vehicle and the total order count. Same store scoping.
     */
    public function getPanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->panelListQuery($filters)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * Every row behind the panel's list, for its export (Vendor-48).
     *
     * `zone` and `vehicle` on top of the list's relations: the export sheet prints both, and
     * without them it would query per row.
     */
    public function getPanelExportRows(array $filters = []): Collection
    {
        return $this->panelListQuery($filters)->with(['zone:id,name'])->get();
    }

    /** The list and its export, scoped and searched the same way. */
    private function panelListQuery(array $filters = []): Builder
    {
        $terms = explode(' ', (string) ($filters['search'] ?? ''));

        return DeliveryMan::withStorage()
            ->with(['rating', 'vehicle.storage'])
            ->withCount('orders')
            ->forVendor($filters['vendor_id'] ?? null)
            ->when($filters['search'] ?? null, fn ($query) => $query->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere('f_name', 'like', "%{$term}%")
                        ->orWhere('l_name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('identity_number', 'like', "%{$term}%");
                }
            }))
            ->latest();
    }

    /**
     * The store's own delivery men for a select2 picker: 8 at most, "First Last" as the label.
     *
     * `$zoneIds` and `$earningOnly` come straight off the picker's own filters.
     */
    public function getSelectOptionsForStore(array $filters = []): mixed
    {
        $terms = explode(' ', (string) ($filters['search'] ?? ''));
        $zoneIds = $filters['zone_ids'] ?? [];

        return DeliveryMan::when($zoneIds !== [], fn ($query) => $query->whereIn('zone_id', $zoneIds))
            ->when($filters['earning'] ?? null, fn ($query) => $query->earning())
            ->where(function ($query) use ($terms) {
                foreach ($terms as $term) {
                    $query->orWhere('f_name', 'like', "%{$term}%")
                        ->orWhere('l_name', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('identity_number', 'like', "%{$term}%");
                }
            })
            ->forVendor($filters['vendor_id'] ?? null)
            ->limit(8)
            ->get(['id', DB::raw('CONCAT(f_name, " ", l_name) as text')])
            ->makeHidden('image_full_url');
    }

    /**
     * One of the store's delivery men for the panel's list and edit screens.
     *
     * Separate from `find()` because that eager-loads `reviews.customer.storage` for the API's
     * resource; the panel's edit form only needs the row and its image.
     */
    public function findOwnedWithStorage(mixed $id, mixed $vendorId): ?DeliveryMan
    {
        return DeliveryMan::withStorage()->forVendor($vendorId)->find($id);
    }

    /** The panel's profile screen: reviews, wallet and rating, plus a delivered-order count. */
    public function findOwnedForPreview(mixed $id, mixed $vendorId): ?DeliveryMan
    {
        return DeliveryMan::withStorage()
            ->with(['reviews', 'wallet', 'rating'])
            ->withCount('orders')
            ->forVendor($vendorId)
            ->find($id);
    }

    /**
     * Copy the delivery man's name, email and image onto its linked user row.
     *
     * The panel's edit form has always kept the two in step; `update()` does not, because the API
     * never asked it to. Called straight after `update()` rather than folded into it so no existing
     * caller changes behaviour.
     */
    public function syncUserInfo(DeliveryMan $deliveryMan): void
    {
        if (! $userInfo = $deliveryMan->userinfo) {
            return;
        }

        $userInfo->f_name = $deliveryMan->f_name;
        $userInfo->l_name = $deliveryMan->l_name;
        $userInfo->email = $deliveryMan->email;
        $userInfo->image = $deliveryMan->image;
        $userInfo->save();
    }

    /** `earning` is the "pays its own way" flag the panel toggles beside the status. */
    public function updateEarning(mixed $id, mixed $earning, array $filters = []): ?DeliveryMan
    {
        $deliveryMan = $this->ownedQuery($filters)->find($id);

        if (! $deliveryMan) {
            return null;
        }

        $deliveryMan->earning = $earning;
        $deliveryMan->save();

        return $deliveryMan;
    }

    /** One delivery man with its image relation resolved — what a chat header renders. */
    public function findWithStorage(mixed $id): ?DeliveryMan
    {
        return DeliveryMan::withStorage()->find($id);
    }

    /** The pickers on the earning reports: riders who take earnings, by first name. */
    public function getEarningEnabledOptions(): mixed
    {
        return DeliveryMan::orderBy('f_name')->where('earning', 1)->get(['id', 'f_name', 'l_name']);
    }

    /** 404 rather than null — the admin payout screen relies on that for an unknown rider id. */
    public function findOrFailBasic(mixed $id): DeliveryMan
    {
        return DeliveryMan::findOrFail($id);
    }

    public function findBasic(mixed $id, array $relations = []): ?DeliveryMan
    {
        return DeliveryMan::with($relations)->find($id);
    }

    /**
     * A delivery man a store may message: its own, or one who has carried its orders. Looking one up
     * by id alone reached every delivery man on the platform, and the reply rendered their profile.
     */
    public function findReachableByStore(mixed $id, mixed $storeId): ?DeliveryMan
    {
        return DeliveryMan::whereKey($id)
            ->where(fn ($query) => $query->forStore($storeId)
                ->orWhereHas('orders', fn ($orders) => $orders->where('store_id', $storeId)))
            ->first();
    }

    private function persistRegistration(array $data, array $identityFiles, mixed $imageFile): DeliveryMan
    {
        $identityImage = json_encode(array_map(
            fn ($file) => ['img' => FileStorage::upload('delivery-man/', $file), 'storage' => FileStorage::getDisk()],
            array_values(array_filter($identityFiles))
        ));
        $image = $imageFile ? FileStorage::upload('delivery-man/', $imageFile) : 'def.png';

        $referrer = $data['referral_code'] ?? null
            ? DeliveryMan::withoutGlobalScope('delivery_only')->where('ref_code', $data['referral_code'])->first()
            : null;

        $firstLevel = addon_published_status('RideShare') && ($data['type'] ?? null) == 'is_ride'
            ? app(UserLevelService::class)->findFirstForUserType('driver')
            : null;

        $deliveryMan = new DeliveryMan;
        $deliveryMan->f_name = $data['f_name'];
        $deliveryMan->l_name = $data['l_name'] ?? null;
        $deliveryMan->email = $data['email'];
        $deliveryMan->phone = $data['phone'];
        $deliveryMan->identity_number = $data['identity_number'];
        $deliveryMan->identity_type = $data['identity_type'];
        $deliveryMan->identity_image = $identityImage;
        $deliveryMan->vehicle_id = $data['vehicle_id'] ?? null;
        $deliveryMan->image = $image;
        $deliveryMan->status = 0;
        $deliveryMan->active = 0;
        $deliveryMan->application_status = 'pending';
        $deliveryMan->zone_id = $data['zone_id'];
        $deliveryMan->earning = $data['earning'];
        $deliveryMan->password = bcrypt($data['password']);
        $deliveryMan->ref_by = $referrer?->id;
        $deliveryMan->ref_code = Helpers::generate_referer_code('deliveryman');
        $deliveryMan->is_delivery = $data['type'] == 'is_delivery' ? 1 : 0;
        $deliveryMan->is_ride = $data['type'] == 'is_ride' ? 1 : 0;

        $deliveryMan->save();

        $this->syncRiderLevel($deliveryMan, $firstLevel?->id);

        return $deliveryMan;
    }

    /**
     * RideShare tables carry no foreign keys -- they are dropped deliberately, because a foreign key
     * is unreliable across the MySQL and MariaDB configurations this ships onto. So nothing at the
     * database level stops a delete from leaving a trip and its ledger row pointing at a driver who
     * no longer exists. This is the check that does.
     */
    public function hasRideHistory(mixed $deliveryManId): bool
    {
        if (! addon_published_status('RideShare')) {
            return false;
        }

        return RideRequest::withTrashed()->where('driver_id', $deliveryManId)->exists();
    }

    public function hasRunningRidesInZone(mixed $zoneId): bool
    {
        if (! addon_published_status('RideShare')) {
            return false;
        }

        return RideRequest::where('zone_id', $zoneId)
            ->whereIn('current_status', [PENDING, ACCEPTED, ONGOING])
            ->exists();
    }

    public function syncRiderLevel(object $deliveryMan, mixed $levelId): void
    {
        if (! addon_published_status('RideShare')) {
            return;
        }

        RiderDetail::updateOrCreate(
            ['user_id' => $deliveryMan->id],
            ['user_level_id' => $levelId],
        );
    }

    private function byPhoneQuery(mixed $phone): Builder
    {
        return DeliveryMan::withoutGlobalScope('delivery_only')->where('phone', $phone);
    }

    private function minimumPayableAmount(): mixed
    {
        if (addon_published_status('RideShare')) {
            return app(DataSettingService::class)->findValueByKey('min_amount_to_pay_rider');
        }

        return app(BusinessSettingService::class)->value('min_amount_to_pay_dm', false) ?? 0;
    }

    private function ratingMetrics(DeliveryMan $deliveryMan): array
    {
        $ownRating = $deliveryMan->rating[0] ?? null;

        if (addon_published_status('RideShare')) {
            $combined = $deliveryMan->combinedRating;

            return [
                'avg_rating' => (float) ($combined->average ?: ($ownRating->average ?? 0)),
                'rating_count' => (float) ($combined->total ?: ($ownRating->rating_count ?? 0)),
            ];
        }

        return [
            'avg_rating' => (float) ($ownRating->average ?? 0),
            'rating_count' => (float) ($ownRating->rating_count ?? 0),
        ];
    }

    private function isAdjustable(mixed $wallet, mixed $overFlowBalance, mixed $balance, mixed $walletEarning): bool
    {
        if ($wallet?->collected_cash == 0 || $walletEarning <= 0) {
            return false;
        }

        return isset($wallet)
            && (($overFlowBalance > 0 && $wallet->collected_cash > 0) || ($wallet->collected_cash != 0 && $balance != 0));
    }

    private function cashOverflowFlags(mixed $overFlowBalance, mixed $collectedCash): array
    {
        $maxCashInHand = app(BusinessSettingService::class)->value('dm_max_cash_in_hand');
        $overflowEnabled = app(BusinessSettingService::class)->value('cash_in_hand_overflow_delivery_man');
        $warningThreshold = $maxCashInHand - (($maxCashInHand * 10) / 100);
        $hasPayable = $collectedCash > 0 && $overflowEnabled && $overFlowBalance < 0;

        return [
            'over_flow_warning' => $hasPayable && $warningThreshold <= abs($collectedCash),
            'dm_max_cash_in_hand' => (float) $maxCashInHand,
            'over_flow_block_warning' => $hasPayable && $maxCashInHand < abs($collectedCash),
        ];
    }

    private function dynamicBalance(mixed $balance, mixed $walletEarning, mixed $walletBalance, mixed $collectedCash): array
    {
        if ($balance > 0) {
            return [
                'dynamic_balance' => (float) abs($walletEarning),
                'dynamic_balance_type' => $walletBalance == $walletEarning
                    ? translate('Withdrawable balance')
                    : translate('messages.balance').' '.translate('Unadjusted'),
            ];
        }

        return [
            'dynamic_balance' => (float) abs((float) $collectedCash),
            'dynamic_balance_type' => translate('Payable balance'),
        ];
    }

    private function earningTotals(mixed $deliveryManId): array
    {
        return app(OrderTransactionService::class)->deliveryManEarningTotals($deliveryManId);
    }

    private function parcelReturnFeeTotals(mixed $deliveryManId): array
    {
        return app(ParcelCancellationService::class)->deliveryManReturnFeeTotals($deliveryManId);
    }

    private function mergeIdentityImages(DeliveryMan $deliveryMan, array $data): string
    {
        $removed = array_map('strval', (array) ($data['delete_identity_image'] ?? []));
        $kept = [];

        foreach ($this->identityImages($deliveryMan) as $image) {
            $name = is_array($image) ? ($image['img'] ?? '') : $image;

            if (in_array((string) $name, $removed, true)) {
                FileStorage::delete(self::IMAGE_DIR, $image);
            } else {
                $kept[] = $image;
            }
        }

        $added = $this->uploadImageCollection(array_filter((array) ($data['identity_image'] ?? [])), self::IMAGE_DIR);

        return json_encode(array_values(array_merge($kept, $added)));
    }

    private function decodeIdentityImages(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return json_decode((string) $value, true) ?? [];
    }

    private function storeScopedQuery(array $filters): mixed
    {
        return $this->ownedQuery($filters)
            ->with(['rating', 'wallet', 'storage', 'zone:id,name'])
            ->withCount(['orders as orders_count' => fn ($query) => $query->where('order_status', 'delivered')]);
    }

    private function ownedQuery(array $filters): mixed
    {
        return DeliveryMan::query()
            ->when(isset($filters['store_id']), fn ($query) => $query->forStore($filters['store_id']))
            ->when(isset($filters['vendor_id']), fn ($query) => $query->forVendor($filters['vendor_id']));
    }

    private function writablePayload(array $data): array
    {
        return [
            'f_name' => $data['f_name'] ?? null,
            'l_name' => $data['l_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'identity_number' => $data['identity_number'] ?? null,
            'identity_type' => $data['identity_type'] ?? null,
            'vehicle_id' => $data['vehicle_id'] ?? null,
            // The courier's one zone: they carry the orders of every eligible store of their
            // vendor in it (decision #33).
            'zone_id' => $data['zone_id'] ?? null,
        ];
    }

    /** The stored identity images, each a name or an {img, storage} row. */
    public function identityImages(DeliveryMan $deliveryMan): array
    {
        return $this->decodeIdentityImages($deliveryMan['identity_image']);
    }

    private function replaceIdentityImages(DeliveryMan $deliveryMan, array $data): mixed
    {
        // The panel's form keeps what is stored, minus the images removed one by one, plus any
        // new uploads. The vendor app sends no `delete_identity_image` and replaces the set.
        if (array_key_exists('delete_identity_image', $data)) {
            return $this->mergeIdentityImages($deliveryMan, $data);
        }

        if (! isset($data['identity_image'])) {
            return $deliveryMan['identity_image'];
        }

        foreach ($this->decodeIdentityImages($deliveryMan['identity_image']) as $image) {
            FileStorage::delete(self::IMAGE_DIR, $image);
        }

        return json_encode($this->uploadImageCollection($data['identity_image'], self::IMAGE_DIR));
    }



    private function rideEarning(mixed $rides): float
    {
        $paid = $rides->where('payment_status', 'paid');

        return (float) ($paid->sum('paid_fare') - $paid->sum('admin_commission') + $paid->sum('tips'));
    }

    public function refCodeExists(mixed $refCode): bool
    {
        return DeliveryMan::where('ref_code', '=', $refCode)->exists();
    }

    /** The delivery orders on a courier's or rider's profile tab. */
    public function orderList(mixed $deliveryManId, int $perPage): LengthAwarePaginator
    {
        return Order::where('delivery_man_id', $deliveryManId)->paginate($perPage);
    }

    /**
     * The delivery men an admin may assign to an order, from the order-details screen.
     *
     * Narrow on purpose: it skips the one already on the order, and a store that delivers for
     * itself gets nobody. With a vehicle on the order it offers riders on that vehicle or with
     * none; without one it offers only riders not tied to a store.
     */
    public function assignableForOrder(mixed $order): mixed
    {
        if (! $order->store) {
            return DeliveryMan::whereNull('zone_id')
                ->where('id', '!=', $order->delivery_man_id)
                ->where('vehicle_id', $order->dm_vehicle_id)
                ->active()
                ->get();
        }

        if ($order->wasSelfDelivery()) {
            return [];
        }

        return DeliveryMan::where('zone_id', $order->store->zone_id)
            ->when($order->dm_vehicle_id != null, function ($query) use ($order) {
                $query->where(function ($query) use ($order) {
                    $query->where('vehicle_id', $order->dm_vehicle_id)
                        ->orWhereNull('vehicle_id');
                });
            }, function ($query) {
                $query->whereNull('store_id');
            })
            ->where('id', '!=', $order->delivery_man_id)
            ->available()
            ->active()
            ->get();
    }

    /**
     * The wider list the all-details screen offers.
     *
     * **Not** `assignableForOrder()`: this one keeps the rider already on the order, ignores the
     * vehicle, and does not exempt a self-delivering store -- it answers every available rider in
     * the zone. Falling back to the order's own zone when the store is gone, `zonewise()` as well.
     */
    public function availableInOrderZone(mixed $order): mixed
    {
        if (isset($order->store)) {
            return DeliveryMan::where('zone_id', $order->store->zone_id)->available()->active()->get();
        }

        return isset($order->zone_id)
            ? DeliveryMan::where('zone_id', $order->zone_id)->zonewise()->available()->active()->get()
            : [];
    }

    /**
     * The rider an admin is about to put on an order, with the wallet the cash-in-hand check reads.
     *
     * Null when the id is unknown, or the rider is unavailable or switched off -- the caller treats
     * all three the same way, as "cannot assign".
     */
    public function findAssignable(mixed $deliveryManId): mixed
    {
        return DeliveryMan::with('wallet')->where('id', $deliveryManId)->available()->active()->first();
    }

    /** The zone-wise, earning-enabled riders a disbursement screen offers as a filter. */
    public function earningPickerOptions(): mixed
    {
        return DeliveryMan::where('type', 'zone_wise')->where('earning', 1)->active()->get(['id', 'f_name', 'l_name']);
    }

    /**
     * The rider rows the admin map and the order-assign pickers render.
     *
     * Moved here verbatim from `Helpers::deliverymen_list_formatting()` (doc section 117), which
     * now delegates to it. The `loadMissing` guard stays: callers pass either an Eloquent
     * collection, whose relations may not be loaded, or an already-plain array.
     *
     * `image_link` and `image_full_url` carry the same value because the two front ends that read
     * these rows each expect their own key.
     */
    public function listFormatting($data)
    {
        if ($data instanceof Collection) {
            $data->loadMissing(['storage', 'last_location']);
        }

        $storage = [];
        foreach ($data as $item) {
            $storage_type = 'public';
            if ($item->storage && count($item->storage) > 0) {
                foreach ($item->storage as $value) {
                    if ($value['key'] == 'image') {
                        $storage_type = $value['value'];
                    }
                }
            }
            $storage[] = [
                'id' => $item['id'],
                'name' => $item['f_name'].' '.$item['l_name'],
                'image' => $item['image'],
                'assigned_order_count' => $item['assigned_order_count'],
                'lat' => $item->last_location ? $item->last_location->latitude : false,
                'lng' => $item->last_location ? $item->last_location->longitude : false,
                'location' => $item->last_location ? $item->last_location->location : '',
                'storage' => $storage_type,
                'image_link' => $item['image_full_url'],
                'image_full_url' => $item['image_full_url'],
            ];
        }
        $data = $storage;

        return $data;
    }

    /** A delivery man's orders with customer, store and line count, newest first, paginated. */
    public function ordersPageOf($deliveryMan)
    {
        return Order::with(['customer', 'store'])->withCount('details')->where('delivery_man_id', $deliveryMan->id)->latest()->paginate(config('default_pagination'))->withQueryString();
    }

    /** Order counts and totals of one delivery man. */
    public function orderStatsOf($deliveryMan)
    {
        return Order::where('delivery_man_id', $deliveryMan->id)
                ->selectRaw('COUNT(*) as total_orders')
                ->selectRaw("SUM(CASE WHEN order_status IN ('handover', 'picked_up') THEN order_amount ELSE 0 END) as ongoing_amount")
                ->selectRaw("SUM(CASE WHEN order_status = 'delivered' THEN order_amount ELSE 0 END) as delivered_amount")
                ->selectRaw("SUM(CASE WHEN order_status = 'canceled' THEN 1 ELSE 0 END) as canceled_orders")
                ->first();
    }

    /** Loyalty point totals of one delivery man. */
    public function loyaltyPointStats($deliveryMan)
    {
        return DeliverymanLoyaltyPointHistory::where('delivery_man_id', $deliveryMan->id)
                ->selectRaw('
                    SUM(CASE WHEN point_conversion_type = "credit" THEN point ELSE 0 END) AS total_loyalty_point,
                    SUM(CASE WHEN point_conversion_type = "debit" THEN point ELSE 0 END) AS total_converted_loyalty_point
                ')
                ->first();
    }

    /** Referral totals of one delivery man. */
    public function referralStats($deliveryMan)
    {
        return DeliverymanReferralHistory::where('delivery_man_id', $deliveryMan->id)
                ->selectRaw("
                    SUM(CASE WHEN refer_type = 'referral' THEN 1 ELSE 0 END) as total_referred,
                    COALESCE(SUM(amount), 0) as total_referral_earning
                ")
                ->first();
    }

    /** A delivery man's payout lines with the method, for the profile tab. */
    public function disbursementsOf($deliveryMan, $request, $key)
    {
        return DisbursementDetails::with(['delivery_man', 'withdraw_method'])->where('delivery_man_id', $deliveryMan->id)
                ->when($request['search'], function ($q) use ($key) {
                    $q->where(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('disbursement_id', 'like', "%{$value}%")
                                ->orWhere('status', 'like', "%{$value}%");
                        }
                    });
                })
                ->latest()->paginate(config('default_pagination'));
    }

    /** A delivery man's loyalty point history. */
    public function loyaltyPointHistoryQuery($deliveryMan, $request, $key, $start, $end)
    {
        return DeliverymanLoyaltyPointHistory::where('delivery_man_id', $deliveryMan->id)
            ->when($request['search'], function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('transaction_id', 'like', "%{$value}%")
                            ->orWhere('transaction_type', 'like', "%{$value}%");
                    }
                });
            })
            ->when($request->point_conversion_type, function ($q) use ($request) {
                return $q->where('point_conversion_type', $request->point_conversion_type);
            })
            ->applyDateFilter($request->date_range, $start, $end)
            ->latest();
    }

    /** A delivery man's referral history. */
    public function referralHistoryQuery($deliveryMan, $request, $key, $start, $end)
    {
        return DeliverymanReferralHistory::where('delivery_man_id', $deliveryMan->id)
            ->when($request['search'], function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('transaction_id', 'like', "%{$value}%")
                            ->orWhere('refer_type', 'like', "%{$value}%");
                    }
                });
            })
            ->applyDateFilter($request->date_range, $start, $end)
            ->latest();
    }

    /** A delivery man's payout lines with the method. */
    public function disbursementsQueryOf($dm, $request, $key)
    {
        return DisbursementDetails::with(['delivery_man', 'withdraw_method'])->where('delivery_man_id', $dm->id)
            ->when($request['search'], function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('disbursement_id', 'like', "%{$value}%")
                            ->orWhere('status', 'like', "%{$value}%");
                    }
                });
            })
            ->latest()->get();
    }

    /** Delivery man withdraw requests with their parties, for the list. */
    public function withdrawRequestsQuery($approved_map, $status, $request, $key)
    {
        return WithdrawRequest::with(['deliveryman.storage', 'deliveryman.wallet', 'method', 'disbursementMethod'])
            ->when(isset($approved_map[$status]), function ($query) use ($approved_map, $status) {
                return $query->where('approved', $approved_map[$status]);
            })
            ->when(isset($request['search']), function ($query) use ($key) {
                return $query->whereHas('deliveryman', function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->where(function ($query) use ($value) {
                            $query->where('f_name', 'like', "%{$value}%")
                                ->orWhere('l_name', 'like', "%{$value}%");
                        });
                    }
                });
            })
            ->where('delivery_man_id', '!=', null)
            ->latest()
            ->paginate(config('default_pagination'))
            ->appends($request->except('page'));
    }

    /** Delivery man withdraw request counts and amounts by status. */
    public function withdrawRequestTotals()
    {
        return WithdrawRequest::selectRaw('approved, COUNT(*) as requests, SUM(amount) as amount')
            ->where('delivery_man_id', '!=', null)
            ->groupBy('approved')
            ->get()
            ->keyBy('approved');
    }

    /** Delivery man withdraw requests for the export. */
    public function withdrawRequestsForExport($approved_map, $status, $request, $key)
    {
        return WithdrawRequest::with(['deliveryman.storage'])
            ->when(isset($approved_map[$status]), function ($query) use ($approved_map, $status) {
                return $query->where('approved', $approved_map[$status]);
            })
            ->when(isset($request['search']), function ($query) use ($key) {
                return $query->whereHas('deliveryman', function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->where('f_name', 'like', "%{$value}%")
                            ->orWhere('l_name', 'like', "%{$value}%");
                    }
                });
            })
            ->where('delivery_man_id', '!=', null)
            ->latest()->get();
    }

    /** One withdraw request with its parties, or null. */
    public function findWithdrawRequestWithParties($request)
    {
        return WithdrawRequest::with(['deliveryman.storage', 'deliveryman.wallet', 'method', 'disbursementMethod'])->where(['id' => $request->withdraw_id])->first();
    }

    /** Withdraw requests that belong to a delivery man. */
    public function withdrawRequestsWithDeliveryMan($key)
    {
        return WithdrawRequest::whereNotNull('delivery_man_id')
            ->whereHas('deliveryman', function ($query) use ($key) {
                foreach ($key as $value) {
                    $query->where('f_name', 'like', "%{$value}%")
                        ->orWhere('l_name', 'like', "%{$value}%");
                }
            })->get();
    }

    /** One withdraw request with its vendor, or null. */
    public function findVendorWithdrawRequest($withdraw_id)
    {
        return WithdrawRequest::with(['vendor.stores', 'vendor.wallet', 'method'])->where(['id' => $withdraw_id])->first();
    }

    /** One withdraw request, or a 404. */
    public function findWithdrawRequestOrFail($id)
    {
        return WithdrawRequest::findOrFail($id);
    }

    /** The wallet row of a delivery man, or null. */
    public function findWalletOfDeliveryMan($withdraw)
    {
        return DeliveryManWallet::where('delivery_man_id', $withdraw->delivery_man_id)->first();
    }

    /** Delivery men of an order's zone, for the assign list. */
    public function deliveryMenOfZone($order)
    {
        return DeliveryMan::withOutGlobalScope(ZoneScope::class)->where('zone_id', $order->zone_id)
                ->when($order->dm_vehicle_id != null, function ($query) use ($order) {
                    $query->where(function ($query) use ($order) {
                        $query->where('vehicle_id', $order->dm_vehicle_id)->orWhereNull('vehicle_id');
                    });
                })
                ->available()->active()->get();
    }

    /** ERP feed: one page of delivery men with no store or vendor and zero earning. */
    public function erpFreelancerPage($perPage)
    {
        return DeliveryMan::withoutGlobalScopes()
            ->with(['zone:id,name', 'vehicle:id,type'])
            ->select([
                'id', 'f_name', 'l_name', 'email', 'phone', 'image',
                'zone_id', 'vehicle_id', 'store_id',
                'status', 'active', 'application_status',
                'earning', 'current_orders', 'order_count',
                'created_at',
            ])
            ->whereNull('store_id')
            ->whereNull('vendor_id')
            ->where('earning', 0)
            ->withCount(['reviews'])
            ->withAvg('reviews', 'rating')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /** ERP feed: one delivery man with zone, vehicle and review stats, or a 404. */
    public function erpFindDeliveryMan($id)
    {
        return DeliveryMan::withoutGlobalScopes()
            ->with(['zone:id,name', 'vehicle:id,type'])
            ->withCount(['reviews'])
            ->withAvg('reviews', 'rating')
            ->findOrFail($id);
    }

    /** ERP feed: how many delivery men the feed lists. */
    public function erpFreelancerCount()
    {
        return DeliveryMan::withoutGlobalScopes()
            ->whereNull('store_id')
            ->whereNull('vendor_id')
            ->where('earning', 0)
            ->count();
    }

    /** The delivery man who owns a referral code, or null. */
    public function findByRefCode($refCode)
    {
        return DeliveryMan::where('ref_code',$refCode)->first();
    }

    /** The rider (delivery man incl. ride-share drivers) who owns a referral code, or null. */
    public function findRiderByRefCode($refCode)
    {
        return DeliveryMan::withoutGlobalScope('delivery_only')->where('ref_code', $refCode)->first();
    }

    /** One delivery man by id, or null. */
    public function findDeliveryManById($id)
    {
        return \App\Models\DeliveryMan::find($id);
    }

    /** Referral lines for the earning-statement PDF. */
    public function referralEarningsForStatement($id, $dateRange, $start, $end)
    {
        return DeliverymanReferralHistory::where('delivery_man_id', $id)->applyDateFilter($dateRange, $start, $end)
            ->select(['id','transaction_id','amount','refer_type' ,'created_at'])
            ->latest()
            ->latest()->get();
    }

    /** Loyalty-point conversion lines for the earning-statement PDF. */
    public function loyaltyEarningsForStatement($id, $dateRange, $start, $end)
    {
        return DeliverymanLoyaltyPointHistory::where('delivery_man_id', $id)->applyDateFilter($dateRange, $start, $end)->where('point_conversion_type','debit')
            ->select(['id','transaction_id','transaction_type' ,'converted_amount','point','created_at'])
            ->latest()->get();
    }

    /** A fresh, unused referral code for a new delivery man or rider. */
    public function newReferralCode(): string
    {
        return Helpers::generate_referer_code('deliveryman');
    }
}
