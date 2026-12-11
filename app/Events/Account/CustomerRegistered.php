<?php

namespace App\Events\Account;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class CustomerRegistered
{
    use Dispatchable;

    public function __construct(
        public readonly User $customer,
        public readonly ?string $name,
    ) {}
}
