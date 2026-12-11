<?php

namespace App\Events\Account;

use App\Models\WithdrawRequest;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManWithdrawRequested
{
    use Dispatchable;

    public function __construct(
        public readonly WithdrawRequest $withdrawRequest,
    ) {}
}
