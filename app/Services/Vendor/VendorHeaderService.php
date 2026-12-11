<?php

namespace App\Services\Vendor;

use App\CentralLogics\Helpers;
use App\Models\StoreWallet;
use Illuminate\Support\Facades\Request;
use App\Services\System\BusinessSettingService;

/**
 * View data for the vendor header bar.
 *
 * Replaces the two raw <?php blocks that used to sit in
 * layouts/vendor/partials/_header.blade.php -- the cash-in-hand overflow
 * warnings and the subscription-expiry banner, both of which mixed business
 * settings lookups, wallet comparisons and date maths into the template.
 *
 * Kept separate from VendorChromeService: that one supplies chrome shared by
 * several vendor views (languages, unread count, wallet), this one is only the
 * header's own alert logic.
 */
class VendorHeaderService
{
    /** Warn once the balance reaches this share of the allowed limit. */
    private const CASH_WARNING_RATIO = 0.9;

    /** Full circumference of the subscription progress ring, in SVG units. */
    private const RING_CIRCUMFERENCE = 439.6;

    private const DEFAULT_WARNING_DAYS = 7;

    public function build(?StoreWallet $wallet): array
    {
        $store = Helpers::get_store_data();
        $store?->loadMissing(['translations', 'storage', 'storeConfig', 'module']);

        // Names match what the blade already used, so the markup did not have to
        // be renamed wholesale ($store_data appears ~30 times).
        return [
            'local' => session()->has('vendor_local') ? session('vendor_local') : null,
            'store_data' => $store,
        ]
            + $this->cashInHandAlerts($wallet)
            + $this->subscriptionAlerts($store)
            + $this->noPlanBar($store);
    }

    /**
     * An approved store with no business plan -- left so when the plan's payment was never
     * completed. Its plan-gated pages refuse it, so every page says why and, for the owner,
     * links to the plan step. The link only: sending the vendor there automatically would
     * switch the panel to the Business level under them.
     */
    private function noPlanBar(?object $store): array
    {
        $show = $store && $store->isApproved() && $store->store_business_model === 'none';
        $provider = $show && $store->isProvider();

        return [
            'showNoPlanBar' => $show,
            'noPlanTitle' => $show ? translate('No business plan is active yet') : null,
            'noPlanText' => match (true) {
                ! $show => null,
                $provider => translate('Choose a business plan to open every page of this provider and start taking bookings.'),
                default => translate('Choose a business plan to open every page of this store and start taking orders.'),
            },
            // The plan step is the owner's; an employee only sees the notice.
            'noPlanUrl' => $show && auth('vendor')->check() ? route('vendor.business.stores.plan', $store->id) : null,
        ];
    }

    /** Two escalating warnings based on the cash the vendor is physically holding. */
    private function cashInHandAlerts(?object $wallet): array
    {
        $enabled = (bool) app(BusinessSettingService::class)->value('cash_in_hand_overflow_store', false);
        $limit = (float) app(BusinessSettingService::class)->value('cash_in_hand_overflow_store_amount', false);
        $collected = (float) ($wallet?->collected_cash ?? 0);

        $applies = $enabled && $collected > 0;

        return [
            'showCashApproachingLimit' => $applies && ($limit * self::CASH_WARNING_RATIO) <= abs($collected),
            'showCashLimitExceeded' => $applies && $limit <= $collected,
            'cashInHandLimit' => $limit,
        ];
    }

    /**
     * Subscription expiry banner. `subscriptionRingOffset` is the stroke offset
     * for the countdown ring; it stays at the full circumference when the store
     * has no subscription.
     */
    private function subscriptionAlerts(?object $store): array
    {
        $warningDays = (int) (app(BusinessSettingService::class)->value('subscription_deadline_warning_days', false)
            ?: self::DEFAULT_WARNING_DAYS);

        $subscription = $store?->store_sub;
        $expiry = $subscription?->expiry_date_parsed;
        // Whole calendar days to the expiry date. Carbon 3's diffInDays() is fractional and
        // counted from this moment, so a 7-day trial read "6.3753...", which spilled out of the
        // banner's 24px ring.
        $daysLeft = $expiry ? (int) now()->startOfDay()->diffInDays($expiry->copy()->startOfDay(), false) : null;

        $expiringSoon = $subscription
            && (int) $subscription->is_trial === 0
            && $expiry
            && $expiry->copy()->subDays($warningDays)->isBefore(now());

        return [
            'subscription_deadline_warning_days' => $warningDays,
            'subscription_deadline_warning_message' => app(BusinessSettingService::class)->value('subscription_deadline_warning_message', false),
            'showFreeTrialBanner' => $subscription
                && (int) $subscription->status === 1
                && (int) $subscription->is_trial === 1
                && (int) $subscription->is_canceled === 0
                && session()->get('subscription_free_trial_close_btn') !== true,
            // A store the admin has not approved yet holds its plan unstarted -- approval starts it
            // (StoreApprovalService::startSubscriptionPeriod). Read as a subscription, that held
            // plan looked like an ended trial; the dashboard's review notice speaks for it instead.
            'showSubscriptionSection' => $store
                && $store->isApproved()
                && ! in_array($store->store_business_model, ['none', 'commission'], true)
                && ! Request::is('vendor-panel/subscription/*'),
            'showSubscriptionBadge' => $expiringSoon && Request::is('vendor-panel'),
            'showSubscriptionBanner' => $expiringSoon
                && ! Request::is('vendor-panel')
                && session()->get('subscription_renew_close_btn') !== true,
            'subscriptionIsCanceled' => (int) ($subscription?->is_canceled ?? 0) === 1,
            'subscriptionDaysLeft' => $daysLeft,
            'subscriptionRingOffset' => $this->ringOffset($subscription, $daysLeft),
        ] + $this->freeTrialCopy($store);
    }

    /** Free-trial banner text worded for the store's business; `service` and unknown types keep the generic copy. */
    private function freeTrialCopy(?object $store): array
    {
        [$title, $text] = match ($store?->module_type) {
            'food' => ['Get the best experience of running your restaurant business', 'Run your food delivery business with the most popular platform'],
            'grocery' => ['Get the best experience of running your grocery business', 'Run your grocery delivery business with the most popular platform'],
            'pharmacy' => ['Get the best experience of running your pharmacy business', 'Run your pharmacy delivery business with the most popular platform'],
            'ecommerce' => ['Get the best experience of running your online shop', 'Run your eCommerce business with the most popular platform'],
            'rental' => ['Get the best experience of running your vehicle rental business', 'Run your vehicle rental business with the most popular platform'],
            default => ['Get the best experience of on demand service business', 'Run your on demand business with the most popular platform'],
        };

        return ['freeTrialTitle' => translate($title), 'freeTrialText' => translate($text)];
    }

    private function ringOffset(?object $subscription, ?int $remaining): float
    {
        if (! $subscription || $remaining === null) {
            return self::RING_CIRCUMFERENCE * 10 / 100;
        }

        $validity = (int) $subscription->validity;

        if ($validity <= 0) {
            return self::RING_CIRCUMFERENCE / 100;
        }

        $elapsed = $validity - $remaining;
        $percent = $elapsed > 0 ? ($elapsed / $validity) * 100 : 1;

        return self::RING_CIRCUMFERENCE * $percent / 100;
    }
}
