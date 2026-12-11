<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * A vendor owns several stores, so "the vendor's first store" is the wrong store wherever the
 * request is about a particular one (Documentation/multi-store/multi-store-implementation.md §2.2).
 * Code must ask App\Support\Vendor\StoreContext, or the order/booking/trip's own store.
 *
 * This fails on any NEW `stores[0]` / `stores->first()` in app/ or Modules/. The allow-list
 * holds the sites a later phase rewrites — each names that phase, and the phase deletes the
 * entry — plus a few that read some other collection named $stores.
 */
class NoFirstStoreShortcutTest extends TestCase
{
    private const PATTERN = '/stores\s*(\[\s*0\s*\]|\??->first\(\))/';

    private const ALLOWED = [
        // StoreContext itself picks the owner's first store when nothing is chosen.
        // Fallbacks for a request that set "vendor" without VendorTokenIsValid.
        'app/Traits/Api/ApiRequestContextTrait.php' => 'fallback',
        'app/Http/Requests/Vendor/Item/ItemFormRequest.php' => 'fallback',
        // Other collections that happen to be called $stores.
        'app/Traits/Store/StorePayloadTrait.php' => 'not a vendor\'s stores',
        'app/Http/Resources/Common/Store/StoreListResource.php' => 'not a vendor\'s stores',
        'app/Services/Promotion/BundleService.php' => 'not a vendor\'s stores',
        // Phase 4 — withdraw labels and notifications are vendor-level money.
        'app/Http/Controllers/Admin/VendorController.php' => 'Phase 4',
        'app/Http/Controllers/Admin/DeliveryMan/DeliveryManController.php' => 'Phase 4',
        'app/Listeners/Notifications/SendStoreWithdrawRequestNotification.php' => 'Phase 4',
        'app/Listeners/Notifications/SendStoreWithdrawReviewNotification.php' => 'Phase 4',
    ];

    public function test_no_new_code_reads_a_vendors_first_store(): void
    {
        $root = dirname(__DIR__, 2).'/';
        $offenders = [];

        foreach (['app', 'Modules'] as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.$dir, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $path = str_replace($root, '', $file->getPathname());

                if (! str_ends_with($path, '.php') || str_contains($path, '/views/') || isset(self::ALLOWED[$path])) {
                    continue;
                }

                foreach (file($file->getPathname()) as $number => $line) {
                    if (preg_match(self::PATTERN, $line)) {
                        $offenders[] = $path.':'.($number + 1).'  '.trim($line);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, "Use StoreContext (or the record's own store) instead of the vendor's first store:\n".implode("\n", $offenders));
    }

    public function test_the_allow_list_has_no_stale_entries(): void
    {
        $root = dirname(__DIR__, 2).'/';
        $stale = [];

        foreach (array_keys(self::ALLOWED) as $path) {
            if (! is_file($root.$path) || ! preg_match(self::PATTERN, file_get_contents($root.$path))) {
                $stale[] = $path;
            }
        }

        $this->assertSame([], $stale, "These no longer read a first store — remove them from ALLOWED:\n".implode("\n", $stale));
    }
}
