<?php

namespace App\Jobs;

use App\Events\Account\MonthlyOrderReminderDue;
use App\CentralLogics\Helpers;
use App\Models\MonthlyOrderReminder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class MonthlyOrderReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $backoff = 300;

    public function __construct(public MonthlyOrderReminder $reminder) {}

    public function handle(): void
    {
        try {
            $this->reminder->refresh();
            if ($this->reminder->status !== 'pending') {
                return;
            }

            if (!Helpers::get_business_settings('monthly_order_reminder')) {
                return;
            }

            MonthlyOrderReminderDue::dispatch($this->reminder);
        } catch (\Throwable $e) {
            Log::error('MonthlyOrderReminderJob handle failed', [
                'reminder_id' => $this->reminder->id ?? null,
                'error'       => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error('MonthlyOrderReminderJob failed', [
            'reminder_id' => $this->reminder->id ?? null,
            'error'       => $e->getMessage(),
        ]);
    }
}
