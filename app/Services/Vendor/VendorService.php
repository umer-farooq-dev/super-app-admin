<?php

namespace App\Services\Vendor;

use App\Models\UserInfo;

use App\Models\Order;
use App\Models\Vendor;
use App\Traits\Auth\SetsHashedPasswordTrait;
use App\Services\BaseService;
use App\Traits\Payment\PaymentRedirectLinkTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\Store\StoreService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderTransactionService;
use App\Services\Payment\SubscriptionTransactionService;
use App\Services\Payment\SubscriptionBillingAndRefundHistoryService;
use App\Services\Store\StoreWalletService;
use App\Services\Vendor\VendorEmployeeService;
use App\Support\Storage\FileStorage;

class VendorService extends BaseService
{
    use SetsHashedPasswordTrait;
    use PaymentRedirectLinkTrait;
    private const BLOCKING_ORDER_STATUSES = ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'];
    private const SERVICE_EARNING_TABLE = 'booking_transactions';
    public function contactKey(mixed $vendor): array
    {
        return ['email' => $vendor?->email];
    }
    /** The vendor's device token. Which store's panel topic to add is the chat identity's to say. */
    public function findFirebaseToken(mixed $id): ?string
    {
        return Vendor::whereKey($id)->value('firebase_token');
    }
    public function findWithStore(mixed $id): mixed
    {
        return $this->find($id, ['store', 'stores']);
    }
    public function findWithStores(mixed $id): mixed
    {
        return $this->find($id, ['stores']);
    }
    /**
     * One store's order (trip, booking) counts and earnings for the app's profile, from the sales
     * of its own module, plus `earning`: today / this week / this month as one object.
     *
     * @param  string  $kind  `order`, `rental` or `service`
     */
    public function orderStats(string $kind, mixed $storeId): array
    {
        $stats = match ($kind) {
            'service' => $this->serviceProviderStats($storeId),
            'rental' => $this->rentalProviderStats($storeId),
            default => $this->storeStats($storeId),
        };

        foreach (['total_earning', 'todays_earning', 'this_week_earning', 'this_month_earning'] as $key) {
            $stats[$key] = round((float) $stats[$key], 2);
        }

        return $stats + ['earning' => [
            'today' => $stats['todays_earning'],
            'this_week' => $stats['this_week_earning'],
            'this_month' => $stats['this_month_earning'],
        ]];
    }
    public function login(array $credentials, string $type): ?object
    {
        $guard = $type == 'owner' ? 'vendor' : 'vendor_employee';

        if (! in_array($type, ['owner', 'employee']) || ! auth($guard)->attempt($credentials)) {
            return null;
        }

        return $type == 'owner'
            ? $this->findBy('email', $credentials['email'])
            : app(VendorEmployeeService::class)->findByEmail($credentials['email']);
    }
    public function generateAuthToken(object $account): string
    {
        do {
            $token = Str::random(120);
        } while (Vendor::where('auth_token', $token)->where('email', '!=', $account->email)->exists());

        return $token;
    }
    public function saveAuthToken(object $account, string $token): void
    {
        $account->auth_token = $token;
        $account->save();
    }
    public function createFromRegistration(array $data): Vendor
    {
        $vendor = new Vendor();
        $vendor->f_name = $data['f_name'];
        $vendor->l_name = $data['l_name'] ?? null;
        // Lower-cased so the address the vendor types is the one they can sign in with. A
        // duplicate typed in another case was already caught, by MySQL's collation; this is
        // about what gets written. Shared by the web form and the app, which is the point.
        $vendor->email = mb_strtolower(trim($data['email']));
        $vendor->phone = $data['phone'];
        $vendor->password = bcrypt($data['password']);
        // Not approved yet: status stays 0 until the admin approves the account.
        $vendor->status = 0;
        $vendor->approval_status = Vendor::APPROVAL_PENDING;
        $vendor->save();

        return $vendor;
    }
    /**
     * Self-registration of a vendor ACCOUNT — no store (multi-store plan, decision #1). The
     * account waits for the admin; once approved the vendor adds stores, each reviewed on its own.
     * Shared by the public web form and the app.
     */
    public function registerVendor(array $data): Vendor
    {
        $vendor = $this->createFromRegistration($data);
        $vendor->forceFill([
            'zone_id' => $data['zone_id'],
            'address' => $data['address'],
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            // Both sign-ups require a photo now, but the key is still guarded: an absent one has
            // to leave the column alone rather than write an empty name the url resolver would
            // then chase.
            'image' => isset($data['image']) ? FileStorage::upload('vendor/', $data['image']) : null,
        ])->save();

        return $vendor;
    }
    public function findByEmail(mixed $email): ?Vendor
    {
        return $email ? $this->findBy('email', $email) : null;
    }
    public function hasSubscriptionTransactions(mixed $storeId): bool
    {
        return app(SubscriptionTransactionService::class)->countForStore($storeId) > 0;
    }
    public function subscriptionSummary(mixed $store): ?array
    {
        $application = $store?->store_sub_update_application;

        if (! isset($application)) {
            return null;
        }

        return [
            'total_bill' => (float) $application->package?->price * ($application->total_package_renewed + 1),
            'max_product_uploads' => (int) $this->remainingUploads($store, $application),
            'pending_bill' => app(SubscriptionBillingAndRefundHistoryService::class)->pendingBillTotal($store->id),
        ];
    }
    public function outOfStockCount(mixed $store): int
    {
        if ($store?->module->module_type === 'food') {
            return 0;
        }

        $warningStock = $store?->storeConfig?->show_low_stock_count ? $store?->storeConfig?->minimum_stock_for_warning : 0;

        $items = $store->module_type === 'pharmacy' ? $store->pharmacyStoreItems() : $store->items();

        return $warningStock > 0 ? (int) $items->where('stock', '<=', $warningStock)->count() : 0;
    }
    /**
     * `email` is applied only when the caller sends the key, and the owner's store address is
     * kept in step with it. The vendor API never sends it (see
     * App\Http\Requests\Vendor\Profile\ProfileUpdateRequest::payload), so that path is
     * unchanged; the panel's profile form does.
     */
    public function updateProfile(Vendor $vendor, array $data): Vendor
    {
        $vendor->f_name = $data['f_name'];
        $vendor->l_name = $data['l_name'];
        $vendor->phone = $data['phone'];

        if (array_key_exists('email', $data)) {
            // The same lower-casing as registration. Without it here the property would not hold:
            // a vendor editing their profile could put the mixed-case address back.
            $email = mb_strtolower(trim($data['email']));
            $vendor->email = $email;
            $vendor->store()->update(['email' => $email]);
        }

        $vendor->image = isset($data['image'])
            ? FileStorage::update('vendor/', $vendor->image, $data['image'])
            : $vendor->image;
        $vendor->password = ($data['password'] ?? null) !== null && strlen($data['password']) > 5
            ? bcrypt($data['password'])
            : $vendor->password;
        $vendor->updated_at = now();
        $vendor->save();

        return $vendor;
    }
    public function setPassword(Vendor $vendor, string $password): bool
    {
        $vendor->password = bcrypt($password);

        return $vendor->save();
    }

    public function updateFirebaseToken(array $filters, string $token): void
    {
        ($filters['vendor_type'] ?? null) === 'owner'
            ? Vendor::where('id', $filters['vendor_id'])->update(['firebase_token' => $token])
            : app(VendorEmployeeService::class)->updateFirebaseToken($filters['vendor_employee_id'], $token);
    }
    public function deleteAccount(Vendor $vendor): array
    {
        // Every store goes with the account, so every store must be clear of running orders —
        // checking only the first let a second store's live orders be orphaned.
        $stores = $vendor->stores;

        foreach ($stores as $store) {
            if (app(OrderService::class)->countByStatuses(['store_id' => $store->id], self::BLOCKING_ORDER_STATUSES)) {
                return ['status_code' => 203, 'code' => 'on-going', 'message' => translate('messages.Please complete your ongoing and accepted orders')];
            }
        }

        if ($vendor->wallet && $vendor->wallet->collected_cash > 0) {
            return ['status_code' => 203, 'code' => 'hand_in_cash', 'message' => translate('messages.You have cash in hand, you have to pay the due to delete your account')];
        }

        FileStorage::delete('vendor/', $vendor->image);

        foreach ($stores as $store) {
            FileStorage::delete('store/', $store->logo);
            FileStorage::delete('store/cover/', $store->cover_photo);

            // A delivery man belongs to the VENDOR and works in one zone (multi-store decision #33):
            // `deliverymen()` is a hasMany on the legacy `store_id`, so this deleted people who still
            // serve the vendor's other stores -- and their photos and identity documents with them.
            // They are left alone now at every delete path, store and vendor alike: their wallet,
            // earnings and transaction rows depend on them existing, so removing the person would
            // orphan money.
            $store->delete();
        }

        // Every chat identity: each store's and the vendor's own.
        UserInfo::where('vendor_id', $vendor->id)->delete();
        $vendor->delete();

        return ['status_code' => 200];
    }
    public function collectCashPaymentLink(Vendor $vendor, mixed $store, array $data): ?string
    {
        return $this->paymentRedirectLink($vendor, [
            'success_hook' => 'collect_cash_success',
            'failure_hook' => 'collect_cash_fail',
            'payment_method' => $data['payment_gateway'] ?? null,
            'payment_platform' => 'app',
            'receiver_id' => '100',
            'receiver_name' => 'Admin',
            // Cash in hand is the vendor's (decision #17): the vendor pays, from any level.
            'payer_name' => trim($vendor->f_name.' '.$vendor->l_name),
            'payer_email' => $vendor->email,
            'payer_phone' => $vendor->phone,
            'amount' => $data['amount'] ?? null,
            'callback' => $data['callback'] ?? null,
            'attribute' => 'store_collect_cash_payments',
            'attribute_id' => $vendor->id,
        ]);
    }
    public function adjustWallet(mixed $vendorId): array
    {
        $wallet = app(StoreWalletService::class)->findOrNewForVendor($vendorId);
        $walletEarning = $wallet->total_earning - ($wallet->total_withdrawn + $wallet->pending_withdraw);

        // As StoreWalletService::adjust(): nothing to adjust against a zero or negative earning.
        if ($wallet->collected_cash == 0 || $walletEarning <= 0 || $walletEarning == $wallet->balance) {
            return ['status_code' => 201, 'message' => translate('Already adjusted')];
        }

        $isPartial = $wallet->collected_cash - $walletEarning > 0;
        $amount = $isPartial ? $walletEarning : $wallet->collected_cash;

        $wallet->total_withdrawn = $wallet->total_withdrawn + $amount;
        $wallet->collected_cash = $isPartial ? $wallet->collected_cash - $walletEarning : 0;
        $wallet->save();

        DB::table('withdraw_requests')->insert([
            'vendor_id' => $vendorId,
            'amount' => $amount,
            'transaction_note' => $isPartial ? 'Store_wallet_adjustment_partial' : 'Store_wallet_adjustment_full',
            'withdrawal_method_id' => null,
            'withdrawal_method_fields' => null,
            'approved' => 1,
            'type' => 'adjustment',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(VendorCashLimitService::class)->enforce($vendorId);

        return ['status_code' => 200, 'message' => translate('messages.Store wallet adjustment successfull')];
    }
    public function find(mixed $id, array $relations = []): ?Vendor
    {
        return Vendor::with($relations)->find($id);
    }
    private function findBy(string $column, mixed $value): ?Vendor
    {
        return Vendor::where($column, $value)->first();
    }
    /**
     * The profile's store, not the vendor: the counts and earnings used to run through the
     * vendor's relations, so every store of a multi-store vendor showed the same all-stores
     * totals (multi-store plan, decision #18). Earnings are the store wallet view's figures.
     */
    private function storeStats(mixed $storeId): array
    {
        $orders = fn () => Order::where('store_id', $storeId)->where('order_type', '!=', 'pos');
        $completed = fn () => $orders()->whereIn('order_status', ['refunded', 'delivered']);
        $earning = app(OrderTransactionService::class)->storeWalletSummary($storeId);

        return [
            'order_count' => $orders()->whereNotIn('order_status', ['canceled', 'failed'])->count(),
            'todays_order_count' => $completed()->whereDate('created_at', now())->count(),
            'this_week_order_count' => $completed()->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'this_month_order_count' => $completed()->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
            'total_earning' => $earning['total_earning'],
            'todays_earning' => $earning['todays_earning'],
            'this_week_earning' => $earning['this_week_earning'],
            'this_month_earning' => $earning['this_month_earning'],
        ];
    }
    private function serviceProviderStats(mixed $storeId): array
    {
        $bookings = fn () => DB::table('service_bookings')->where('provider_id', $storeId);
        $earning = fn () => DB::table(self::SERVICE_EARNING_TABLE)
            ->join('service_bookings', 'service_bookings.id', '=', 'booking_transactions.booking_id')
            ->where('booking_transactions.provider_id', $storeId);

        return [
            'order_count' => $bookings()->whereNotIn('booking_status', ['canceled', 'payment_failed'])->count(),
            'todays_order_count' => $bookings()->where('booking_status', 'completed')->whereDate('created_at', now())->count(),
            'this_week_order_count' => $bookings()->where('booking_status', 'completed')->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'this_month_order_count' => $bookings()->where('booking_status', 'completed')->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
            'total_earning' => (float) $earning()->sum('booking_transactions.store_amount'),
            'todays_earning' => (float) $earning()->whereDate('booking_transactions.created_at', now())->sum('booking_transactions.store_amount'),
            'this_week_earning' => (float) $earning()->whereBetween('booking_transactions.created_at', [now()->startOfWeek(), now()->endOfWeek()])->sum('booking_transactions.store_amount'),
            'this_month_earning' => (float) $earning()->whereMonth('booking_transactions.created_at', now()->month)->whereYear('booking_transactions.created_at', now()->year)->sum('booking_transactions.store_amount'),
        ];
    }
    /** A rental provider's: trips, and the store's share of each (trip_transactions), as the Business overview counts it. */
    private function rentalProviderStats(mixed $storeId): array
    {
        $trips = fn () => DB::table('trips')->where('provider_id', $storeId);
        $completed = fn () => $trips()->where('trip_status', 'completed');
        $earning = fn () => DB::table('trip_transactions')->where('trip_transactions.provider_id', $storeId);

        return [
            'order_count' => $trips()->whereNotIn('trip_status', ['canceled', 'payment_failed'])->count(),
            'todays_order_count' => $completed()->whereDate('created_at', now())->count(),
            'this_week_order_count' => $completed()->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'this_month_order_count' => $completed()->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year)->count(),
            'total_earning' => (float) $earning()->sum('trip_transactions.store_amount'),
            'todays_earning' => (float) $earning()->whereDate('trip_transactions.created_at', now())->sum('trip_transactions.store_amount'),
            'this_week_earning' => (float) $earning()->whereBetween('trip_transactions.created_at', [now()->startOfWeek(), now()->endOfWeek()])->sum('trip_transactions.store_amount'),
            'this_month_earning' => (float) $earning()->whereMonth('trip_transactions.created_at', now()->month)->whereYear('trip_transactions.created_at', now()->year)->sum('trip_transactions.store_amount'),
        ];
    }

    private function remainingUploads(mixed $store, mixed $application): int
    {
        if ($application->max_product === 'unlimited') {
            return -1;
        }

        $used = match (true) {
            $store?->module_type === 'rental' => $store?->vehicles()->count(),
            $store?->module_type === 'service' && service_addon_active() => $store?->services()->count(),
            default => $store?->items()->count(),
        };

        return max($application->max_product - $used, 0);
    }

    /** One vendor, or a 404 -- what the admin store-create screen answers for a bad vendor id. */
    public function adminFindOrFail(mixed $vendorId): Vendor
    {
        return Vendor::findOrFail($vendorId);
    }

    /** The id of the vendor an API token belongs to, or null. */
    public function idByAuthToken($token)
    {
        return Vendor::where('auth_token', $token)->value('id');
    }

    /** The first vendor row for this email, with no empty-email shortcut (the login screens look it up as typed). */
    public function firstByEmail(mixed $email): ?Vendor
    {
        return $this->findBy('email', $email);
    }
}
