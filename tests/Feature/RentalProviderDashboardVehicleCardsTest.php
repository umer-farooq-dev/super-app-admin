<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * The rental provider dashboard carries the store dashboard's two item rails, for vehicles: Top
 * booked vehicles (by trips) and Top rated vehicles, as item cards opening the vehicle, only the
 * provider's own, with the rental empty state when there is nothing yet.
 */
class RentalProviderDashboardVehicleCardsTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('needs the Rental addon');
        }
    }

    public function test_the_dashboard_lists_the_providers_own_vehicles_as_cards(): void
    {
        $template = $this->storeTemplateOrSkip('rental');
        $vendor = $this->makeVendor($template->zone_id);
        $provider = $this->copyStoreTo($vendor, $template, ['zone_id' => $template->zone_id]);

        $source = (array) (DB::table('vehicles')->first() ?? $this->markTestSkipped('needs a vehicle row to copy'));
        unset($source['id']);
        $name = 'Card vehicle '.Str::random(5);
        $vehicleId = DB::table('vehicles')->insertGetId(array_merge($source, [
            'provider_id' => $provider->id, 'name' => $name, 'slug' => Str::slug($name),
            'total_trip' => 7, 'avg_rating' => 4.5, 'total_reviews' => 2,
        ]));
        // Another provider's vehicle with more trips must not show.
        $otherName = 'Other vehicle '.Str::random(5);
        DB::table('vehicles')->insert(array_merge($source, ['name' => $otherName, 'slug' => Str::slug($otherName), 'total_trip' => 9999, 'avg_rating' => 5]));

        $html = $this->asVendor($vendor, $provider)->get(route('vendor.providerDashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('Top booked vehicles', $html);
        $this->assertStringContainsString('Top rated vehicles', $html);
        $this->assertSame(2, substr_count($html, 'class="mdb-icards"'));
        $this->assertSame(2, preg_match_all('#<a class="mdb-icard"\s+href="'.preg_quote(route('vendor.vehicle.details', $vehicleId), '#').'"#', $html));
        $this->assertStringContainsString('Reviews: 2', $html);
        $this->assertStringNotContainsString($otherName, $html);
    }

    public function test_a_provider_with_no_trips_sees_the_rental_empty_states(): void
    {
        $template = $this->storeTemplateOrSkip('rental');
        $vendor = $this->makeVendor($template->zone_id);
        $provider = $this->copyStoreTo($vendor, $template, ['zone_id' => $template->zone_id]);

        $html = $this->asVendor($vendor, $provider)->get(route('vendor.providerDashboard'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'mdb-empty mdb-empty--rail'));
        $this->assertStringContainsString('No top booked vehicles yet', $html);
        $this->assertStringContainsString('Vehicles will appear here once customers start booking trips', $html);
        $this->assertStringContainsString('No top rated vehicles yet', $html);
    }
}
