<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Admin\BusinessSettingsController;
use App\Models\NotificationSetting;
use App\Services\System\AdminNotificationSetupService;
use App\Services\System\PageSeoDataService;
use App\Support\HexColor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The bodies and homes created for `Admin/BusinessSettingsController` (doc section 126):
 *
 *  - `HexColor::toRgb()`                          (was `Helpers::hex_to_rbg`)
 *  - `PageSeoDataService::pageList()`             (was `Helpers::seoPageList`)
 *  - `AdminNotificationSetupService`              (was `Helpers::notificationDataSetup` / `addNewAdminNotificationSetupDataSetup`,
 *                                                  and the home of the three `seed*AdminNotificationSettings` trait methods)
 *
 * Each `Helpers::` function is a one-line delegate now and still has callers elsewhere, so each delegate must answer
 * exactly what its new home answers. The notification tests write `notification_settings` inside a rolled-back
 * transaction; nothing here sends anything.
 */
class BusinessSettingsHelperBodiesTest extends TestCase
{
    use DatabaseTransactions;

    // ---- HexColor

    public function test_a_hex_colour_becomes_its_rgb_text(): void
    {
        $this->assertSame('255, 128, 0', HexColor::toRgb('#ff8000'));
        $this->assertSame('255, 128, 0', HexColor::toRgb('#FF8000'));
        $this->assertSame('0, 0, 0', HexColor::toRgb('#000000'));
        $this->assertSame('18, 52, 86', HexColor::toRgb('#123456'));
    }

    /** ODDITY, pinned: nothing is validated, so a value that is not `#rrggbb` gives the text `, , ` instead of an error. */
    public function test_ODDITY_a_value_that_is_not_a_hex_colour_gives_empty_parts(): void
    {
        $this->assertSame(', , ', HexColor::toRgb('red'));
        $this->assertSame(', , ', HexColor::toRgb(''));
    }

    public function test_the_hex_colour_delegate_answers_what_the_class_answers(): void
    {
        foreach (['#ff8000', '#00ff7f', 'nope'] as $c) {
            $this->assertSame(HexColor::toRgb($c), Helpers::hex_to_rbg($c));
        }
    }

    // ---- PageSeoDataService::pageList

    public function test_the_seo_page_list_is_a_list_of_unique_page_names(): void
    {
        $pages = app(PageSeoDataService::class)->pageList();

        $this->assertNotEmpty($pages);
        $this->assertSame(array_values($pages), $pages, 'a plain list');
        $this->assertSame(array_unique($pages), $pages, 'no page twice');
        foreach ($pages as $p) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z0-9_]*$/', $p);
        }
        $this->assertContains('home_page', $pages);
        $this->assertContains('contact_us_page', $pages);
    }

    public function test_the_seo_page_list_delegate_answers_what_the_service_answers(): void
    {
        $this->assertSame(app(PageSeoDataService::class)->pageList(), Helpers::seoPageList());
    }

    /** `findForPage` only answers for a page on the list: an unknown name never reaches the database. */
    public function test_a_page_that_is_not_on_the_list_has_no_seo_data(): void
    {
        $this->assertNull(app(PageSeoDataService::class)->findForPage('not_a_page_on_the_list'));
        $this->assertNull(app(PageSeoDataService::class)->findForPage(null));
        $this->assertNull(app(PageSeoDataService::class)->findForPage(''));
    }

    // ---- AdminNotificationSetupService

    /** the (type, key) pairs in notification_settings, as a sorted list */
    private function rows(): array
    {
        $o = NotificationSetting::get(['type', 'key'])->map(fn ($r) => $r->type.'|'.$r->key)->all();
        sort($o);

        return $o;
    }

    /** empty the table (rolled back with the test), run $call, answer the rows it left */
    private function rowsLeftBy(callable $call): array
    {
        DB::table('notification_settings')->delete();
        $call();

        return $this->rows();
    }

    public function test_installing_the_defaults_fills_an_empty_table_and_is_repeatable(): void
    {
        $svc = app(AdminNotificationSetupService::class);

        $rows = $this->rowsLeftBy(fn () => $svc->installDefaults());
        $svc->installDefaults();

        $this->assertNotEmpty($rows);
        $this->assertSame($rows, $this->rows(), 'installing twice adds nothing');
    }

    public function test_adding_the_new_defaults_adds_rows_the_install_does_not_make(): void
    {
        $svc = app(AdminNotificationSetupService::class);

        $installed = $this->rowsLeftBy(fn () => $svc->installDefaults());
        $added = $this->rowsLeftBy(fn () => $this->assertTrue($svc->addNewDefaults()));

        $this->assertNotEmpty($added);
        $this->assertNotSame($installed, $added, 'the two make different sets of rows');

        DB::table('notification_settings')->delete();
        $svc->installDefaults();
        $before = count($this->rows());
        $svc->addNewDefaults();
        $this->assertGreaterThan($before, count($this->rows()), 'on top of the install it adds rows');
    }

    public function test_each_add_on_module_seeds_its_own_rows_and_is_repeatable(): void
    {
        $sets = [];
        foreach (['seedRentalAdminNotificationSettings', 'seedServiceAdminNotificationSettings', 'seedRideAdminNotificationSettings'] as $seed) {
            $rows = $this->rowsLeftBy(fn () => $this->assertTrue(AdminNotificationSetupService::$seed(), $seed));
            $this->assertNotEmpty($rows, $seed);
            $this->assertTrue(AdminNotificationSetupService::$seed(), "$seed twice");
            $this->assertSame($rows, $this->rows(), "$seed adds nothing the second time");
            $sets[$seed] = $rows;
        }
        $this->assertCount(3, array_unique(array_map('serialize', $sets)), 'rental, service and ride share seed different rows');
    }

    public function test_every_notification_delegate_leaves_the_same_rows_as_its_service_call(): void
    {
        $svc = app(AdminNotificationSetupService::class);
        $pairs = [
            'install' => [fn () => $svc->installDefaults(), fn () => Helpers::notificationDataSetup()],
            'add new' => [fn () => $svc->addNewDefaults(), fn () => Helpers::addNewAdminNotificationSetupDataSetup()],
            'rental' => [fn () => AdminNotificationSetupService::seedRentalAdminNotificationSettings(), fn () => Helpers::seedRentalAdminNotificationSettings()],
            'service' => [fn () => AdminNotificationSetupService::seedServiceAdminNotificationSettings(), fn () => Helpers::seedServiceAdminNotificationSettings()],
            'ride share' => [fn () => AdminNotificationSetupService::seedRideAdminNotificationSettings(), fn () => Helpers::seedRideAdminNotificationSettings()],
        ];
        foreach ($pairs as $name => [$direct, $viaHelper]) {
            $this->assertSame($this->rowsLeftBy($direct), $this->rowsLeftBy($viaHelper), $name);
        }
    }

    // ---- a dead method, pinned

    /**
     * `BusinessSettingsController::location_setup()` has no route and no caller, and it could not work: it calls
     * `Helpers::get_store_id()`, which answers an id (or null), then assigns `latitude` on that. Section 126 swapped
     * the call for `PanelStoreService::storeId()`, which answers the same thing, so the method is as dead as before.
     * If this test fails because a route now exists, the method has been revived and needs a real store lookup.
     */
    public function test_KNOWN_DEAD_location_setup_is_not_routed(): void
    {
        $this->assertTrue(method_exists(BusinessSettingsController::class, 'location_setup'));
        $this->assertNull(Route::getRoutes()->getByAction(BusinessSettingsController::class.'@location_setup'));

        $id = Helpers::get_store_id();
        $this->assertTrue($id === null || is_int($id) || is_string($id), 'an id, never a Store');
    }
}
