<?php

namespace Modules\Rental\Console;

use Illuminate\Console\Command;
use Modules\Rental\Entities\RentalCart;
use Modules\Rental\Entities\RentalCartUserData;
use Modules\Rental\Services\Trip\TripHoldService;

/**
 * Drops checkout drafts nobody came back to.
 *
 * The rental cart is hidden behind checkout: a customer who leaves without booking keeps their
 * draft, and coming back reprices it. After 30 days untouched it is noise, and for a guest it is
 * never coming back.
 */
class PruneCheckoutDrafts extends Command
{
    public const STALE_AFTER_DAYS = 30;

    protected $signature = 'rental:prune-checkout-drafts';

    protected $description = 'Delete rental checkout drafts untouched for '.self::STALE_AFTER_DAYS.' days';

    public function handle(): int
    {
        $cutoff = now()->subDays(self::STALE_AFTER_DAYS);

        $lines = RentalCart::where('updated_at', '<', $cutoff)->delete();
        $drafts = RentalCartUserData::where('updated_at', '<', $cutoff)->delete();
        // A trip held for its deposit lives as long as the draft it was booked from.
        $holds = app(TripHoldService::class)->clearOrphaned();

        $this->info("Removed {$lines} draft lines, {$drafts} drafts and {$holds} held trips.");

        return self::SUCCESS;
    }
}
