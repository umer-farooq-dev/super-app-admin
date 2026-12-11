<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The fleet view's chrome.
 *
 * The page carried its own title inside the card where every other admin page has a `page-header`,
 * and each of its four tabs repeated the same search form by hand — which had already drifted, one
 * of them an `input type="text"` and wrapped differently from its three siblings.
 */
class RideFleetMapUiTest extends TestCase
{
    use DatabaseTransactions;

    /** @return list<string> */
    public static function tabs(): array
    {
        return [[ALL_DRIVER], [DRIVER_ON_TRIP], [DRIVER_IDLE], [ALL_CUSTOMER]];
    }

    private function page(string $type): string
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $response = $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->get(route('admin.ride-share.fleet-map.fleet-map', ['type' => $type]));

        $response->assertOk();

        return $response->getContent();
    }

    /**
     * @dataProvider tabs
     */
    public function test_every_tab_wears_the_standard_header_and_one_search_form(string $type): void
    {
        $html = $this->page($type);

        $this->assertStringContainsString('page-header-title', $html,
            $type.' must use the panel header, not an h4 inside the card');

        $this->assertSame(1, substr_count($html, 'search-submit'),
            $type.' renders exactly one search form');

        $this->assertSame(3, substr_count($html, 'min-height-40'),
            $type.' sizes the zone select, the search input and its button alike');
    }

    /**
     * @dataProvider tabs
     */
    public function test_no_tab_keeps_a_hand_rolled_search_form(string $type): void
    {
        $html = $this->page($type);

        $this->assertStringNotContainsString('<input type="text" class="theme-input-style', $html,
            $type.' still has the drifted text input the partial replaced');
    }

    public function test_the_four_tabs_share_one_search_partial(): void
    {
        $blade = file_get_contents(base_path('Modules/RideShare/Resources/views/admin/maps/fleet-map.blade.php'));

        $this->assertSame(1, substr_count($blade, '_fleet-map-search'),
            'the page renders the shared form once for whichever tab is active, never a copy per tab');
        $this->assertSame(0, substr_count($blade, 'search-form_style-two'),
            'no copy of the form markup is left in the page');
    }
}
