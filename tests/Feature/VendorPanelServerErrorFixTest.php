<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * The three vendor-panel 500s found by the 2026-11-19 vendor panel audit (F-01, F-02, F-03).
 */
class VendorPanelServerErrorFixTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    /** F-01: a store with no low-stock warning level got an empty plain-collection page and 500'd on loadMissing. */
    public function test_stock_limit_list_opens_for_a_store_without_a_low_stock_level(): void
    {
        $template = $this->storeTemplateOrSkip('grocery');
        $vendor = $this->makeVendor($template->zone_id);
        $store = $this->copyStoreTo($vendor, $template);

        $this->asVendor($vendor, $store)
            ->get('/vendor-panel/item/stock-limit-list')
            ->assertOk();
    }

    /** F-02: the join-campaign GET wrote a banners column that does not exist; the dead route is gone. */
    public function test_the_banner_join_campaign_route_no_longer_exists(): void
    {
        $this->assertFalse(Route::has('vendor.banner.status'));
    }

    /** F-03: the rental role edit page looked roles up by store and handed null to the view. */
    public function test_rental_role_edit_opens_a_vendor_role_and_404s_another_vendors_role(): void
    {
        $template = $this->storeTemplateOrSkip('rental');
        $vendor = $this->makeVendor($template->zone_id);
        $rental = $this->copyStoreTo($vendor, $template);
        $own = $this->makeRole($vendor, ['trip']);

        $other = $this->makeVendor($template->zone_id);
        $foreign = $this->makeRole($other, ['trip']);

        $this->asVendor($vendor, $rental)
            ->get('/vendor-panel/custom-role/update/'.$own->id)
            ->assertOk()
            ->assertSee($own->name);

        $this->asVendor($vendor, $rental)
            ->get('/vendor-panel/custom-role/update/'.$foreign->id)
            ->assertNotFound();
    }
}
