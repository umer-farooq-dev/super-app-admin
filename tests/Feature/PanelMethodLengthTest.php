<?php

namespace Tests\Feature;

use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\Concerns\ScansControllers;
use Tests\TestCase;

/**
 * Ratchet on how much a panel controller method does.
 *
 * The four import ratchets in PanelControllerContractTest measure what a controller imports, not how big its methods are:
 * a controller can pass all of them and still hold a 592-line method. This freezes every panel controller method that is
 * over 60 lines at its length today. A listed method may not grow; no new method may pass 60 lines.
 *
 * Baseline frozen 2026-11-14 (doc section 148): 75 methods, then lowered to the 72 below after the landing-page and store-view dispatchers were cut. When one is shortened, lower its number here (the test prints
 * the ones that shrank); when it gets to 60 or fewer, delete its line.
 *
 * "Lines" = end line - start line + 1 of the method, docblock excluded.
 */
class PanelMethodLengthTest extends TestCase
{
    use ScansControllers;

    private const LIMIT = 60;

    /** @return array<string,int> "repo/relative/File.php::method" => lines. Shrink only. */
    private function frozen(): array
    {
        return [
            'Modules/Rental/Http/Controllers/Web/Admin/ProviderController.php::list' => 64,
            'Modules/Rental/Http/Controllers/Web/Admin/ReportController.php::providerTripReport' => 66,
            'Modules/Rental/Http/Controllers/Web/Admin/TripController.php::update' => 110,
            'Modules/Rental/Http/Controllers/Web/Admin/VehicleController.php::store' => 79,
            'Modules/Rental/Http/Controllers/Web/Admin/VehicleController.php::update' => 144,
            'Modules/Rental/Http/Controllers/Web/Provider/TripController.php::update' => 112,
            'Modules/Rental/Http/Controllers/Web/Provider/VehicleController.php::store' => 103,
            'Modules/Rental/Http/Controllers/Web/Provider/VehicleController.php::update' => 153,
            'Modules/RideShare/Http/Controllers/Web/Admin/Ride/RideRequestController.php::show' => 63,
            'Modules/Service/Http/Controllers/Web/Vendor/BookingController.php::status' => 73,
            'app/Http/Controllers/Admin/AccountTransactionController.php::store' => 80,
            'app/Http/Controllers/Admin/BusinessSettingsController.php::login_settings_update' => 109,
            'app/Http/Controllers/Admin/BusinessSettingsController.php::payment_config_update' => 234,
            'app/Http/Controllers/Admin/BusinessSettingsController.php::update_email_index' => 122,
            'app/Http/Controllers/Admin/BusinessSettingsController.php::update_order' => 66,
            'app/Http/Controllers/Admin/BusinessSettingsController.php::update_react_landing_page_settings' => 63,
            'app/Http/Controllers/Admin/BusinessSettingsController.php::update_react_ride_share_page_settings' => 63,
            'app/Http/Controllers/Admin/ConversationController.php::store' => 103,
            'app/Http/Controllers/Admin/DatabaseBackupController.php::restore' => 65,
            'app/Http/Controllers/Admin/ItemController.php::approved' => 106,
            'app/Http/Controllers/Admin/ItemController.php::bulk_import_data' => 200,
            'app/Http/Controllers/Admin/ItemController.php::export' => 67,
            'app/Http/Controllers/Admin/ItemController.php::store' => 315,
            'app/Http/Controllers/Admin/ItemController.php::update' => 342,
            'app/Http/Controllers/Admin/OrderController.php::checkValidity' => 84,
            'app/Http/Controllers/Admin/OrderController.php::search_items' => 75,
            'app/Http/Controllers/Admin/ParcelCategoryController.php::store' => 92,
            'app/Http/Controllers/Admin/ParcelCategoryController.php::update' => 70,
            'app/Http/Controllers/Admin/Promotion/BogoOfferController.php::updateEnrollmentStatus' => 72,
            'app/Http/Controllers/Admin/Promotion/HappyHourController.php::addStore' => 77,
            'app/Http/Controllers/Admin/Promotion/HappyHourController.php::updateEnrollmentStatus' => 67,
            'app/Http/Controllers/Admin/ReportController.php::day_wise_export' => 73,
            'app/Http/Controllers/Admin/System/AddonController.php::activation' => 114,
            'app/Http/Controllers/Admin/System/AddonController.php::checkBuilderRequirements' => 98,
            'app/Http/Controllers/Admin/System/AddonController.php::publish' => 83,
            'app/Http/Controllers/Admin/SystemController.php::maintenance_mode' => 86,
            'app/Http/Controllers/Admin/Zone/ZoneController.php::updateModuleSetup' => 71,
            'app/Http/Controllers/Vendor/OrderController.php::search_items' => 68,
            'app/Http/Controllers/Vendor/Pos/CartController.php::addToCart' => 192,
        ];
    }

    public function test_no_panel_controller_method_grows_or_newly_passes_sixty_lines(): void
    {
        $frozen = $this->frozen();
        $found = $this->measure();

        $grew = [];
        $new = [];
        foreach ($found as $key => $lines) {
            if (! isset($frozen[$key])) {
                $new[] = "$key ($lines lines)";
            } elseif ($lines > $frozen[$key]) {
                $grew[] = "$key grew $frozen[$key] -> $lines";
            }
        }

        $shrunk = [];
        foreach ($frozen as $key => $lines) {
            if (! isset($found[$key])) {
                $shrunk[] = "$key (now ".self::LIMIT.' or fewer, or gone: delete its line)';
            } elseif ($found[$key] < $lines) {
                $shrunk[] = "$key $lines -> $found[$key]";
            }
        }

        echo sprintf("\n%-22s %3d methods over %d lines (baseline %d)%s\n", 'method length', count($found), self::LIMIT, count($frozen),
            $shrunk === [] ? '' : '  -- shorter than the baseline, lower it: '.implode('; ', $shrunk));

        $this->assertSame([], $new, "A panel controller method passed ".self::LIMIT." lines. Keep it thin: the work belongs in a service.\n  ".implode("\n  ", $new));
        $this->assertSame([], $grew, "A baseline method got longer. Move the new work into a service instead.\n  ".implode("\n  ", $grew));
    }

    /** The scan itself must keep finding the known giants, or an empty result would pass for a clean codebase. */
    public function test_the_scan_still_sees_the_known_long_methods(): void
    {
        $found = $this->measure();

        $this->assertGreaterThan(30, count($found));
        $this->assertArrayHasKey('app/Http/Controllers/Admin/BusinessSettingsController.php::update_react_landing_page_settings', $found);
    }

    /** @return array<string,int> */
    private function measure(): array
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $finder = new NodeFinder;
        $out = [];

        foreach ($this->panelControllerRoots() as $root) {
            $dir = base_path($root);
            if (! is_dir($dir)) {
                continue;
            }

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $label = str_replace(base_path().'/', '', $file->getPathname());

                foreach ($finder->findInstanceOf($parser->parse((string) file_get_contents($file->getPathname())) ?? [], ClassMethod::class) as $method) {
                    $lines = $method->getEndLine() - $method->getStartLine() + 1;

                    if ($lines > self::LIMIT) {
                        $out[$label.'::'.$method->name->toString()] = $lines;
                    }
                }
            }
        }

        ksort($out);

        return $out;
    }
}
