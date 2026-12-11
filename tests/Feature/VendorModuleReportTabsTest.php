<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class VendorModuleReportTabsTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $food;

    private Store $rental;

    private Store $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental') || ! addon_published_status('Service')) {
            $this->markTestSkipped('Rental and Service addons must both be published');
        }

        $food = Store::withoutGlobalScopes()->approved()->withModuleType('food')->first();
        $rental = Store::withoutGlobalScopes()->approved()->withModuleType('rental')->first();
        $service = Store::withoutGlobalScopes()->approved()->withModuleType('service')->first();
        if (! $food || ! $rental || ! $service) {
            $this->markTestSkipped('dataset needs approved food, rental and service stores');
        }

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Module', 'l_name' => 'Reporter',
            'email' => 'module-report-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED,
            'status' => 1,
            'zone_id' => $food->zone_id,
            'login_remember_token' => Str::random(40),
        ]);

        $this->food = $this->copyStore($food, 'Food');
        $this->rental = $this->copyStore($rental, 'Rental');
        $this->service = $this->copyStore($service, 'Service');
    }

    public function test_expense_tabs_show_only_the_corresponding_module_records(): void
    {
        $this->expense($this->food, 'order_module_marker');
        $this->expense($this->rental, 'rental_module_marker');
        $this->expense($this->service, 'service_module_marker');

        $this->asVendor()->get(route('vendor.report.expense-report'))
            ->assertOk()
            ->assertSee('Order modules')->assertSee('Rental module')->assertSee('Service module')
            ->assertSee('Order module marker')->assertDontSee('Rental module marker')->assertDontSee('Service module marker');

        $this->asVendor()->get(route('vendor.report.expense-report', ['tab' => 'rental']))
            ->assertOk()->assertSee('Rental module marker')
            ->assertDontSee('Order module marker')->assertDontSee('Service module marker');

        $this->asVendor()->get(route('vendor.report.expense-report', ['tab' => 'service']))
            ->assertOk()->assertSee('Service module marker')
            ->assertDontSee('Order module marker')->assertDontSee('Rental module marker');
    }

    public function test_vat_tabs_show_only_the_corresponding_module_records(): void
    {
        $tripId = $this->copyTaxableRow('trips', 'provider_id', $this->rental->id, 'trip_status');
        $bookingId = $this->copyTaxableRow('service_bookings', 'provider_id', $this->service->id, 'booking_status');

        $this->asVendor()->get(route('vendor.report.vendorTax', ['tab' => 'rental']))
            ->assertOk()->assertSee('Rental module')->assertSee('#'.$tripId)->assertDontSee('#'.$bookingId);

        $this->asVendor()->get(route('vendor.report.vendorTax', ['tab' => 'service']))
            ->assertOk()->assertSee('Service module')->assertSee('#'.$bookingId)->assertDontSee('#'.$tripId);
    }

    public function test_a_foreign_provider_cannot_be_selected_from_a_module_tab(): void
    {
        $foreign = Store::withoutGlobalScopes()->withModuleType('rental')
            ->where('vendor_id', '!=', $this->vendor->id)->value('id');
        if (! $foreign) {
            $this->markTestSkipped('dataset needs a foreign rental provider');
        }

        $ownId = $this->copyTaxableRow('trips', 'provider_id', $this->rental->id, 'trip_status');

        $this->asVendor()->get(route('vendor.report.vendorTax', [
            'tab' => 'rental', 'store_id' => $foreign,
        ]))->assertOk()->assertSee('#'.$ownId);
    }

    public function test_module_tabs_are_preserved_in_expense_and_vat_exports(): void
    {
        $this->expense($this->service, 'discount_on_booking');
        $this->copyTaxableRow('trips', 'provider_id', $this->rental->id, 'trip_status');
        $this->copyTaxableRow('service_bookings', 'provider_id', $this->service->id, 'booking_status');

        $this->asVendor()->get(route('vendor.report.expense-export', [
            'tab' => 'service', 'type' => 'csv',
        ]))->assertOk();

        $this->asVendor()->get(route('vendor.report.vendorTaxExport', [
            'tab' => 'rental', 'export_type' => 'csv',
        ]))->assertOk();

        $this->asVendor()->get(route('vendor.report.vendorTaxExport', [
            'tab' => 'service', 'export_type' => 'csv',
        ]))->assertOk();
    }

    /** QA vendor panel row 35: "31 Dec, 2025" was re-parsed as 20:25 of the current year. */
    public function test_vat_export_header_keeps_the_chosen_year(): void
    {
        foreach (['order', 'rental', 'service'] as $tab) {
            $response = $this->asVendor()->get(route('vendor.report.vendorTaxExport', [
                'tab' => $tab, 'export_type' => 'csv', 'dates' => '01/01/2025 - 12/31/2025',
            ]))->assertOk();

            $sheet = file_get_contents($response->baseResponse->getFile()->getPathname());
            $this->assertStringContainsString('01 Jan 2025', $sheet, "{$tab} tab");
            $this->assertStringContainsString('31 Dec 2025', $sheet, "{$tab} tab");
        }
    }

    private function expense(Store $store, string $type): void
    {
        $moduleType = $store->module?->module_type;
        Expense::forceCreate([
            'store_id' => $store->id,
            'created_by' => 'vendor',
            'type' => $type,
            'amount' => 10,
            'description' => '',
            'order_id' => $moduleType === 'food' ? DB::table('orders')->value('id') : null,
            'trip_id' => $moduleType === 'rental' ? DB::table('trips')->value('id') : null,
            'service_booking_id' => $moduleType === 'service' ? DB::table('service_bookings')->value('id') : null,
        ]);
    }

    private function copyTaxableRow(string $table, string $providerColumn, int $providerId, string $statusColumn): int
    {
        $raw = (array) DB::table($table)->first();
        if (! $raw) {
            $this->markTestSkipped("dataset needs a {$table} row");
        }

        unset($raw['id']);
        $raw[$providerColumn] = $providerId;
        $raw[$statusColumn] = 'completed';
        $raw['tax_amount'] = 17.5;
        $raw['created_at'] = now();
        $raw['updated_at'] = now();

        $id = (int) DB::table($table)->insertGetId($raw);

        // The rental VAT report dates a trip by its transaction, like the earning report (row 34).
        if ($table === 'trips') {
            $transaction = (array) DB::table('trip_transactions')->first();
            if (! $transaction) {
                $this->markTestSkipped('dataset needs a trip_transactions row');
            }
            unset($transaction['id']);
            DB::table('trip_transactions')->insert(array_merge($transaction, [
                'trip_id' => $id, 'provider_id' => $providerId, 'created_at' => now(), 'updated_at' => now(),
            ]));
        }

        return $id;
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ]);
    }

    private function copyStore(Store $template, string $label): Store
    {
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => $label.' report '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => strtolower($label).'-report-'.Str::random(6).'@example.test',
            'slug' => strtolower($label).'-report-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
