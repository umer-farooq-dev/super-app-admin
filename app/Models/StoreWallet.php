<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StoreWallet extends Model
{
    use HasFactory;

     /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    public function getBalanceAttribute()
    {
        if ($this->total_earning <= 0){
            return (float)0;
        }
        return (float) round(($this->total_earning - ($this->total_withdrawn + $this->pending_withdraw + $this->collected_cash)) , 8);
    }

    /**
     * The one figure the app's wallet card leads with, and what to call it: [amount, label].
     *
     * Payable (what the vendor owes, the cash in hand) when the balance is not positive; otherwise the
     * money earned and not yet withdrawn, called "Withdrawable" when nothing is held back and
     * "Balance Unadjusted" when cash in hand still has to be settled against it. Takes a null wallet
     * (a vendor who has none yet). Shared by `vendor/profile` and `vendor/business/profile` so the two
     * cannot disagree.
     *
     * @return array{0: float, 1: string}
     */
    public static function dynamicBalanceOf(?self $wallet): array
    {
        $walletEarning = round($wallet?->total_earning - ($wallet?->total_withdrawn + $wallet?->pending_withdraw), 8);
        $balance = max((float) ($wallet?->balance ?? 0), 0);

        if ($balance <= 0) {
            return [(float) abs($wallet?->collected_cash ?? 0), translate('Payable balance')];
        }

        return [
            (float) abs($walletEarning),
            $wallet?->balance == $walletEarning
                ? translate('Withdrawable balance')
                : translate('messages.balance').' '.translate('Unadjusted'),
        ];
    }
}
