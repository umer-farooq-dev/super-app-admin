<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * The admin ride list's export menu and filter drawer.
 *
 * The drawer's selects were handed `#datatableFilterSidebar` as their select2 parent — an id this
 * page does not have — so every dropdown opened into nothing; the custom date range had no handler
 * to reveal it; the Filter badge was an empty span; and the export menu offered Excel only.
 */
class RideListFilterUiTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function page(string $query = ''): string
    {
        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $response = $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->get(route('admin.ride-share.ride.index').$query);

        $response->assertOk();

        return $response->getContent();
    }

    public function test_the_export_menu_offers_csv_as_well_as_excel(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('id="export-excel"', $html);
        $this->assertStringContainsString('id="export-csv"', $html,
            'the list could only ever download Excel, though the export action handles csv');
    }

    public function test_the_csv_link_carries_the_filters_the_page_was_opened_with(): void
    {
        $driver = $this->rideDriver();
        $html = $this->page('?driver_id='.$driver->id.'&shared=shared');

        $csvLink = collect(explode('<a ', $html))->first(fn ($chunk) => str_contains($chunk, 'id="export-csv"'));

        $this->assertNotNull($csvLink);
        $this->assertStringContainsString('driver_id='.$driver->id, $csvLink,
            'downloading must export what the screen is showing, not everything');
        $this->assertStringContainsString('shared=shared', $csvLink);
        $this->assertStringContainsString('file=csv', $csvLink);
    }

    public function test_every_filter_dropdown_is_rendered_with_its_options(): void
    {
        $html = $this->page();

        foreach (['customer_id', 'driver_id', 'shared', 'ride_status', 'filter_date'] as $field) {
            $this->assertStringContainsString('name="'.$field.'"', $html,
                $field.' is a filter the controller reads, so the drawer must offer it');
        }

        $this->assertStringContainsString('id="filterOffcanvas"', $html);
        $this->assertStringContainsString('id="filterCustomDate"', $html);

        // The ajax endpoints answer with people only, so "all" has to be in the markup: the core
        // customer endpoint's own All row carries `id: false`, which is not a filter value.
        $this->assertStringContainsString('value="'.ALL.'"', $html);
    }

    public function test_the_filter_badge_counts_only_filters_actually_in_force(): void
    {
        $this->assertStringNotContainsString('id="filter_count"', $this->page(),
            'with nothing filtered the badge must not render at all');

        $driver = $this->rideDriver();
        $html = $this->page('?driver_id='.$driver->id.'&shared=shared&customer_id='.ALL);

        $this->assertStringContainsString('id="filter_count"', $html);
        $this->assertStringContainsString('>2</span>', $html,
            'driver and shared are set; "all customers" is not a filter');
    }

    private function filterOptions(string $route, string $query = ''): array
    {
        $admin = Admin::find(1);

        $response = $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])->getJson(route($route).$query);

        $response->assertOk();

        return $response->json();
    }

    /**
     * The two people filters are fetched as they are typed into.
     *
     * Every active customer and approved driver used to be written into this page's HTML on every
     * load, opened drawer or not — hundreds of `<option>` tags nobody had asked for.
     */
    public function test_the_people_filters_are_not_embedded_in_the_page(): void
    {
        $html = $this->page();

        $this->assertStringContainsString(route('admin.users.customer.select-list'), $html);
        $this->assertStringContainsString(route('admin.users.rider.get-deliverymen'), $html);

        $customers = DB::table('users')->where('status', 1)->count();
        $this->assertGreaterThan(20, $customers, 'the fixture database must have enough customers to make this measurable');

        $this->assertLessThan(20, substr_count($html, 'name="customer_id"') * 1 + substr_count($html, '<option value="'),
            'the drawer must not carry the whole customer table');
    }

    public function test_the_customer_endpoint_answers_what_was_typed(): void
    {
        $customer = $this->rideCustomer();

        $hit = $this->filterOptions('admin.users.customer.select-list', '?q='.urlencode($customer->f_name));

        $this->assertNotEmpty($hit);
        $this->assertTrue(collect($hit)->contains(fn ($row) => $row['id'] === $customer->id),
            'searching a customer by name must find them');
        $this->assertLessThanOrEqual(8, count($hit), 'the endpoint is paged, not the whole table');

        // Finding the right row proves nothing on its own: an unfiltered first page would contain
        // it too. Every row coming back has to match what was typed.
        foreach ($hit as $row) {
            $this->assertStringContainsStringIgnoringCase($customer->f_name, $row['text'],
                'the endpoint returned a customer who does not match the search term');
        }

        $this->assertEmpty(
            $this->filterOptions('admin.users.customer.select-list', '?q=zzzznobodyhasthisname'),
            'a term nobody matches must come back empty, not with the first page of everyone',
        );
    }

    public function test_the_driver_endpoint_answers_what_was_typed(): void
    {
        $driver = $this->rideDriver();

        $hit = $this->filterOptions('admin.users.rider.get-deliverymen', '?q='.urlencode($driver->f_name));

        $this->assertTrue(collect($hit)->contains(fn ($row) => $row['id'] === $driver->id));
        $this->assertLessThanOrEqual(8, count($hit));

        foreach ($hit as $row) {
            $this->assertStringContainsStringIgnoringCase($driver->f_name, $row['text']);
        }

        $this->assertEmpty($this->filterOptions('admin.users.rider.get-deliverymen', '?q=zzzznobodyhasthisname'));
    }

    public function test_the_chosen_person_still_shows_after_a_reload(): void
    {
        $driver = $this->rideDriver();
        $html = $this->page('?driver_id='.$driver->id);

        $this->assertStringContainsString('<option value="'.$driver->id.'" selected>', $html,
            'an ajax select renders no options, so the one in force has to be printed server side');
        $this->assertStringContainsString(trim($driver->f_name.' '.$driver->l_name), $html);
    }

    public function test_a_driver_filter_narrows_the_list(): void
    {
        $mine = $this->ride(['current_status' => ONGOING, 'ongoing_at' => now()]);
        $other = $this->ride([
            'customer_id' => $this->anotherCustomer()->id,
            'driver_id' => $this->anotherDriver()->id,
            'current_status' => ONGOING,
            'ongoing_at' => now(),
        ]);

        $html = $this->page('?driver_id='.$mine->driver_id);

        $this->assertStringContainsString((string) $mine->getKey(), $html);
        $this->assertStringNotContainsString('>'.$other->getKey().'<', $html,
            'the drawer posts driver_id and the list must honour it');
    }
}
