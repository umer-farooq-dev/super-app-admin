<?php

namespace App\Http\Middleware;

use App\Support\ApiEnvelope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Support\Vendor\StoreContext;

class VendorTokenIsValid
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $token = (string) $request->bearerToken();
        if(strlen($token)<1)
        {
            return response()->json(
                ApiEnvelope::make(config('response.unauthorized_401'), null, ApiEnvelope::singleError('auth-001', 'Unauthorized.')),
                401
            );
        }
        if (!$request->hasHeader('vendorType')) {
            $errors = [];
            array_push($errors, ['code' => 'vendor_type', 'message' => translate('messages.Vendor type required')]);
            return response()->json(ApiEnvelope::make(config('response.forbidden_403'), null, $errors), 403);
        }
        $vendor_type= $request->header('vendorType');
        if($vendor_type == 'owner'){
            $vendor = Vendor::where('auth_token', $token)->first();
            if(!isset($vendor))
            {
                return response()->json(
                    ApiEnvelope::make(config('response.unauthorized_401'), null, ApiEnvelope::singleError('auth-001', 'Unauthorized.')),
                    401
                );
            }
            $vendor->loadMissing(['stores.module.storage', 'stores.storage', 'stores.store_sub', 'stores.store_sub_update_application', 'stores.discount', 'wallet']);
            // A vendor with no store yet has the Business level to add one (multi-store plan,
            // Phase 7); the store check below keeps them out of everything else.
            $request['vendor']=$vendor;
            StoreContext::useApiActor($vendor, null, $request->header(StoreContext::HEADER));
        }elseif($vendor_type == 'employee'){
            $vendor = VendorEmployee::where('auth_token', $token)->first();
            if(!isset($vendor))
            {
                return response()->json(
                    ApiEnvelope::make(config('response.unauthorized_401'), null, ApiEnvelope::singleError('auth-001', 'Unauthorized.')),
                    401
                );
            }
            if(!isset($vendor->vendor) || $vendor->vendor->stores->isEmpty())
            {
                return response()->json(
                    ApiEnvelope::make(config('response.unauthorized_401'), null, ApiEnvelope::singleError('auth-001', 'Unauthorized.')),
                    401
                );
            }
            $request['vendor']=$vendor->vendor;
            $request['vendor_employee']=$vendor;
            // The employee's own store — this used to fall through to the owner's first store,
            // so an employee of one store read and wrote another.
            StoreContext::useApiActor($vendor->vendor, $vendor, $request->header(StoreContext::HEADER));
        }else{
            // Any other vendorType used to fall through to $next() with no vendor resolved at
            // all -- a made-up header and any non-empty token reached every vendor endpoint, and
            // those that skip a store filter when the store is null acted on every store.
            return response()->json(
                ApiEnvelope::make(config('response.unauthorized_401'), null, ApiEnvelope::singleError('auth-001', 'Unauthorized.')),
                401
            );
        }

        // A store named in the header must be one this token may work in.
        $requested = $request->header(StoreContext::HEADER);
        if ($requested !== null && $requested !== '' && ! StoreContext::canAccess($requested)) {
            return $this->refuse('store', translate('messages.You can not access this store'));
        }

        // The Business level and the vendor-wide endpoints need no store (multi-store plan,
        // Phase 7); an employee reaches the Business level only with its permission.
        if ($request->is(...self::VENDOR_LEVEL_PATHS)) {
            // Every signed-in vendor actor needs the account/profile header and their vendor's
            // store switcher in the app. These reads must not require access to the Business
            // workspace; mutations remain guarded by their own feature permission on the route.
            $publicBusinessRead = $request->isMethod('GET')
                && $request->is(
                    'api/v1/vendor/business/profile',
                    'api/v1/vendor/business/my-stores',
                );

            if ($request->is('api/v1/vendor/business*')
                && ! $publicBusinessRead
                && ! StoreContext::canUseBusiness()) {
                return $this->refuse('business', translate('messages.You can not access this page'));
            }

            if ($store = StoreContext::store()) {
                Config::set('module.current_module_data', $store->module);
            }

            return $next($request);
        }

        // Every other endpoint is about one store: the header's, else the owner's first approved
        // one and an employee's own — and it must be approved (decision #28), bar item
        // management, which a store under review keeps as it does in the panel.
        $store = StoreContext::store();
        if (! $store) {
            return $this->refuse('store', translate('messages.You can not access this store'));
        }
        if (! $store->isApproved() && ! $request->is(...self::STORE_REVIEW_PATHS)) {
            return $this->refuse('store_under_review', translate('messages.This store is under review'));
        }

        Config::set('module.current_module_data', $store->module);

        return $next($request);
    }

    /** Endpoints about the vendor as a whole, reachable with no (approved) store. */
    private const VENDOR_LEVEL_PATHS = [
        'api/v1/vendor/business*', 'api/v1/vendor/update-fcm-token', 'api/v1/vendor/notifications',
        'api/v1/vendor/message*', 'api/v1/vendor/get-withdraw-list', 'api/v1/vendor/request-withdraw',
        'api/v1/vendor/withdraw-method*', 'api/v1/vendor/get-withdraw-method-list', 'api/v1/vendor/make-collected-cash-payment',
        'api/v1/vendor/make-wallet-adjustment', 'api/v1/vendor/wallet-payment-list', 'api/v1/vendor/remove-account',
        'api/v1/vendor/update-profile', 'api/v1/vendor/profile',
        'api/v1/vendor/earning-report', 'api/v1/vendor/get-expense', 'api/v1/vendor/get-tax-report', 'api/v1/vendor/get-disbursement-report',
        // Couriers, servicemen and drivers are the vendor's, managed at the Business level (decision #33).
        'api/v1/vendor/delivery-man*', 'api/v1/vendor/serviceman*', 'api/v1/rental/vendor/driver*',
    ];

    /**
     * What a store under review still opens -- the app's side of VendorMiddleware's
     * STORE_REVIEW_ROUTES: item management, for a rental provider vehicle management, for a
     * service provider service management, with the lists their forms need. Reviews, orders,
     * promotions and setup wait for the admin's decision, so the item paths are named one by one
     * to leave `item/reviews` and `item/reply-update` out.
     */
    private const STORE_REVIEW_PATHS = [
        'api/v1/vendor/get-items-list', 'api/v1/vendor/item/store', 'api/v1/vendor/item/update',
        'api/v1/vendor/item/delete', 'api/v1/vendor/item/status', 'api/v1/vendor/item/details/*',
        'api/v1/vendor/item/search', 'api/v1/vendor/item/recommended', 'api/v1/vendor/item/organic',
        'api/v1/vendor/item/gallery', 'api/v1/vendor/item/pending/*', 'api/v1/vendor/item/requested/*',
        'api/v1/vendor/item/stock-*', 'api/v1/vendor/unit', 'api/v1/vendor/attributes',
        'api/v1/vendor/addon*', 'api/v1/vendor/categories*', 'api/v1/vendor/store-category*', 'api/v1/ai/*',
        // Rental
        'api/v1/rental/vendor/vehicle/list', 'api/v1/rental/vendor/vehicle/edit/*', 'api/v1/rental/vendor/vehicle/create',
        'api/v1/rental/vendor/vehicle/update/*', 'api/v1/rental/vendor/vehicle/details/*', 'api/v1/rental/vendor/vehicle/status/*',
        'api/v1/rental/vendor/vehicle/new-tag/*', 'api/v1/rental/vendor/vehicle/delete/*', 'api/v1/rental/vendor/vehicle/ai/*',
        'api/v1/rental/vendor/category/list', 'api/v1/rental/vendor/brand/list',
        // The vehicle form reads which rental options and trip types may be priced from here.
        'api/v1/rental/vendor/rental-config',
        // Service
        'api/v1/vendor/service/list', 'api/v1/vendor/service/store', 'api/v1/vendor/service/update/*',
        'api/v1/vendor/service/status/*', 'api/v1/vendor/service/delete/*', 'api/v1/vendor/service/details/*',
        'api/v1/vendor/service/pending-*', 'api/v1/vendor/service/gallery*', 'api/v1/vendor/service/bulk-*',
        'api/v1/vendor/service/categories/*', 'api/v1/vendor/service/faq/*', 'api/v1/vendor/service/store-category/*',
        'api/v1/vendor/service/ai/*',
    ];

    private function refuse(string $code, string $message)
    {
        return response()->json(
            ApiEnvelope::make(config('response.forbidden_403'), null, ApiEnvelope::singleError($code, $message)),
            403
        );
    }
}
