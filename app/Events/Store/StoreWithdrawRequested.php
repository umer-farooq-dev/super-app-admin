<?php

namespace App\Events\Store;

use App\Models\WithdrawRequest;
use Illuminate\Foundation\Events\Dispatchable;

class StoreWithdrawRequested
{
    use Dispatchable;

    public function __construct(
        public readonly WithdrawRequest $withdrawRequest,
    ) {}
}
