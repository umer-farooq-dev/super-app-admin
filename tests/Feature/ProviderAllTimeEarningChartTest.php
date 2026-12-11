<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Service\Traits\ServiceReportGeneratorTrait;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * A provider dashboard's All time earning chart runs a year per point from the year the provider
 * was created to this year. A provider created this year has one year only -- a lone dot -- so it
 * is drawn month by month instead.
 */
class ProviderAllTimeEarningChartTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    private function provider(string $type, string $addon, string $createdAt)
    {
        if (! addon_published_status($addon)) {
            $this->markTestSkipped("needs the {$addon} addon");
        }
        $template = $this->storeTemplateOrSkip($type);
        $vendor = $this->makeVendor($template->zone_id);
        $store = $this->copyStoreTo($vendor, $template, ['zone_id' => $template->zone_id]);
        DB::table('stores')->where('id', $store->id)->update(['created_at' => $createdAt]);

        return [$vendor, $store->fresh()];
    }

    private function rentalLabels($vendor, $store): array
    {
        $this->flushSession();

        return $this->asVendor($vendor, $store)->get(route('vendor.commissionOverview', ['commission_overview' => 'all']), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('labels');
    }

    public function test_rental_all_time_starts_at_the_providers_year(): void
    {
        $year = now()->year;

        [$vendor, $store] = $this->provider('rental', 'Rental', ($year - 2).'-06-01 00:00:00');
        $this->assertSame([(string) ($year - 2), (string) ($year - 1), (string) $year], $this->rentalLabels($vendor, $store));

        DB::table('stores')->where('id', $store->id)->update(['created_at' => now()->startOfYear()]);
        $this->assertCount(12, $this->rentalLabels($vendor, $store), 'created this year: month by month');
    }

    public function test_service_all_time_starts_at_the_providers_year(): void
    {
        $year = now()->year;
        [, $store] = $this->provider('service', 'Service', ($year - 1).'-06-01 00:00:00');
        $trend = new class { use ServiceReportGeneratorTrait; };

        $this->assertSame([(string) ($year - 1), (string) $year], $trend->getServiceProviderDashboardTrend($store->id, 'all', null, null)['categories']->all());

        DB::table('stores')->where('id', $store->id)->update(['created_at' => now()->startOfYear()]);
        $this->assertCount(now()->month, $trend->getServiceProviderDashboardTrend($store->id, 'all', null, null)['categories'], 'created this year: month by month');
    }
}
