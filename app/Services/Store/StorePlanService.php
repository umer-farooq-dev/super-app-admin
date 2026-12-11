<?php

namespace App\Services\Store;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\SubscriptionPackage;
use App\Models\SubscriptionTransaction;
use App\Services\BaseService;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\System\BusinessSettingService;

/**
 * The plan step of a store the vendor adds (multi-store plan, decisions #12–#15), for the web
 * panel and the app alike: commission, or a package paid by free trial, wallet or a gateway.
 * Paid now, held until the admin approves, refunded if the store is denied.
 */
class StorePlanService extends BaseService
{
    /** What the plan step offers for this store. */
    public function options(Store $store): array
    {
        $settings = app(BusinessSettingService::class);

        return [
            'packages' => SubscriptionPackage::where('status', 1)->where('module_type', Helpers::subscriptionPackageType($store))->get(),
            'subscription_on' => (bool) Helpers::subscription_check(),
            'commission_on' => (bool) Helpers::commission_check(),
            'commission' => (float) ($store->comission ?? $settings->value('admin_commission')),
            // `status` is what the form draws the option from, so a store that has spent its
            // trial reads the same as a platform with the trial switched off: the option is not
            // offered. `used` is kept beside it so a screen can say WHY, rather than silently
            // dropping a card the vendor saw on their last store.
            'free_trial' => [
                'status' => (int) $settings->value('subscription_free_trial_status', false) === 1
                    && ! $this->hasUsedFreeTrial($store) ? 1 : 0,
                'used' => $this->hasUsedFreeTrial($store),
                'days' => (int) $settings->value('subscription_free_trial_days', false),
            ],
            'wallet_balance' => $settings->value('wallet_status', false) == 1
                ? (float) (app(StoreWalletService::class)->findOrNewForVendor($store->vendor_id)->balance ?? 0)
                : null,
            'payment_methods' => Helpers::getActivePaymentGateways(),
        ];
    }

    /**
     * Is this choice one the platform can accept? Checked BEFORE the store is created, so a
     * vendor who picks nothing, or a plan they cannot pay for, is turned back without leaving a
     * half-made store behind (multi-store plan, decision #12).
     *
     * The same conditions choose() enforces, asked of the choice alone. choose() still checks
     * them against the saved store, which is what actually guards the money.
     */
    public function validateChoice(Store $draft, ?string $plan, mixed $packageId, ?string $payment): ?string
    {
        if ($plan === 'commission') {
            return Helpers::commission_check() ? null : translate('messages.Choose a business plan');
        }

        $package = SubscriptionPackage::where('status', 1)
            ->where('module_type', Helpers::subscriptionPackageType($draft))
            ->find($packageId);

        if (! $package || ! Helpers::subscription_check()) {
            return translate('messages.Choose a business plan');
        }

        $settings = app(BusinessSettingService::class);

        if ($payment === 'free_trial') {
            if ($settings->value('subscription_free_trial_status', false) != 1) {
                return translate('messages.Free trial is not available');
            }

            return $this->hasUsedFreeTrial($draft)
                ? translate('messages.This store has already used its free trial')
                : null;
        }

        if ($payment === 'wallet') {
            $wallet = app(StoreWalletService::class)->findOrNewForVendor($draft->vendor_id);

            return $settings->value('wallet_status', false) == 1 && $wallet->balance >= $package->price
                ? null
                : translate('messages.Insufficient balance');
        }

        return $payment ? null : translate('messages.Choose a payment method');
    }

    /**
     * Has this store taken its free trial already? One per store.
     *
     * Read from the TRANSACTIONS, not from `store_subscriptions`: a subscription row is replaced
     * when a plan is renewed or shifted, so the trial it recorded stops being visible, while the
     * transaction ledger keeps every plan the store has ever been on. A store that has not been
     * saved yet -- the draft the add-store flow validates before creating anything -- has no id
     * and so no history, which is right: it has never had a trial.
     */
    public function hasUsedFreeTrial(Store $store): bool
    {
        return $store->exists
            && SubscriptionTransaction::where('store_id', $store->id)->where('is_trial', 1)->exists();
    }

    /**
     * Applies the choice. ['done' => true], ['redirect' => gateway url] or ['error' => message].
     * $callback is where a gateway payment returns to.
     */
    public function choose(Store $store, ?string $plan, mixed $packageId, ?string $payment, string $callback, string $platform = 'web'): array
    {
        if ($store->store_business_model !== 'none') {
            return ['error' => translate('messages.A business plan was already chosen for this store')];
        }

        if ($plan === 'commission' && Helpers::commission_check()) {
            app(StoreService::class)->setBusinessModel($store, 'commission', null);

            return ['done' => true];
        }

        $package = SubscriptionPackage::where('status', 1)->where('module_type', Helpers::subscriptionPackageType($store))->find($packageId);

        if (! $package || ! Helpers::subscription_check()) {
            return ['error' => translate('messages.Choose a business plan')];
        }

        $subscriptions = app(StoreSubscriptionService::class);
        $settings = app(BusinessSettingService::class);

        if ($payment === 'free_trial') {
            if ($settings->value('subscription_free_trial_status', false) != 1) {
                return ['error' => translate('messages.Free trial is not available')];
            }

            // The form hides the option once it is spent, but the value can still be posted.
            if ($this->hasUsedFreeTrial($store)) {
                return ['error' => translate('messages.This store has already used its free trial')];
            }
            $subscriptions->applyPlan($store->id, $package->id, 'free_trial', reference: 'free_trial', type: 'new_join');

            return ['done' => true];
        }

        if ($payment === 'wallet') {
            $wallet = app(StoreWalletService::class)->findOrNewForVendor($store->vendor_id);
            if ($settings->value('wallet_status', false) != 1 || $wallet->balance < $package->price) {
                return ['error' => translate('messages.Insufficient balance')];
            }

            if ($subscriptions->applyPlan($store->id, $package->id, 'wallet_payment_by_vendor', reference: 'wallet_payment_by_vendor', type: 'new_join') !== false) {
                $wallet->total_withdrawn = $wallet->total_withdrawn + $package->price;
                $wallet->save();
            }

            return ['done' => true];
        }

        if (! $payment) {
            return ['error' => translate('messages.Choose a payment method')];
        }

        return ['redirect' => $subscriptions->generatePaymentLink(
            store_id: $store->id,
            package_id: $package->id,
            payment_gateway: $payment,
            url: $callback,
            type: 'new_join',
            payment_platform: $platform,
        )];
    }
}
