<?php

namespace App\Services\Payment;

use App\Events\Store\StoreSubscriptionPurchased;
use App\CentralLogics\Helpers;
use App\Models\StoreSubscription;
use App\Library\Payer;
use App\Library\Payment as PaymentInfo;
use App\Library\Receiver;
use App\Models\BusinessSetting;
use App\Models\Item;
use App\Models\Store;
use App\Models\StoreWallet;
use App\Models\SubscriptionBillingAndRefundHistory;
use App\Models\SubscriptionPackage;
use App\Models\SubscriptionTransaction;
use App\Scopes\StoreScope;
use App\Services\Payment\PaymentLinkService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\Vehicle;
use Modules\Service\Entities\Service as ServiceEntity;

use App\Services\BaseService;
use App\Services\Payment\SubscriptionPackageService;
use App\Services\Payment\SubscriptionBillingAndRefundHistoryService;
use App\Services\Store\StoreWalletService;
use App\Services\Store\StoreService;
use App\Services\System\BusinessSettingService;
use Illuminate\Support\Facades\Log;
use App\Services\Vendor\VendorSettingsService;

class StoreSubscriptionService extends BaseService
{
    public function choosePlan(mixed $store, array $data): array
    {
        if (($data['business_plan'] ?? null) === 'commission') {
            $store->store_business_model = 'commission';
            $store->save();
            $this->deactivateForStore($store->id);

            return $this->planChosenPayload($store, 'commission');
        }

        $package = app(SubscriptionPackageService::class)->findWithTranslations($data['package_id'] ?? null);

        if (! $package) {
            return ['unresolved' => true];
        }

        $pendingBill = app(SubscriptionBillingAndRefundHistoryService::class)->pendingBillTotal($store->id);

        if (! in_array($data['payment_gateway'] ?? null, ['wallet', 'free_trial'], true)) {
            return ['redirect_link' => $this->generatePaymentLink(
                store_id: $store->id,
                package_id: $package->id,
                payment_gateway: $data['payment_gateway'] ?? null,
                payment_platform: $data['payment_platform'] ?? 'web',
                url: $data['callback'] ?? null,
                pending_bill: $pendingBill,
                type: $data['type'] ?? null
            )];
        }

        if (($data['payment_gateway'] ?? null) === 'wallet') {
            $wallet = app(StoreWalletService::class)->findOrNewForVendor($store->vendor_id);
            $balance = app(BusinessSettingService::class)->value('wallet_status', false) == 1 ? ($wallet->balance ?? 0) : 0;

            // Same rule as the web panel: the pending bill is charged with the plan (it used to be
            // marked paid here without leaving the wallet).
            if ($balance < $package->price + $pendingBill) {
                return ['insufficient_balance' => true];
            }

            if ($this->applyPlan(store_id: $store->id, package_id: $package->id, payment_method: 'wallet_payment_by_vendor',
                discount: 0, pending_bill: $pendingBill, reference: 'wallet_payment_by_vendor', type: $data['type'] ?? null) != false) {
                $wallet->total_withdrawn = ($wallet->total_withdrawn ?? 0) + $package->price + $pendingBill;
                $wallet->save();
            }
        }

        if (($data['payment_gateway'] ?? null) === 'free_trial') {
            // One trial per store. This endpoint renews and shifts the plan of a store that
            // already exists, so without the check a store could come back to it and take a
            // second trial after the first ran out. The panel's own plan step asks the same
            // question through StorePlanService::hasUsedFreeTrial().
            if (app(\App\Services\Store\StorePlanService::class)->hasUsedFreeTrial($store)) {
                return ['free_trial_already_used' => true];
            }

            $this->applyPlan(store_id: $store->id, package_id: $package->id, payment_method: 'free_trial',
                discount: 0, pending_bill: $pendingBill, reference: 'free_trial', type: 'new_join');
        }

        return $this->planChosenPayload($store, 'subscription');
    }

    public function cancel(array $filters = []): bool
    {
        return (bool) StoreSubscription::where([
            'id' => $filters['subscription_id'] ?? null,
            'store_id' => $filters['store_id'] ?? null,
        ])->update([
            'is_canceled' => 1,
            'canceled_by' => 'store',
        ]);
    }

    /** The store's current subscription with the package it is on. */
    public function findLatestForStore(mixed $storeId): mixed
    {
        return StoreSubscription::where('store_id', $storeId)->with(['package'])->latest()->first();
    }

    /**
     * Move a store off subscription billing and back onto commission.
     *
     * Takes the Store the caller has already resolved rather than an id, because the old panel
     * code looked the store up by the id in the URL **unscoped** while cancelling the subscriptions
     * of whichever store was signed in — two different stores in the same method. The caller now
     * resolves one store and passes it, so the two halves cannot disagree.
     */
    public function switchStoreToCommission(Store $store): void
    {
        $subscription = $store->store_sub;

        if ($store->store_business_model == 'subscription'
            && $subscription?->is_canceled === 0
            && $subscription?->is_trial === 0) {
            $this->calculateRefundAmount($store);
        }

        $store->store_business_model = 'commission';
        $store->item_section = 1;
        $store->save();

        StoreSubscription::where(['store_id' => $store->id])->update(['status' => 0]);
    }

    public function productLimitSummary(array $filters = []): array
    {
        $conditions = Helpers::subscriptionConditionsCheck(
            store_id: $filters['store_id'] ?? null,
            package_id: $filters['package_id'] ?? null
        );

        $disableItemCount = (int) data_get($conditions, 'disable_item_count', 0);

        $cashBacks = $this->refundPreview($filters);

        return [
            'disable_item_count' => max(0, $disableItemCount),
            'back_amount' => (float) data_get($cashBacks, 'back_amount', 0),
            'days' => (int) data_get($cashBacks, 'days', 0),
        ];
    }

    public function closeExpired(mixed $currentDate): int
    {
        return StoreSubscription::withoutGlobalScopes()
            ->where('status', 1)
            ->whereDate('expiry_date', '<=', $currentDate)
            ->update(['status' => 0]);
    }

    private function planChosenPayload(mixed $store, string $model): array
    {
        return [
            'store_business_model' => $model,
            'logo' => $store->logo,
            'message' => translate('messages.Application placed successfully'),
        ];
    }

    private function deactivateForStore(mixed $storeId): void
    {
        StoreSubscription::where(['store_id' => $storeId])->update(['status' => 0]);
    }

    private function refundPreview(array $filters): array
    {
        $store = app(StoreService::class)->findWithSubscriptionRelations($filters['store_id'] ?? null, ['store_sub_update_application']);

        $application = $store?->store_sub_update_application;

        $eligible = $store
            && $store->store_business_model === 'subscription'
            && $application
            && (int) $application->status === 1
            && (int) $application->is_canceled === 0
            && (int) $application->is_trial === 0
            && $application->package_id != ($filters['package_id'] ?? null);

        return $eligible
            ? (array) Helpers::calculateSubscriptionRefundAmount(store: $store, return_data: true)
            : [];
    }

    public function conditionsCheck($store_id, $package_id)
    {
        $store = Store::findOrFail($store_id);
        $package = SubscriptionPackage::withoutGlobalScope('translate')->with('translations')->find($package_id);
        if (! $package) {
            return null;
        }
        if ($store->module_type == 'rental') {
            $total_food = $store->vehicles()->count();
        } elseif ($store->module_type == 'service') {
            $total_food = $store->services()->count();
        } else {
            $total_food = $store->items()->withoutGlobalScope(StoreScope::class)->count();
        }
        if ($package->max_product != 'unlimited' && $total_food >= $package->max_product) {
            return ['disable_item_count' => $total_food - $package->max_product];
        }

        return null;
    }

    public function applyPlan($store_id, $package_id, $payment_method, $discount = 0, $pending_bill = 0, $reference = null, $type = null)
    {
        $store = Store::find($store_id);
        $package = SubscriptionPackage::withoutGlobalScope('translate')->with('translations')->find($package_id);
        $add_days = 0;
        $add_orders = 0;

        try {
            $store_subscription = $store->store_sub;
            $store_old_subscription = $store->store_sub_update_application;
            if (isset($store_subscription) && $type == 'renew') {
                $store_subscription->total_package_renewed = $store_subscription->total_package_renewed + 1;

                $day_left = $store_subscription->expiry_date_parsed->format('Y-m-d');
                if (Carbon::now()->diffInDays($day_left, false) > 0 && $store_subscription->is_canceled != 1) {
                    $add_days = Carbon::now()->subDays(1)->diffInDays($day_left, false);
                }
                if ($store_subscription->max_order != 'unlimited' && $store_subscription->max_order > 0) {
                    $add_orders = $store_subscription->max_order;
                }

            } elseif ($store_old_subscription && $store_old_subscription->package_id == $package->id && $type == 'renew') {
                $store_subscription = $store_old_subscription;
                $store_subscription->total_package_renewed = $store_subscription->total_package_renewed + 1;
            } else {
                $this->calculateRefundAmount($store);
                StoreSubscription::where('store_id', $store->id)->update([
                    'status' => 0,
                ]);
                $store_subscription = new StoreSubscription;
                $store_subscription->total_package_renewed = 0;

            }

            $store_subscription->is_trial = 0;
            $store_subscription->renewed_at = now();
            $store_subscription->package_id = $package->id;
            $store_subscription->store_id = $store->id;
            if ($payment_method == 'free_trial') {

                $free_trial_period = (int) Helpers::get_business_settings('subscription_free_trial_days') ?? 1;

                $store_subscription->expiry_date = Carbon::now()->addDays($free_trial_period)->format('Y-m-d');
                $store_subscription->validity = $free_trial_period;
            } else {
                $store_subscription->expiry_date = Carbon::now()->addDays((int) ($package->validity + $add_days))->format('Y-m-d');
                $store_subscription->validity = $package->validity + $add_days;
            }
            if ($package->max_order != 'unlimited') {
                $store_subscription->max_order = $package->max_order + $add_orders;
            } else {
                $store_subscription->max_order = $package->max_order;
            }

            $store_subscription->max_product = $package->max_product;
            $store_subscription->pos = $package->pos;
            $store_subscription->mobile_app = $package->mobile_app;
            $store_subscription->chat = $package->chat;
            $store_subscription->review = $package->review;
            $store_subscription->self_delivery = $package->self_delivery;
            $store_subscription->is_canceled = 0;
            $store_subscription->canceled_by = 'none';

            // A store awaiting approval holds the plan without running it: no expiry until the
            // admin approves, when StoreApprovalService starts the period (multi-store plan,
            // decision #15). Before, only a 'new_join' purchase was held; any other type switched
            // a pending store on.
            if (! $store->isApproved()) {
                $store->status = 0;
                $store_subscription->status = 0;
                $store_subscription->expiry_date = null;
            } else {
                // A store the cash-in-hand limit or the vendor switch is holding stays off.
                if (! $store->suspended_for_cash && ! $store->paused_by_vendor) {
                    $store->status = 1;
                }
                $store_subscription->status = 1;
            }

            if ($store->free_delivery == 1 && $package->self_delivery == 1) {
                $store->free_delivery = 1;
            } else {
                $store->free_delivery = 0;
                $store->coupon()->where('created_by', 'vendor')->where('coupon_type', 'free_delivery')->delete();
            }

            // item_section, pos_system, reviews_section and self_delivery_system used to be forced
            // on here; they are the vendor's switches now and are re-applied after the save.
            // Self delivery is the exception: it is a store switch again, and the plan only permits
            // it, so moving onto a plan that includes it turns it on. Renewing the same plan keeps
            // whatever the admin set.
            if ($package->self_delivery == 1 && ($store->store_business_model !== 'subscription' || (int) $store->package_id !== (int) $package->id)) {
                $store->self_delivery_system = 1;
            }

            $store->package_id = $package->id;
            $store->store_business_model = 'subscription';

            $subscription_transaction = new SubscriptionTransaction;

            $subscription_transaction->package_id = $package->id;
            $subscription_transaction->store_id = $store->id;
            $subscription_transaction->price = $package->price;

            $subscription_transaction->validity = $package->validity;
            $subscription_transaction->paid_amount = $package->price - (($package->price * $discount) / 100) + $pending_bill;

            $subscription_transaction->payment_status = 'success';
            $subscription_transaction->created_by = in_array($payment_method, ['wallet_payment_by_admin', 'manual_payment_by_admin', 'plan_shift_by_admin']) ? 'Admin' : 'Store';

            if ($payment_method == 'free_trial') {
                $subscription_transaction->validity = $free_trial_period;
                $subscription_transaction->paid_amount = 0;
                $subscription_transaction->is_trial = 1;
                $store_subscription->is_trial = 1;
            } elseif ($payment_method == 'pay_now') {
                $subscription_transaction->payment_status = 'on_hold';
                $subscription_transaction->transaction_status = 0;
                $store_subscription->status = 0;
            }

            $subscription_transaction->payment_method = $payment_method;
            $subscription_transaction->reference = $reference ?? null;
            $subscription_transaction->discount = $discount ?? 0;
            if (in_array($type, ['renew', 'free_trial'])) {
                $subscription_transaction->plan_type = $type;
            } elseif (StoreSubscription::where('store_id', $store->id)->where('is_trial', 0)->count() > 0 || $reference == 'plan_shift_by_admin') {
                $subscription_transaction->plan_type = 'new_plan';
            }

            $subscription_transaction->package_details = [
                'pos' => $package->pos,
                'review' => $package->review,
                'self_delivery' => $package->self_delivery,
                'chat' => $package->chat,
                'mobile_app' => $package->mobile_app,
                'max_order' => $package->max_order,
                'max_product' => $package->max_product,
            ];
            DB::beginTransaction();
            $store->save();
            $subscription_transaction->save();
            $store_subscription->save();
            DB::commit();
            $subscription_transaction->store_subscription_id = $store_subscription->id;
            $subscription_transaction->save();
            app(VendorSettingsService::class)->applyToStore($store);

            SubscriptionBillingAndRefundHistory::where([
                'store_id' => $store->id,
                'transaction_type' => 'pending_bill',
                'is_success' => 0,
            ])->update([
                'is_success' => 1,
                'reference' => 'payment_via_'.$payment_method.' _transaction_id_'.$subscription_transaction->id,
            ]);

            if ($reference == 'plan_shift_by_admin') {
                $billing = new SubscriptionBillingAndRefundHistory;
                $billing->store_id = $store->id;
                $billing->subscription_id = $store_subscription->id;
                $billing->package_id = $store_subscription->package_id;
                $billing->transaction_type = 'pending_bill';
                $billing->is_success = 0;
                $billing->amount = $package->price;
                $billing->save();
            }

        } catch (\Exception $e) {
            DB::rollBack();
            info(["line___{$e->getLine()}", $e->getMessage()]);

            return false;
        }

        if (data_get($this->conditionsCheck(store_id: $store->id, package_id: $package->id), 'disable_item_count') > 0) {
            $disable_item_count = data_get($this->conditionsCheck(store_id: $store->id, package_id: $package->id), 'disable_item_count');
            $store->item_section = 0;
            $store->save();
            if ($store->module_type == 'rental') {
                Vehicle::where('provider_id', $store->id)->oldest()->take($disable_item_count)->update([
                    'status' => 0,
                ]);
            } elseif ($store->module_type == 'service' && service_addon_active()) {
                ServiceEntity::where('store_id', $store->id)->oldest()->take($disable_item_count)->update([
                    'status' => 0,
                ]);
            } else {
                Item::where('store_id', $store->id)->oldest()->take($disable_item_count)->update([
                    'status' => 0,
                ]);
            }
        }

        if (! (in_array($payment_method, ['manual_payment_by_admin', 'plan_shift_by_admin']) && $store_old_subscription == null)) {
            try {
                StoreSubscriptionPurchased::dispatch($store, (string) $type, $subscription_transaction);
            } catch (\Exception $exception) {
                Log::error('payment.store_subscription_service.send_plan_notifications_failed', [
                    'error' => $exception->getMessage(),
                    'file' => $exception->getFile().':'.$exception->getLine(),
                ]);
            }
        }

        return $subscription_transaction->id;
    }

    public function generatePaymentLink($store_id, $package_id, $payment_gateway, $url, $pending_bill = 0, $type = 'payment', $payment_platform = 'web')
    {
        $store = Store::where('id', $store_id)->first();
        $package = SubscriptionPackage::where('id', $package_id)->first();
        $type == null ? 'payment' : $type;

        $payer = new Payer(
            $store->name,
            $store->email,
            $store->phone,
            ''
        );
        $store_logo = BusinessSetting::where(['key' => 'logo'])->first();
        $additional_data = [
            'business_name' => Helpers::get_business_settings('business_name'),
            'business_logo' => Helpers::get_full_url('business', $store_logo?->value, $store_logo?->storage[0]?->value ?? 'public'),
        ];
        $payment_info = new PaymentInfo(
            success_hook: 'sub_success',
            failure_hook: 'sub_fail',
            currency_code: Helpers::currency_code(),
            payment_method: $payment_gateway,
            payment_platform: $payment_platform,
            payer_id: $store->id,
            receiver_id: $package->id,
            additional_data: $additional_data,
            payment_amount: $package->price + $pending_bill,
            external_redirect_link: $url,
            attribute: 'store_subscription_'.$type,
            attribute_id: $package->id,
        );
        $receiver_info = new Receiver('Admin', 'example.png');
        $redirect_link = PaymentLinkService::generateLink($payer, $payment_info, $receiver_info);

        return $redirect_link;
    }

    /**
     * What to tell a vendor a gateway sent back to the subscription page without a plan.
     *
     * The payment layer redirects to the page it was given with `?flag=fail|cancel` and a `token`
     * (base64 of `payment_method=..&&attribute_id=..&&transaction_reference=..`). Nothing else comes
     * back: no reason is stored on the payment request and none is in the redirect, so the only
     * honest distinction is "the gateway did not confirm it" against "it was cancelled" (QA
     * Vendor-67 -- a paid-looking SSLCommerz payment that never reached the plan, and a page that
     * said nothing about it).
     *
     * The failed copy deliberately does not say the vendor was not charged: that is exactly the case
     * that was reported. It says the plan is unchanged and what to do if money left the account.
     *
     * Everything in the query string is the visitor's own, so it is treated as a hint and never as
     * a fact: a bad or missing token drops the detail rows and leaves the notice, and anything that
     * is not exactly `fail` or `cancel` shows nothing.
     *
     * @return array{title: string, subtitle: string, reason: string, rows: array<int, array{label: string, value: string}>, advice: string}|null
     */
    public function paymentReturnNotice(mixed $flag, mixed $token): ?array
    {
        if (! is_string($flag) || ! in_array($flag, ['fail', 'cancel'], true)) {
            return null;
        }

        $details = $this->returnedPaymentDetails($token);
        $package = is_numeric($details['attribute_id'] ?? null) ? SubscriptionPackage::find((int) $details['attribute_id']) : null;
        $method = $details['payment_method'] ?? '';

        $rows = array_values(array_filter([
            $package ? ['label' => translate('Plan'), 'value' => (string) $package->package_name] : null,
            preg_match('/^[a-z0-9_]+$/', $method) ? ['label' => translate('Payment method'), 'value' => Str::headline($method)] : null,
        ]));

        $failed = $flag === 'fail';

        return [
            'title' => $failed ? translate('Payment failed') : translate('Payment cancelled'),
            'subtitle' => translate('Your plan has not been changed'),
            'reason' => $failed
                ? translate('The payment gateway did not confirm this payment, so it could not be completed.')
                : translate('The payment was cancelled before it was completed.'),
            'rows' => $rows,
            'advice' => $failed
                ? translate('Please try again or choose another payment method. If money was taken from your account, contact the admin and share the details above.')
                : translate('You can try again whenever you are ready.'),
        ];
    }

    /**
     * The `token` as a key/value map, or an empty map when it cannot be read.
     *
     * The gateway appends the token without url-encoding it, so any `+` in the base64 arrives as a
     * space and is put back before decoding. Decoding is strict, so a corrupted token is an empty map
     * rather than a string of junk.
     *
     * @return array<string, string>
     */
    private function returnedPaymentDetails(mixed $token): array
    {
        if (! is_string($token) || $token === '') {
            return [];
        }

        $decoded = base64_decode(strtr($token, ' ', '+'), true);

        if ($decoded === false) {
            return [];
        }

        $details = [];

        foreach (explode('&&', $decoded) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $details[$key] = $value;
        }

        return $details;
    }

    /**
     * A paid plan bought for a store that never got approved goes back, in full, to the vendor's
     * wallet (multi-store plan, decision #14). The plan row is cancelled, so a second deny or a
     * later delete does not refund it again.
     */
    public function refundHeldPlan(Store $store): float
    {
        // On an approved store a status-0 row is usually an old plan it moved on from; only one
        // with no expiry is still waiting.
        $held = StoreSubscription::where('store_id', $store->id)->where('status', 0)
            ->where('is_canceled', 0)->where('is_trial', 0)
            ->when($store->isApproved(), fn ($query) => $query->whereNull('expiry_date'))
            ->latest('id')->first();
        $paid = $held ? SubscriptionTransaction::where('store_subscription_id', $held->id)
            ->where('payment_status', 'success')->where('paid_amount', '>', 0)->latest('id')->first() : null;

        if (! $paid) {
            return 0;
        }

        DB::transaction(function () use ($store, $held, $paid) {
            $wallet = StoreWallet::firstOrNew(['vendor_id' => $store->vendor_id]);
            $wallet->total_earning = $wallet->total_earning + $paid->paid_amount;
            $wallet->save();

            SubscriptionBillingAndRefundHistory::create([
                'store_id' => $store->id,
                'subscription_id' => $held->id,
                'package_id' => $held->package_id,
                'transaction_type' => 'refund',
                'is_success' => 1,
                'amount' => $paid->paid_amount,
                'reference' => 'store_not_approved',
            ]);

            $held->forceFill(['is_canceled' => 1, 'canceled_by' => 'admin'])->save();
        });

        return (float) $paid->paid_amount;
    }

    /**
     * Before a store is deleted: a plan still awaiting approval comes back in full, a running one
     * pro-rated by the days left (decision #16, the same rule as switching to commission).
     */
    public function refundOnRemoval(Store $store): void
    {
        if ($this->refundHeldPlan($store) > 0) {
            return;
        }

        if ($store->store_business_model === 'subscription') {
            $this->calculateRefundAmount($store);
        }
    }

    public function calculateRefundAmount($store, $return_data = null)
    {
        $store?->loadMissing(['store_sub', 'store_sub_trans']);

        $store_subscription = $store->store_sub;
        if ($store_subscription && $store_subscription?->is_canceled === 0 && $store_subscription?->is_trial === 0) {
            $day_left = $store_subscription->expiry_date_parsed->format('Y-m-d');
            if (Carbon::now()->diffInDays($day_left, false) > 0) {
                $add_days = Carbon::now()->diffInDays($day_left, false);
                $validity = $store_subscription?->validity;
                $subscription_usage_max_time = Helpers::get_business_settings('subscription_usage_max_time') ?? 50;
                $subscription_usage_max_time = ($validity * $subscription_usage_max_time) / 100;

                if (($validity - $add_days) < $subscription_usage_max_time) {
                    $per_day = $store->store_sub_trans->price / $store->store_sub_trans->validity;
                    $back_amount = $per_day * $add_days;

                    if ($return_data == true) {
                        return ['back_amount' => $back_amount, 'days' => $add_days];
                    }

                    $vendorWallet = StoreWallet::firstOrNew(
                        ['vendor_id' => $store->vendor_id]
                    );
                    $vendorWallet->total_earning = $vendorWallet->total_earning + $back_amount;
                    $vendorWallet->save();

                    $refund = new SubscriptionBillingAndRefundHistory;
                    $refund->store_id = $store->id;
                    $refund->subscription_id = $store_subscription->id;
                    $refund->package_id = $store_subscription->package_id;
                    $refund->transaction_type = 'refund';
                    $refund->is_success = 1;
                    $refund->amount = $back_amount;
                    $refund->reference = 'validity_left_'.$add_days;
                    $refund->save();

                }
            }

        }

        // Asked for the figures (`$return_data`), nothing to credit means an empty answer, not
        // `true`. The credit is only given when the old plan has been used for less than the
        // allowed share of its validity, so most plan changes land here -- and the vendor
        // controller's `cashBacks(): array` crashed on the `true` every time (a TypeError on
        // change/renew once the plan was past that point, or on the last day of a short one). The
        // write mode, which three callers use and ignore the result of, keeps returning `true`.
        return $return_data == true ? [] : true;
    }

    // ================================================================= the admin panel
    //
    // The subscriber screens of `Admin\Subscription\SubscriptionController` (doc section 73).

    /**
     * Which stores the chosen module tab shows.
     *
     * **Not** `SubscriptionPackageService::adminModuleType()`. That one returns `all` and matches
     * `subscription_packages.module_type`, where `all` is a stored value. This one returns `order`
     * and matches the *store's* module, where `order` means "every module that is not rental or
     * service" -- there is no module of type `order`. Same query string, two vocabularies.
     */
    public function adminModuleFilter(mixed $module): string
    {
        if (($module == 1 || $module === 'rental') && addon_published_status('Rental')) {
            return 'rental';
        }

        if ($module === 'service' && addon_published_status('Service')) {
            return 'service';
        }

        return 'order';
    }

    /**
     * Constrain a store query to the chosen module tab.
     */
    public function adminModuleScope(string $moduleFilter): callable
    {
        return function ($query) use ($moduleFilter) {
            $query->whereHas('module', function ($q) use ($moduleFilter) {
                if ($moduleFilter === 'rental') {
                    $q->where('module_type', 'rental');
                } elseif ($moduleFilter === 'service') {
                    $q->where('module_type', 'service');
                } else {
                    $q->whereNotIn('module_type', ['rental', 'service']);
                }
            });
        };
    }

    /**
     * The subscriber list and its export shared this whole chain.
     *
     * `cancaled` is spelled that way in the query string -- it is what the screen sends, so it is
     * what is matched. The search covers the store's name and its current package's name; the guard
     * is `$search` itself, so a search for `0` skips the filter.
     */
    private function adminSubscriberQuery(Request $request, callable $moduleScope)
    {
        $search = $request['search'];
        $key = explode(' ', $search ?? '');
        $type = $request->subscription_type;

        return Store::query()
            ->when(true, $moduleScope)
            ->whereIn('store_business_model', ['subscription', 'unsubscribed'])
            ->when($search, function ($query) use ($key) {
                $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->Where('name', 'like', "%{$value}%");
                    }
                    $q->orWhereHas('store_sub_update_application.package', function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->where('package_name', 'like', "%{$value}%");
                        }
                    });
                });
            })
            ->when(isset($request->zone_id) && is_numeric($request->zone_id), fn ($q) => $q->where('zone_id', $request->zone_id))
            ->when(isset($type) && $type == 'active', fn ($q) => $q->whereHas('store_sub_update_application', fn ($q) => $q->where('status', 1)))
            ->when(isset($type) && $type == 'expired', fn ($q) => $q->whereHas('store_sub_update_application', fn ($q) => $q->where('status', 0)))
            ->when(isset($type) && $type == 'cancaled', fn ($q) => $q->whereHas('store_sub_update_application', fn ($q) => $q->where('is_canceled', 1)))
            ->when(isset($type) && $type == 'free_trial', fn ($q) => $q->whereHas('store_sub_update_application', fn ($q) => $q->where('is_trial', 1)));
    }

    /**
     * The subscriber list.
     *
     * `has('store_sub_update_application')` and `approved()` are on the screen but not on the
     * export -- the export is `approved()` only. Left as it was; the two lists can differ.
     */
    public function adminSubscriberList(Request $request, callable $moduleScope)
    {
        return $this->adminSubscriberQuery($request, $moduleScope)
            ->withStorage()->has('store_sub_update_application')->approved()
            ->with(['store_sub_update_application.package', 'vendor', 'zone:id,name', 'module:id,module_name'])
            ->withCount('store_all_sub_trans')
            ->withSum(['store_all_sub_trans as store_sub_paid_total' => fn ($query) => $query->where('is_trial', 0)], 'paid_amount')
            ->latest()->paginate(config('default_pagination'));
    }

    public function adminSubscriberExportRows(Request $request, callable $moduleScope)
    {
        return $this->adminSubscriberQuery($request, $moduleScope)
            ->approved()
            ->with(['store_sub_update_application.package', 'vendor'])
            ->withCount('store_all_sub_trans')
            ->latest()->get();
    }

    /**
     * The cards above the subscriber list.
     *
     * Counted distinct by store, and only for stores whose vendor is enabled. "Expired" is counted
     * differently from the other two: it is stores on `unsubscribed` with no active subscription
     * row at all, which is why it comes from its own query rather than the same `selectRaw`.
     */
    public function adminSubscriberStats(Request $request, callable $moduleScope): array
    {
        $warningDays = (int) Helpers::get_business_settings('subscription_deadline_warning_days', false) ?? 7;
        $zoned = fn ($query) => $query->when(isset($request->zone_id) && is_numeric($request->zone_id),
            fn ($q) => $q->where('zone_id', $request->zone_id));

        $totalSubscribers = StoreSubscription::whereHas('store', function ($query) use ($zoned, $moduleScope) {
            $query->whereIn('store_business_model', ['subscription', 'unsubscribed']);
            $zoned($query);
            $query->when(true, $moduleScope);
        })
            ->whereHas('store.vendor', fn ($query) => $query->where('status', 1))
            ->selectRaw('COUNT(DISTINCT store_id) AS total_subscribers,
        COUNT(DISTINCT CASE WHEN status = 1 THEN store_id END) AS active_subscriptions,
        COUNT(DISTINCT CASE WHEN status = 1 AND expiry_date <= ? THEN store_id END) AS expired_soon',
                [Carbon::today()->addDays($warningDays)])
            ->first();

        $inactive = Store::has('store_sub_update_application')
            ->whereIn('store_business_model', ['unsubscribed'])
            ->when(true, $moduleScope)
            ->when(is_numeric($request->zone_id), fn ($query) => $query->where('zone_id', $request->zone_id))
            ->whereDoesntHave('store_sub_update_application', fn ($query) => $query->where('status', '1'))
            ->count();

        $totals = SubscriptionTransaction::whereHas('store.vendor', fn ($query) => $query->where('status', 1))
            ->whereHas('store', function ($q) use ($moduleScope) {
                $q->whereIn('store_business_model', ['subscription', 'unsubscribed'])->when(true, $moduleScope);
            })
            ->where('is_trial', 0)
            ->when(isset($request->zone_id) && is_numeric($request->zone_id),
                fn ($query) => $query->whereHas('store', fn ($q) => $q->where('zone_id', $request->zone_id)))
            ->selectRaw('  COUNT(*) as total_transactions,
                SUM(paid_amount) as total_paid_amount,
                SUM(CASE WHEN MONTH(created_at) = ? AND YEAR(created_at) = ? THEN paid_amount ELSE 0 END) as current_month_paid_amount ',
                [Carbon::now()->month, Carbon::now()->year])
            ->first();

        return [
            'total_subscribed_user' => $totalSubscribers['total_subscribers'],
            'active_subscription' => $totalSubscribers['active_subscriptions'],
            'expired_soon' => $totalSubscribers['expired_soon'],
            'expired_subscription' => $inactive,
            'total_transactions' => $totals['total_transactions'],
            'total_paid_amount' => $totals['total_paid_amount'],
            'current_month_paid_amount' => $totals['current_month_paid_amount'],
            'deadline_warning_days' => $warningDays,
        ];
    }

    /**
     * One subscriber's screen. `items_count` means a different relation per module, so it is loaded
     * after the fact rather than in the `withCount`.
     */
    public function adminFindSubscriber(mixed $id): ?Store
    {
        $store = Store::withStorage()->where('id', $id)->with([
            'store_sub_update_application.package', 'vendor.storage',
            'store_sub_update_application.last_transcations', 'module:id,module_type', 'store_sub',
        ])->withcount('items')->first();

        if (! $store) {
            return null;
        }

        if ($store->module_type == 'rental') {
            $store->loadCount('vehicles as items_count');
        } elseif ($store->module_type == 'service') {
            $store->loadCount('services as items_count');
        }

        return $store;
    }

    /**
     * Which package card the subscriber screen highlights.
     *
     * A store on commission highlights the first card; otherwise it is the position of its current
     * package plus one. The whole thing is wrapped because `$packages` can be empty and
     * `array_search` then returns false, which `1 +` turns into 1 -- the original caught that with
     * a `try` and fell back to 2, so that is kept.
     */
    public function adminHighlightIndex(Store $store, $packages): int
    {
        try {
            return $store->store_business_model == 'commission'
                ? 0
                : 1 + array_search($store?->store_sub_update_application?->package_id ?? 1, array_column($packages->toArray(), 'id'));
        } catch (\Throwable $th) {
            return 2;
        }
    }

    public function adminFindForWallet(mixed $id): ?Store
    {
        return Store::with(['vendor', 'module', 'store_sub', 'store_sub_update_application'])->where('id', $id)->first();
    }

    /**
     * Mark a store's subscription cancelled by the admin.
     *
     * Reports nothing: the update matches no rows for an id that is not there, and the caller
     * answers 200 either way. That false success is recorded in §14 with the others.
     */
    public function adminCancelSubscription(mixed $storeId, mixed $subscriptionId): void
    {
        StoreSubscription::where(['store_id' => $storeId, 'id' => $subscriptionId])->update([
            'is_canceled' => 1,
            'canceled_by' => 'admin',
        ]);
    }

    /**
     * What the "shift to this package" modal needs.
     *
     * The item-count warning is only shown when the store would actually lose items *and* this is
     * a different package from the one it is on. The refund preview is only computed for a live,
     * non-trial, non-cancelled subscription moving to a different package -- otherwise there is
     * nothing to refund.
     */
    public function adminPackageViewData(Store $store, SubscriptionPackage $package): array
    {
        $subscription = StoreSubscription::where('store_id', $store->id)->with(['package'])->latest()->first();

        $disableItemCount = null;
        $conditions = $this->conditionsCheck($store->id, $package->id);
        if (data_get($conditions, 'disable_item_count') > 0 && (! $subscription || $package->id != $subscription->package_id)) {
            $disableItemCount = data_get($conditions, 'disable_item_count');
        }

        $cashBacks = [];
        if ($store->store_business_model == 'subscription' && $subscription->status == 1
            && $subscription->is_canceled == 0 && $subscription->is_trial == 0
            && $subscription->package_id != $package->id) {
            $cashBacks = $this->calculateRefundAmount($store, true);
        }

        return [
            'store_subscription' => $subscription,
            'disable_item_count' => $disableItemCount,
            'cash_backs' => $cashBacks,
        ];
    }

    /**
     * Buy or renew a package for a store from the admin side.
     *
     * **Not** `choosePlan()`: that is the vendor buying for themselves. Here the admin either
     * charges the store's own wallet or records the payment as taken outside the system; a real
     * gateway is handled by the caller, which has to redirect off-site.
     *
     * The wallet branch checks the balance covers price **plus any pending bill**, and only adds to
     * `total_withdrawn` when the plan actually applied.
     *
     * @return array{ok: bool, insufficient?: bool}
     */
    public function adminBuyPackage(Store $store, SubscriptionPackage $package, string $gateway, mixed $type, float $pendingBill): array
    {
        if ($gateway === 'wallet') {
            $wallet = StoreWallet::firstOrNew(['vendor_id' => $store->vendor_id]);
            $balance = Helpers::get_business_settings('wallet_status', false) == 1 ? $wallet?->balance ?? 0 : 0;

            if ($balance < ($package?->price + $pendingBill)) {
                return ['ok' => false, 'insufficient' => true];
            }

            $applied = $this->applyPlan(
                store_id: $store->id, package_id: $package->id, payment_method: 'wallet_payment_by_admin',
                discount: 0, pending_bill: $pendingBill, reference: 'wallet_payment_by_admin', type: $type,
            );

            if ($applied != false) {
                $wallet->total_withdrawn = $wallet?->total_withdrawn + $package->price + $pendingBill;
                $wallet?->save();
            }

            return ['ok' => $applied != false];
        }

        $applied = $this->applyPlan(
            store_id: $store->id, package_id: $package->id, payment_method: 'manual_payment_by_admin',
            discount: 0, pending_bill: $pendingBill, reference: 'manual_payment_by_admin', type: $type,
        );

        return ['ok' => $applied != false];
    }

    /** Whether any store is still on an active subscription -- the switch-away guard. */
    public function hasActiveSubscriber(): bool
    {
        return StoreSubscription::where('status', 1)->exists();
    }
}
