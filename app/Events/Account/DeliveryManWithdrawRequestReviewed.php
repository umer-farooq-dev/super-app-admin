<?php

namespace App\Events\Account;

use App\Models\WithdrawRequest;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManWithdrawRequestReviewed
{
    use Dispatchable;

    public function __construct(
        public readonly WithdrawRequest $withdrawRequest,
        public readonly bool $approved,
    ) {}
}
