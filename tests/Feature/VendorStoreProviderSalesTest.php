<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * My Stores and the store details page count a Rental provider's trips and a Service provider's
 * bookings (and their earning), not the `orders` table, which is always empty for them.
 */
class VendorStoreProviderSalesTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    public static function providers(): array
    {
        return [
            'rental' => ['rental', 'Rental', 'trips', 'trip_status', 'trip_transactions', 'trip_id', ['ongoing', 'completed', 'canceled'], 'Total Trip', 'Ongoing Trip'],
            'service' => ['service', 'Service', 'service_bookings', 'booking_status', 'booking_transactions', 'booking_id', ['ongoing', 'completed', 'canceled'], 'Total Booking', 'Ongoing Booking'],
        ];
    }

    /** @dataProvider providers */
    public function test_provider_sales_show_on_the_list_and_the_details_page(string $type, string $addon, string $table, string $statusColumn, string $txTable, string $txKey, array $statuses, string $totalLabel, string $ongoingLabel): void
    {
        if (! addon_published_status($addon)) {
            $this->markTestSkipped("needs the {$addon} addon");
        }

        $template = $this->storeTemplateOrSkip($type);
        $vendor = $this->makeVendor($template->zone_id);
        $provider = $this->copyStoreTo($vendor, $template, ['zone_id' => $template->zone_id]);

        $source = (array) (DB::table($table)->first() ?? $this->markTestSkipped("needs a {$table} row to copy"));
        unset($source['id']);
        $saleIds = [];
        foreach ($statuses as $status) {
            $saleIds[] = DB::table($table)->insertGetId(array_merge($source, ['provider_id' => $provider->id, $statusColumn => $status]));
        }

        $tx = (array) (DB::table($txTable)->first() ?? $this->markTestSkipped("needs a {$txTable} row to copy"));
        unset($tx['id']);
        DB::table($txTable)->insert(array_merge($tx, ['provider_id' => $provider->id, $txKey => $saleIds[1], 'store_amount' => 123.45]));

        $list = $this->asVendor($vendor)->get(route('vendor.business.stores.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#'.preg_quote($provider->name, '#').'.*?<td class="text-center">3</td>#s', $list);

        $details = $this->asVendor($vendor)->get(route('vendor.business.stores.show', $provider->id))->assertOk()->getContent();
        $stat = fn (string $label, string $value) => '#sd-stat__label">'.preg_quote($label, '#').'</span>\s*<span class="sd-stat__value">'.preg_quote($value, '#').'<#';
        $this->assertMatchesRegularExpression($stat($totalLabel, '3'), $details);
        $this->assertMatchesRegularExpression($stat($ongoingLabel, '1'), $details);
        $this->assertMatchesRegularExpression($stat('Completed', '1'), $details);
        $this->assertStringContainsString('123.45', $details);
    }
}
