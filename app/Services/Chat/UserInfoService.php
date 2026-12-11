<?php

namespace App\Services\Chat;

use App\Models\Store;
use App\Models\UserInfo;
use App\Services\BaseService;
use App\Services\Admin\AdminService;
use App\Services\Customer\UserService;
use App\Services\DeliveryMan\DeliveryManService;
use App\Services\Vendor\VendorService;
use Modules\Rental\Services\Vehicle\VehicleDriverService;

class UserInfoService extends BaseService
{
    public const TYPE_CUSTOMER = 'customer';
    public const TYPE_VENDOR = 'vendor';
    public const TYPE_DELIVERY_MAN = 'delivery_man';
    public const TYPE_ADMIN = 'admin';
    public const TYPE_RENTAL_DRIVER = 'rental_driver';

    /**
     * A store's own chat identity (multi-store plan, Phase 6, decision #27). Conversations still
     * label the side 'vendor'; the user_infos row is what tells the stores apart.
     */
    public const TYPE_STORE = 'store';
    private const EMPTY_PUSH_TARGET = ['token' => null, 'web_topic' => null, 'party' => null, 'party_id' => null];

    private const OWNER_COLUMN = [
        self::TYPE_CUSTOMER => 'user_id',
        self::TYPE_VENDOR => 'vendor_id',
        self::TYPE_DELIVERY_MAN => 'deliveryman_id',
        self::TYPE_ADMIN => 'admin_id',
        self::TYPE_RENTAL_DRIVER => 'deliveryman_id',
        self::TYPE_STORE => 'store_id',
    ];
    public function findOrCreateForAdmin(): ?UserInfo
    {
        $admin = app(AdminService::class)->findSuperAdmin();

        if (! $admin) {
            return null;
        }

        $userInfo = $this->baseQuery()->where('admin_id', $admin->id)->first();

        if ($userInfo) {
            return $userInfo;
        }

        $userInfo = new UserInfo();
        $userInfo->admin_id = $admin->id;
        $userInfo->f_name = $admin->f_name;
        $userInfo->l_name = $admin->l_name;
        $userInfo->phone = $admin->phone;
        $userInfo->email = $admin->email;
        $userInfo->image = $admin->image;
        $userInfo->save();

        return $userInfo;
    }
    public function updateForUser(mixed $userId, array $values): void
    {
        UserInfo::where('user_id', $userId)->update($values);
    }
    /**
     * The chat identity id for an owner, or null -- WITHOUT creating one.
     *
     * findByOwner() saves a row when none exists, which is right when a thread is being
     * opened but not on a read: order tracking must not write a user_infos row as a side
     * effect of a GET. Returns the id only, so UserInfo's $with chain never loads.
     */
    public function idForOwner(?string $type, mixed $ownerId): ?int
    {
        // A vendor, to a customer or a delivery man, is one of their stores.
        if ($type === self::TYPE_VENDOR) {
            [$type, $ownerId] = [self::TYPE_STORE, $this->defaultStoreId($ownerId)];
        }

        $column = $type === null ? null : (self::OWNER_COLUMN[$type] ?? null);

        if (! $column || ! $ownerId) {
            return null;
        }

        $id = $this->baseQuery()->where($column, $ownerId)->toBase()->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * The chat identity of an owner, created on first use.
     *
     * TYPE_VENDOR names a store's identity: the callers that pass it are customer, delivery-man
     * and storefront chats that only knew the vendor id — before a vendor could have several
     * stores — so it resolves to the vendor's first approved store. New callers pass the store
     * (TYPE_STORE / findForStore()); the vendor's own identity, for the admin, is findVendorLevel().
     */
    public function findByOwner(?string $type, mixed $ownerId): ?UserInfo
    {
        if ($type === self::TYPE_VENDOR) {
            return $this->findForStore($this->defaultStoreId($ownerId));
        }

        if ($type === self::TYPE_STORE) {
            return $this->findForStore($ownerId);
        }

        $column = $type === null ? null : (self::OWNER_COLUMN[$type] ?? null);

        if (! $column || ! $ownerId) {
            return null;
        }

        $userInfo = $this->baseQuery()
            ->where($column, $ownerId)
            ->first();

        if ($userInfo) {
            return $userInfo;
        }

        $owner = $this->owner($type, $ownerId);

        if (! $owner) {
            return null;
        }

        $userInfo = new UserInfo();
        $userInfo->{$column} = $owner->id;

        foreach ($this->buildProfile($type, $owner) as $attribute => $value) {
            $userInfo->{$attribute} = $value;
        }

        $userInfo->save();

        return $userInfo;
    }
    /** A store's chat identity — what customers and delivery men talk to (decision #27). */
    public function findForStore(mixed $storeId): ?UserInfo
    {
        if (! $storeId) {
            return null;
        }

        $userInfo = $this->baseQuery()->where('store_id', $storeId)->first();

        if ($userInfo) {
            return $userInfo;
        }

        $store = Store::withoutGlobalScopes()->with(['vendor', 'translations'])->find($storeId);

        if (! $store) {
            return null;
        }

        $userInfo = new UserInfo();
        $userInfo->store_id = $store->id;
        $userInfo->vendor_id = $store->vendor_id;
        $userInfo->f_name = $store->name;
        $userInfo->l_name = '';
        $userInfo->phone = $store->phone ?: $store->vendor?->phone;
        $userInfo->email = $store->email ?: $store->vendor?->email;
        $userInfo->image = $store->logo;
        $userInfo->save();

        return $userInfo;
    }

    /** Keeps a store's chat identity named and pictured after the store, after an edit. */
    public function syncStore(Store $store): void
    {
        UserInfo::where('store_id', $store->id)->update(array_filter([
            'f_name' => $store->getRawOriginal('name') ?? $store->name,
            'l_name' => '',
            'email' => $store->email,
            'phone' => $store->phone,
            'image' => $store->logo,
        ], fn ($value) => $value !== null));
    }

    /** The vendor's own chat identity, store-less: "Contact with Admin" (decision #27). */
    public function findVendorLevel(mixed $vendorId): ?UserInfo
    {
        if (! $vendorId) {
            return null;
        }

        $userInfo = $this->baseQuery()->where('vendor_id', $vendorId)->whereNull('store_id')->first();

        if ($userInfo) {
            return $userInfo;
        }

        $vendor = app(VendorService::class)->find($vendorId);

        if (! $vendor) {
            return null;
        }

        $userInfo = new UserInfo();
        $userInfo->vendor_id = $vendor->id;
        $userInfo->f_name = $vendor->f_name;
        $userInfo->l_name = $vendor->l_name ?? '';
        $userInfo->phone = $vendor->phone;
        $userInfo->email = $vendor->email;
        $userInfo->image = $vendor->image;
        $userInfo->save();

        return $userInfo;
    }

    /** Every chat identity of the vendor: each store's and their own. @return int[] */
    public function vendorIdentityIds(mixed $vendorId): array
    {
        return $this->baseQuery()->where('vendor_id', $vendorId)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The store a vendor-only caller means -- their one store, or nothing.
     *
     * A conversation belongs to a store (decision #27), so a caller that names only the vendor
     * has not said enough whenever the vendor has more than one. Guessing the first approved
     * store put the customer in another branch's thread; now it answers null and the caller has
     * to send `store_id` (settled 2026-10-12, Part 1 B7). A vendor with a single store is not a
     * guess, so the clients that predate `store_id` keep working for them.
     */
    public function defaultStoreId(mixed $vendorId): ?int
    {
        if (! $vendorId) {
            return null;
        }

        $ids = Store::withoutGlobalScopes()->where('vendor_id', $vendorId)
            ->orderByRaw('approval_status = ? DESC', [Store::APPROVAL_APPROVED])->orderBy('id')
            ->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    /**
     * One `UserInfo` with no eager loads at all.
     *
     * The inbox list re-attaches the viewer's own row to every thread it appears on; letting the
     * model's usual eager loads run here would repeat them for a row the page already has.
     */
    public function findWithoutEagerLoads(mixed $userInfoId): ?UserInfo
    {
        return UserInfo::withoutEagerLoads()->find($userInfoId);
    }

    public function find(mixed $userInfoId): ?UserInfo
    {
        return $this->baseQuery()->find($userInfoId);
    }
    /**
     * Where to push a chat message, and to whom.
     *
     * `party` and `party_id` were added alongside the original two keys: this
     * method already branches on which kind of account the UserInfo belongs to,
     * but used to discard that, leaving callers with a token and no way to tell
     * whose it was. Presence routing needs the recipient's identity to pick a
     * channel, so it is reported rather than thrown away. Existing callers read
     * only `token` and `web_topic` and are unaffected.
     *
     * `party` is null when nobody can be pushed to — an admin party, a rental
     * driver (whose app does not take these), or a UserInfo with no owner.
     */
    public function getPushTarget(?UserInfo $party, string $driverType = self::TYPE_DELIVERY_MAN): array
    {
        if (! $party) {
            return self::EMPTY_PUSH_TARGET;
        }

        if ($party->vendor_id) {
            // A store's identity reaches the vendor (and, through toVendor, its employees) and that
            // store's panel; the vendor's own identity only the vendor.
            return [
                'token' => app(VendorService::class)->findFirebaseToken($party->vendor_id),
                'web_topic' => $party->store_id ? "store_panel_{$party->store_id}_message" : null,
                'party' => self::TYPE_VENDOR,
                'party_id' => (int) $party->vendor_id,
                'store_id' => $party->store_id ? (int) $party->store_id : null,
            ];
        }

        if ($party->deliveryman_id) {
            $isRentalDriver = $driverType === self::TYPE_RENTAL_DRIVER;

            return [
                'token' => $isRentalDriver
                    ? null
                    : app(DeliveryManService::class)->findFcmToken($party->deliveryman_id),
                'web_topic' => null,
                'party' => $isRentalDriver ? null : self::TYPE_DELIVERY_MAN,
                'party_id' => $isRentalDriver ? null : (int) $party->deliveryman_id,
            ];
        }

        if ($party->user_id) {
            return [
                'token' => app(UserService::class)->findFirebaseToken($party->user_id),
                'web_topic' => null,
                'party' => self::TYPE_CUSTOMER,
                'party_id' => (int) $party->user_id,
            ];
        }

        return self::EMPTY_PUSH_TARGET;
    }
    private function baseQuery(): mixed
    {
        return UserInfo::without(['user', 'vendor', 'delivery_man']);
    }
    private function owner(string $type, mixed $ownerId): mixed
    {
        return match ($type) {
            self::TYPE_CUSTOMER => app(UserService::class)->find($ownerId),
            self::TYPE_VENDOR => app(VendorService::class)->findWithStores($ownerId),
            self::TYPE_DELIVERY_MAN => app(DeliveryManService::class)->findWithoutReviews($ownerId),
            self::TYPE_RENTAL_DRIVER => app(VehicleDriverService::class)->findById($ownerId),
            self::TYPE_ADMIN => app(AdminService::class)->find($ownerId),
            default => null,
        };
    }
    private function buildProfile(string $type, mixed $owner): array
    {
        if ($type === self::TYPE_RENTAL_DRIVER) {
            return [
                'f_name' => $owner->first_name,
                'l_name' => $owner->last_name,
                'phone' => $owner->phone,
                'email' => $owner->email,
                'image' => $owner->image,
            ];
        }

        return [
            'f_name' => $owner->f_name,
            'l_name' => $owner->l_name,
            'phone' => $owner->phone,
            'email' => $owner->email,
            'image' => $owner->image,
        ];
    }

    /**
     * A store's chat identity, looked up and nothing more.
     *
     * **Not** `findForStore()`, which creates the identity when a store has none -- the admin's
     * conversation list only reads, and must not write a row by being opened.
     */
    public function adminFindByStore(mixed $storeId): ?UserInfo
    {
        return UserInfo::where('store_id', $storeId)->first();
    }

    /**
     * One chat identity by id, with the model's own eager loads left in place.
     *
     * **Not** `find()`, which goes through `baseQuery()` and drops `user`, `vendor` and
     * `delivery_man`; the admin conversation view renders those parties.
     */
    public function adminFind(mixed $userInfoId): ?UserInfo
    {
        return UserInfo::find($userInfoId);
    }

    /**
     * A store's chat identity id, without hydrating the model.
     *
     * `toBase()` on purpose: hydrating a UserInfo would repeat the storage read the conversation
     * list on the same screen already performs for that row.
     */
    public function adminIdForStore(mixed $storeId): mixed
    {
        return UserInfo::where(['store_id' => $storeId])->toBase()->value('id');
    }
}
