<?php

namespace Tests\Feature;

use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\VehiclePricingInput;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * QA "Vendor panel issues" reopened rows: VEN-R19 (the fixed-discount error names the fare it was
 * compared with) and VEN-R27 (driver details shows the provider for drivers saved without one).
 */
class RentalVendorPanelReopenFixesTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
    }

    private function discountErrors(float $discount): ?string
    {
        $request = Request::create('/', 'POST', [
            'driver_driven_status' => 1,
            'self_driven_status' => 0,
            'prices' => ['driver' => [
                'hourly' => ['status' => 1, 'price' => 100],
                'day_wise' => ['status' => 1, 'price' => 700],
                'monthly' => ['status' => 1, 'price' => 9000],
                'round_way' => ['status' => 1, 'price' => 10],
            ]],
            'driver_discount_type' => 'amount',
            'driver_discount' => $discount,
        ]);

        $store = \App\Models\Store::find($this->storeId);

        return VehiclePricingInput::errors($request, $store)?->first('driver_discount') ?: null;
    }

    public function test_a_fixed_discount_above_the_lowest_fare_names_that_fare(): void
    {
        $message = $this->discountErrors(15);

        $this->assertNotNull($message);
        $this->assertStringContainsString('lowest fare', $message);
        $this->assertStringContainsString(ucfirst(\Modules\Rental\Support\RentalTripTypes::label('round_way')), $message);
        $this->assertStringContainsString('10.00', $message);
        $this->assertStringContainsString('/'.app(\App\Services\System\DistanceService::class)->unitLabel(), $message);
    }

    public function test_a_fixed_discount_at_or_below_the_lowest_fare_passes(): void
    {
        $this->assertNull($this->discountErrors(10));
        $this->assertNull($this->discountErrors(5));
    }

    public function test_driver_details_shows_this_provider_for_a_driver_saved_without_one(): void
    {
        $vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
        DB::table('stores')->where('id', $this->storeId)->update(['name' => 'VEN-R27 provider']);

        $driverId = DB::table('vehicle_drivers')->insertGetId([
            'provider_id' => null, 'vendor_id' => $vendor->id, 'zone_id' => $this->zoneId,
            'first_name' => 'New', 'last_name' => 'Driver', 'email' => 'ven-r27-'.Str::random(6).'@example.com',
            'phone' => '+1555'.random_int(1000000, 9999999), 'image' => 'def.png', 'identity_type' => 'passport',
            'identity_number' => 'X1', 'identity_image' => '[]', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => $this->storeId])
            ->get(route('vendor.driver.details', $driverId))
            ->assertOk()
            ->getContent();

        $doc = new \DOMDocument();
        @$doc->loadHTML($html);
        $block = (new \DOMXPath($doc))->query("//h5[normalize-space()='".translate('Provider information')."']/following-sibling::*[1]")->item(0);

        $this->assertNotNull($block, 'the Provider information block is missing');
        $this->assertStringContainsString('VEN-R27 provider', $block->textContent);
    }
}
