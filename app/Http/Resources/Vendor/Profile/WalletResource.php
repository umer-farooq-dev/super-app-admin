<?php

namespace App\Http\Resources\Vendor\Profile;

use App\CentralLogics\Helpers;
use App\Models\StoreWallet;

/**
 * The vendor wallet object: the one shape `vendor/profile` and `vendor/business/profile` both send as `wallet`.
 * Every figure is the vendor's own wallet (wallet and cash are vendor-wise, not per store).
 * A vendor with no wallet row gets the same object with zeros, not null.
 * Meaning and rules of each key: Documentation/multi-store/vendor-wallet-api.md
 */
class WalletResource
{
    public static function payload(?StoreWallet $wallet): array
    {
        $earned = (float) ($wallet?->total_earning ?? 0);
        $withdrawn = (float) ($wallet?->total_withdrawn ?? 0);
        $pending = (float) ($wallet?->pending_withdraw ?? 0);
        $cash = (float) ($wallet?->collected_cash ?? 0);
        $balance = (float) ($wallet?->balance ?? 0);
        $withdrawable = round($earned - ($withdrawn + $pending), 8);
        [$dynamicBalance, $dynamicType] = StoreWallet::dynamicBalanceOf($wallet);
        [$overflowWarning, $overflowBlock] = self::overflowWarnings($cash);

        return [
            'balance' => max($balance, 0),
            'cash_in_hands' => $cash,
            'total_earning' => $earned,
            'pending_withdraw' => $pending,
            'total_withdrawn' => $withdrawn,
            'payable_balance' => $balance < 0 ? abs($balance) : 0.0,
            'withdraw_able_balance' => $withdrawable,
            // Only with earning left to set the cash against (as StoreWalletService::adjust()).
            'adjust_able' => ($balance > 0 && $cash > 0) || ($cash != 0 && $withdrawable > 0),
            'show_pay_now_button' => self::showPayNow($cash, $balance),
            'dynamic_balance' => $dynamicBalance,
            'dynamic_balance_type' => $dynamicType,
            'over_flow_warning' => $overflowWarning,
            'over_flow_block_warning' => $overflowBlock,
        ];
    }

    private static function showPayNow(float $cash, float $balance): bool
    {
        $minimum = Helpers::get_business_settings('min_amount_to_pay_store', false) ?? 0;

        return $minimum <= $cash
            && (Helpers::get_business_settings('digital_payment')['status'] ?? 0) == 1
            && $cash > $balance;
    }

    private static function overflowWarnings(float $cash): array
    {
        $hasCash = $cash > 0;
        $overflowEnabled = Helpers::get_business_settings('cash_in_hand_overflow_store', false);
        $overflowAmount = Helpers::get_business_settings('cash_in_hand_overflow_store_amount', false);
        $threshold = $overflowAmount - (($overflowAmount * 10) / 100);

        return [
            (bool) ($hasCash && $overflowEnabled && $threshold <= abs($cash)),
            (bool) ($hasCash && $overflowEnabled && $overflowAmount <= abs($cash)),
        ];
    }
}
