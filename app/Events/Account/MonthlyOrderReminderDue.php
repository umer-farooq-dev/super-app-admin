<?php

namespace App\Events\Account;

use App\Models\MonthlyOrderReminder;
use Illuminate\Foundation\Events\Dispatchable;

class MonthlyOrderReminderDue
{
    use Dispatchable;

    public function __construct(
        public readonly MonthlyOrderReminder $reminder,
    ) {}
}
