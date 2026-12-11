<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\Vendor;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Add Vehicle, final Figma (A1, A3): the name and description labels point at their own fields
 * (both language branches), and the other-charge card is two blocks: "Fuel & toll rules" and
 * "Security deposit for self driven". Admin and vendor share the pricing partial.
 */
class RentalVehicleWizardLabelsTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        Storage::fake('public');
        app()->setLocale('en');

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'labels-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
        DB::table('stores')->where('id', $this->storeId)->update(['item_section' => 1]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    /** Sets the `language` business setting (empty string = the no-language branch) and drops every cache of it. */
    private function setLanguages(array $languages): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['key' => 'language'],
            ['value' => $languages ? json_encode($languages) : '']
        );
        Helpers::clearBusinessSettingsCache();
        BusinessSettingService::forgetCache();
    }

    private function adminPage(string $route, mixed $param = null): string
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
            'local' => 'en',
        ])->get($param === null ? route($route) : route($route, $param))->assertOk()->getContent();
    }

    private function vendorPage(string $route, mixed $param = null): string
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
            'local' => 'en',
        ])->get($param === null ? route($route) : route($route, $param))->assertOk()->getContent();
    }

    /** @return array<string, array{0: string}> */
    public static function panels(): array
    {
        return ['admin' => ['admin'], 'vendor' => ['vendor']];
    }

    /** @return array<string, array{0: bool}> */
    public static function languageBranches(): array
    {
        return ['with languages' => [true], 'without languages' => [false]];
    }

    /** The create page of a panel: admin or vendor. */
    private function createPage(string $panel): string
    {
        return $panel === 'admin'
            ? $this->adminPage('admin.rental.provider.vehicle.create')
            : $this->vendorPage('vendor.vehicle.create');
    }

    /** The General Information card: from its heading to the thumbnail label that closes the name/description column. */
    private function generalCard(string $html): string
    {
        $name = strpos($html, 'id="default_name"');
        $this->assertNotFalse($name, 'the name input must have id="default_name"');
        $start = strrpos(substr($html, 0, $name), 'General information');
        $this->assertNotFalse($start, 'the General information card heading is missing');
        $end = strpos($html, 'Vehicle thumbnail', $name);
        $this->assertNotFalse($end, 'the thumbnail label closes the card');

        return substr($html, $start, $end - $start);
    }

    private function assertLabelsPointAtFields(string $html, bool $withLanguages): void
    {
        $fields = ['default_name', 'default_description'];
        if ($withLanguages) {
            foreach (['en', 'bn'] as $lang) {
                $fields[] = $lang.'_name';
                $fields[] = $lang.'_description';
            }
        }
        foreach ($fields as $field) {
            $this->assertStringContainsString('for="'.$field.'"', $html, "a label must point at $field");
            $this->assertStringContainsString('id="'.$field.'"', $html, "the field $field must exist");
            $this->assertSame(1, substr_count($html, 'id="'.$field.'"'), "id $field must be unique");
        }
        $this->assertStringNotContainsString('for="exampleFormControlInput1"', $this->generalCard($html));
    }

    #[DataProvider('languageBranches')]
    public function test_admin_create_labels_point_at_their_fields(bool $withLanguages): void
    {
        $this->setLanguages($withLanguages ? ['en', 'bn'] : []);

        $this->assertLabelsPointAtFields($this->createPage('admin'), $withLanguages);
    }

    #[DataProvider('languageBranches')]
    public function test_vendor_create_labels_point_at_their_fields(bool $withLanguages): void
    {
        $this->setLanguages($withLanguages ? ['en', 'bn'] : []);

        $this->assertLabelsPointAtFields($this->createPage('vendor'), $withLanguages);
    }

    #[DataProvider('panels')]
    public function test_other_charge_card_follows_the_vendor_frame(string $panel): void
    {
        $html = $this->createPage($panel);

        $fuelHeading = strpos($html, e(translate('messages.Fuel & toll rules')));
        $depositHeading = strpos($html, e(translate('messages.Security deposit for self driven')));
        $this->assertNotFalse($fuelHeading, 'the "Fuel & toll rules" heading is missing');
        $this->assertNotFalse($depositHeading, 'the "Security deposit for self driven" heading is missing');
        $this->assertLessThan($depositHeading, $fuelHeading, 'fuel & toll block comes first');

        // Neutral heading (OQ2): not "for Self Driven", and no driver-driven note.
        $this->assertDoesNotMatchRegularExpression('/Fuel (&amp;|&) toll rules for self driven/i', $html);
        $this->assertStringNotContainsString('Fuel and toll costs are included in the rental fare', $html);

        // Fuel block: both switches and labels sit between the two headings.
        $fuelBlock = substr($html, $fuelHeading, $depositHeading - $fuelHeading);
        $this->assertStringContainsString('name="customer_bears_fuel_cost"', $fuelBlock);
        $this->assertStringContainsString('name="customer_bears_toll_cost"', $fuelBlock);
        $this->assertStringContainsString('Customer bears fuel cost', $fuelBlock);
        $this->assertStringContainsString('Customer bears toll cost', $fuelBlock);
        $this->assertStringNotContainsString('security_deposit', $fuelBlock, 'the deposit does not belong to the fuel block');

        // Deposit block: heading text, boxed switch, amount label with the currency.
        $depositBlock = substr($html, $depositHeading, 6000);
        $this->assertStringContainsString(e(translate('messages.Deposit money required?')), $depositBlock);
        $this->assertMatchesRegularExpression('/<label class="toggle-switch h--45px[^"]*" for="security_deposit_status">/', $depositBlock);
        $this->assertSame(1, substr_count($html, 'id="security_deposit_status"'), 'the switch id must stay unique');
        $currency = preg_quote(Helpers::currency_symbol(), '/');
        $this->assertMatchesRegularExpression(
            '/<label class="input-label" for="security_deposit">\s*Deposit amount \('.$currency.'\)<span class="text-danger rental-required-mark[^"]*">\*<\/span>/',
            $depositBlock
        );
        // The asterisk follows the switch: hidden while it is off (the amount is disabled then).
        $off = ! preg_match('/id="security_deposit_status"[^>]*checked/', $depositBlock);
        $this->assertSame($off, (bool) preg_match('/rental-required-mark d-none/', $depositBlock));
        $this->assertStringContainsString('name="security_deposit"', $depositBlock);
    }

    #[DataProvider('panels')]
    public function test_extra_time_block_keeps_unit_and_labels(string $panel): void
    {
        $html = $this->createPage($panel);

        $this->assertStringContainsString('name="extra_time_charge_unit"', $html);
        $this->assertMatchesRegularExpression('/<option value="minute"/', $html);
        $this->assertMatchesRegularExpression('/<option value="hour"/', $html);
        $this->assertStringContainsString('Extra charge for driver driven', $html);
        $this->assertStringContainsString('Extra charge for self driven', $html);
    }

    #[DataProvider('panels')]
    public function test_self_driven_extra_charge_field_keeps_its_hide_hook(string $panel): void
    {
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['self_driven_status' => 0]);
        DB::table('vehicle_prices')->where(['vehicle_id' => $this->vehicleId, 'driven_by' => 'self'])->delete();

        $html = $panel === 'admin'
            ? $this->adminPage('admin.rental.provider.vehicle.edit', $this->vehicleId)
            : $this->vendorPage('vendor.vehicle.edit', $this->vehicleId);

        $this->assertMatchesRegularExpression(
            '/<[^>]*class="[^"]*\brental-extra-charge-field\b[^"]*"[^>]*data-flow="self"|<[^>]*data-flow="self"[^>]*class="[^"]*\brental-extra-charge-field\b[^"]*"/',
            $html
        );
    }

    #[DataProvider('panels')]
    public function test_pricing_labels_are_unchanged(string $panel): void
    {
        $html = $this->createPage($panel);

        foreach (['Pricing & discounts', 'Round way stay charge', 'Discount for driver driven'] as $label) {
            $this->assertStringContainsString(e(translate('messages.'.$label)), $html, "\"$label\" must stay");
        }
    }
}
