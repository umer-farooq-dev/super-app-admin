<?php

namespace App\Services\Store;

use App\Models\StoreWallet;
use Illuminate\Support\Facades\DB;
use App\Services\BaseService;

class StoreWalletService extends BaseService
{
    public function findOrNewForVendor(mixed $vendorId): StoreWallet
    {
        return $this->forVendorQuery($vendorId)->firstOrNew(['vendor_id' => $vendorId]);
    }
    /**
     * Settle collected cash against what the store has earned.
     *
     * Returns which branch ran so the caller can pick its own message: `already` when there is
     * nothing to settle, `partial` when the earnings are smaller than the cash in hand, `full` when
     * the whole cash balance clears. The matching `withdraw_requests` row is written with
     * `type = adjustment` and `approved = 1` so it shows in the history as a settled movement
     * rather than a pending request.
     */
    public function adjust(mixed $vendorId): string
    {
        $wallet = $this->findOrNewForVendor($vendorId);

        $earning = round($wallet->total_earning - ($wallet->total_withdrawn + $wallet->pending_withdraw), 8);
        $difference = round($wallet->collected_cash - $earning, 8);

        // Nothing earned to set the cash against: a negative earning (a refund after the money was
        // withdrawn or requested) would otherwise post a negative adjustment that adds to cash in hand.
        if ($wallet->collected_cash == 0 || $earning <= 0 || $earning == $wallet->balance) {
            return 'already';
        }

        $partial = $difference > 0;
        $amount = $partial ? $earning : $wallet->collected_cash;

        $wallet->total_withdrawn = $wallet->total_withdrawn + $amount;
        $wallet->collected_cash = $partial ? $wallet->collected_cash - $earning : 0;
        $wallet->save();

        DB::table('withdraw_requests')->insert([
            'vendor_id' => $vendorId,
            'amount' => $amount,
            'transaction_note' => $partial ? 'Store_wallet_adjustment_partial' : 'Store_wallet_adjustment_full',
            'withdrawal_method_id' => null,
            'withdrawal_method_fields' => null,
            'approved' => 1,
            'type' => 'adjustment',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $partial ? 'partial' : 'full';
    }

    public function findForVendor(mixed $vendorId): ?StoreWallet
    {
        return $this->forVendorQuery($vendorId)->first();
    }

    private function forVendorQuery(mixed $vendorId): mixed
    {
        return StoreWallet::where('vendor_id', $vendorId);
    }
}
