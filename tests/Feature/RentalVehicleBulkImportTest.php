<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Vehicle bulk import, both panels.
 *
 * The sheet decides the provider on the admin screen and is ignored on the provider screen, which
 * writes its own store and refuses a sheet naming another store's vehicle. Neither had a test.
 */
class RentalVehicleBulkImportTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;
    private Vendor $vendor;
    private int $otherStoreId;
    private int $otherVehicleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Veh', 'l_name' => 'Admin', 'email' => 'veh-probe-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();

        $this->otherStoreId = DB::table('stores')->insertGetId([
            'name' => 'Other provider', 'phone' => '01700000222', 'vendor_id' => DB::table('vendors')->orderByDesc('id')->value('id'),
            'zone_id' => $this->zoneId, 'module_id' => $this->moduleId, 'status' => 1, 'active' => 1,
            'store_business_model' => 'commission', 'latitude' => $this->lat, 'longitude' => $this->lng,
            'minimum_order' => 0, 'tax' => 0, 'approval_status' => 'approved', 'delivery_time' => '10-20 min',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->otherVehicleId = DB::table('vehicles')->insertGetId([
            'name' => 'Other sedan', 'provider_id' => $this->otherStoreId, 'zone_id' => $this->zoneId, 'status' => 1,
            'trip_hourly' => 1, 'hourly_price' => 30, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    public function test_the_admin_sheet_names_the_provider_and_the_panel_overrides_it(): void
    {
        // The sheet points at a different provider than the one signed in.
        $admin = $this->importCase('admin', 'import', [$this->row('AAA')]);
        $this->assertSame(1, $admin['vehicles']);
        $this->assertSame(['sheet'], $admin['new_row_providers'], 'the admin honours the sheet\'s ProviderId');

        $provider = $this->importCase('provider', 'import', [$this->row('BBB')]);
        $this->assertSame(1, $provider['vehicles']);
        $this->assertSame(['own'], $provider['new_row_providers'], 'the provider panel writes its own store');
    }

    public function test_an_insert_syncs_the_rates_and_the_thumbnail(): void
    {
        foreach (['admin', 'provider'] as $panel) {
            $one = $this->importCase($panel, 'import', [$this->row('ONE')]);
            $this->assertSame(1, $one['vehicles'], $panel);
            $this->assertSame(3, $one['prices'], $panel.': a raw insert fires no model event, so the rates are synced explicitly');
            $this->assertSame(1, $one['storages'], $panel);

            $two = $this->importCase($panel, 'import', [$this->row('X'), $this->row('Y')]);
            $this->assertSame(2, $two['vehicles'], $panel);
            $this->assertSame(6, $two['prices'], $panel);
        }
    }

    public function test_a_row_missing_a_required_column_writes_nothing(): void
    {
        foreach (['admin', 'provider'] as $panel) {
            foreach ([['Name' => ''], ['ZoneId' => ''], ['CategoryId' => ''], ['BrandId' => '']] as $blank) {
                $result = $this->importCase($panel, 'import', [array_merge($this->row('ZZZ'), $blank)]);

                $this->assertSame(0, $result['vehicles'], $panel.' '.key($blank));
                $this->assertSame('error:Please fill all required fields', $result['toast'], $panel.' '.key($blank));
            }
        }
    }

    public function test_the_update_mode_edits_by_id(): void
    {
        foreach (['admin', 'provider'] as $panel) {
            $result = $this->importCase($panel, 'update', [array_merge($this->row('RENAMED'), ['Id' => $this->vehicleId])]);

            $this->assertSame('RENAMED', $result['fixture_name'], $panel);
            $this->assertSame(0, $result['vehicles'], $panel.': an edit adds no row');
        }
    }

    public function test_a_sheet_whose_ids_are_all_unknown_is_refused(): void
    {
        foreach (['admin', 'provider'] as $panel) {
            $result = $this->importCase($panel, 'update', [array_merge($this->row('EEE'), ['Id' => 99887766])]);

            $this->assertSame(0, $result['vehicles'], $panel);
            $this->assertSame('error:Vehicle doesnt exist at the database', $result['toast'], $panel);
        }
    }

    /**
     * Defect D-83, pinned as it behaves today: the guard asks only whether *any* id in the sheet
     * exists, so one real id carries the rest, and an unknown id is inserted as a new vehicle --
     * without the sheet's id -- rather than refused.
     */
    public function test_one_real_id_carries_an_unknown_one_which_becomes_a_new_vehicle(): void
    {
        $result = $this->importCase('admin', 'update', [
            array_merge($this->row('KEPT'), ['Id' => $this->vehicleId]),
            array_merge($this->row('NEWROW'), ['Id' => 99887767]),
        ]);

        $this->assertSame('KEPT', $result['fixture_name']);
        $this->assertSame(1, $result['vehicles']);
        $this->assertNull($result['explicit_id_row'], 'the sheet id is dropped; the row gets a fresh one');
    }

    public function test_the_provider_cannot_touch_another_stores_vehicle(): void
    {
        $refused = $this->importCase('provider', 'update', [array_merge($this->row('STOLEN'), ['Id' => $this->otherVehicleId])]);

        $this->assertSame('Other sedan', $refused['foreign_name'], 'the other store\'s vehicle is untouched');
        $this->assertStringStartsWith('error:These vehicles do not belong to your provider', $refused['toast']);

        // The admin manages every provider, so for them the same sheet is a normal edit.
        $allowed = $this->importCase('admin', 'update', [array_merge($this->row('STOLEN'), ['Id' => $this->otherVehicleId])]);
        $this->assertSame('STOLEN', $allowed['foreign_name']);
    }

    private function row(string $name): array
    {
        return [
            'Id' => 'x', 'Name' => $name, 'Description' => 'desc', 'Thumbnail' => 'thumb.png', 'Images' => '[]',
            'ZoneId' => $this->zoneId, 'ProviderId' => $this->otherStoreId, 'BrandId' => 1, 'CategoryId' => 1,
            'Model' => 'M1', 'Type' => 'family', 'EngineCapacity' => '1500', 'EnginePower' => '100',
            'SeatingCapacity' => '4', 'AirCondition' => 1, 'FuelType' => 'petrol', 'TransmissionType' => 'automatic',
            'MultipleVehicles' => 0, 'TripHourly' => 1, 'TripDistance' => 0, 'HourlyPrice' => 25,
            'TripDayWise' => 0, 'DayWisePrice' => 0, 'DistancePrice' => 0, 'DiscountType' => 'percent',
            'DiscountPrice' => 5, 'Tag' => 'tag', 'Documents' => '[]', 'Status' => 1, 'NewTag' => 1,
        ];
    }

    private function importCase(string $panel, string $button, array $rows): array
    {
        $headers = array_keys($rows[0]);
        $csv = implode(',', $headers)."\n";
        foreach ($rows as $r) {
            $csv .= implode(',', array_map(fn ($v) => (string) $v, array_values($r)))."\n";
        }

        return $this->importRaw($panel, $button, $csv);
    }

    private function importRaw(string $panel, string $button, string $csv): array
    {
        DB::beginTransaction();
        try {
            $path = tempnam(sys_get_temp_dir(), 'veh').'.csv';
            file_put_contents($path, $csv);
            $file = new UploadedFile($path, 'sheet.csv', 'text/csv', null, true);

            // The admin POST route carries no ->name() (see the route-name defect), so it is
            // addressed by its URL exactly as the admin blade does.
            $route = $panel === 'admin'
                ? '/admin/rental/provider/vehicle/bulk-import'
                : route('vendor.vehicle.bulk_import.store');

            $before = $this->counts();
            $response = ($panel === 'admin' ? $this->asAdmin() : $this->asVendor())
                ->post($route, ['products_file' => $file, 'button' => $button]);
            $after = $this->counts();

            $toast = collect(session('toastr::messages') ?? [])->last();

            return [
                'http' => $response->getStatusCode(),
                'vehicles' => $after['vehicles'] - $before['vehicles'],
                'prices' => $after['prices'] - $before['prices'],
                'storages' => $after['storages'] - $before['storages'],
                'fixture_name' => DB::table('vehicles')->where('id', $this->vehicleId)->value('name'),
                'foreign_name' => DB::table('vehicles')->where('id', $this->otherVehicleId)->value('name'),
                'explicit_id_row' => DB::table('vehicles')->where('id', 99887767)->value('name'),
                // Labelled, not raw: the fixture's store ids are auto-increment and move every run.
                'new_row_providers' => DB::table('vehicles')->where('id', '>', $this->otherVehicleId)
                    ->orderBy('id')->pluck('provider_id')
                    ->map(fn ($v) => (int) $v === $this->storeId ? 'own' : ((int) $v === $this->otherStoreId ? 'sheet' : 'other:'.$v))
                    ->all(),
                // The ownership refusal names the offending vehicle id, which is auto-increment.
                'toast' => $toast ? preg_replace('/\\d{3,}/', '<id>', ($toast['type'] ?? '?').':'.($toast['message'] ?? '?')) : null,
            ];
        } finally {
            DB::rollBack();
        }
    }

    private function counts(): array
    {
        return [
            'vehicles' => DB::table('vehicles')->count(),
            'prices' => DB::table('vehicle_prices')->count(),
            'storages' => DB::table('storages')->count(),
        ];
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }
}
