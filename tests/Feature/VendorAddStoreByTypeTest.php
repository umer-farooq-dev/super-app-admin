<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The vendor's Add New Store follows the business type, as the admin's Add store / provider pages
 * do (2026-11-19): the time is "delivery", "pickup" (rental) or "service" (service) time, and a
 * rental store asks for -- and saves -- its pickup zones. The vendor app's add / update ask the same:
 * a rental store needs pickup zones, and every store needs its time.
 */
class VendorAddStoreByTypeTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Type', 'l_name' => 'Probe', 'email' => 'type-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'login_remember_token' => Str::random(40), 'auth_token' => Str::random(40),
        ]);
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_the_form_labels_the_time_correctly_and_hides_pickup_zones_until_rental(): void
    {
        $html = $this->asVendor()->get(route('vendor.business.stores.create'))->assertOk()->getContent();

        $this->assertStringNotContainsString('Delivry', $html);
        $this->assertStringContainsString('<span id="biz-time-label">'.translate('Approximate delivery time').'</span>', $html);
        $this->assertMatchesRegularExpression('/id="biz-pickup-zones"\s+hidden/', $html);
        $this->assertMatchesRegularExpression('/name="pickup_zones\[\]"[^>]*disabled/s', $html);
        // The labels the script swaps in.
        $this->assertStringContainsString(json_encode(translate('Approximate pickup time')), $html);
        $this->assertStringContainsString(json_encode(translate('Approximate service time')), $html);
    }

    public function test_the_zones_business_types_carry_their_type(): void
    {
        $template = $this->template(['grocery', 'food', 'pharmacy', 'ecommerce', 'rental', 'service']);

        $types = collect($this->asVendor()->getJson(route('vendor.business.stores.modules', ['zone_id' => $template->zone_id]))->assertOk()->json())
            ->pluck('type', 'id');

        $this->assertNotEmpty($types);
        $this->assertSame($template->module->module_type, $types[$template->module_id] ?? null);
    }

    public function test_a_rental_store_needs_pickup_zones_and_saves_them(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('Rental addon is not published');
        }

        Storage::fake('public');
        $template = $this->template(['rental']);

        $refused = $this->asVendor()->post(route('vendor.business.stores.store'), $this->form($template))->assertOk()->json('errors');
        $this->assertSame('pickup_zones', $refused[0]['code'] ?? null);

        $this->asVendor()->post(route('vendor.business.stores.store'), $this->form($template) + ['pickup_zones' => [(string) $template->zone_id]])
            ->assertOk()->assertJson(['redirect' => route('vendor.business.stores.plan-draft')]);
        $this->asVendor()->post(route('vendor.business.stores.save-draft-plan'), ['business_plan' => 'commission'])->assertRedirect();

        $store = Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->latest('id')->firstOrFail();
        $this->assertSame([(int) $template->zone_id], json_decode($store->pickup_zone_id, true));
    }

    public function test_a_non_rental_store_saves_no_pickup_zones(): void
    {
        Storage::fake('public');
        $template = $this->template(['grocery', 'food', 'pharmacy']);

        // Even if some reach the server, they are not stored for a non-rental type.
        $this->asVendor()->post(route('vendor.business.stores.store'), $this->form($template) + ['pickup_zones' => [(string) $template->zone_id]])
            ->assertOk()->assertJson(['redirect' => route('vendor.business.stores.plan-draft')]);
        $this->asVendor()->post(route('vendor.business.stores.save-draft-plan'), ['business_plan' => 'commission'])->assertRedirect();

        $store = Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->latest('id')->firstOrFail();
        $this->assertNull($store->pickup_zone_id);
    }

    public function test_the_app_requires_pickup_zones_for_a_rental_store_and_saves_them(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('Rental addon is not published');
        }

        Storage::fake('public');
        $template = $this->template(['rental']);
        $payload = $this->appForm($template) + ['business_plan' => 'commission'];

        $this->post('/api/v1/vendor/business/stores', $payload, $this->appHeaders())
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'pickup_zones');

        $storeId = $this->post('/api/v1/vendor/business/stores', $payload + ['pickup_zones' => [$template->zone_id]], $this->appHeaders())
            ->assertStatus(201)->json('content.store_id');
        $this->assertSame([(int) $template->zone_id], json_decode(Store::withoutGlobalScopes()->find($storeId)->pickup_zone_id, true));

        // An update must keep naming them too.
        $this->post('/api/v1/vendor/business/stores/update', $this->appForm($template) + ['store_id' => $storeId], $this->appHeaders())
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'pickup_zones');
    }

    public function test_the_app_requires_the_time_for_every_store(): void
    {
        Storage::fake('public');
        $template = $this->template(['grocery', 'food', 'pharmacy']);

        foreach (['minimum_delivery_time', 'maximum_delivery_time', 'delivery_time_type'] as $field) {
            $payload = $this->appForm($template) + ['business_plan' => 'commission'];
            unset($payload[$field]);

            $codes = array_column($this->post('/api/v1/vendor/business/stores', $payload, $this->appHeaders())
                ->assertStatus(422)->json('errors'), 'code');
            $this->assertContains($field, $codes, $field.' is required');
        }
    }

    private function appForm(Store $template): array
    {
        $form = $this->form($template);
        $form['name'] = $form['name'][0];
        $form['address'] = $form['address'][0];
        unset($form['lang']);

        return $form;
    }

    private function appHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }

    private function template(array $types): Store
    {
        return Store::withoutGlobalScopes()->with('module')
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', $types)->where('status', 1))
            ->approved()->orderBy('id')->first()
            ?? $this->markTestSkipped('needs an approved '.implode('/', $types).' store');
    }

    private function form(Store $template): array
    {
        return [
            'lang' => ['default'], 'name' => ['Type Probe'], 'address' => ['1 Probe Road'],
            'latitude' => $template->latitude, 'longitude' => $template->longitude,
            'zone_id' => $template->zone_id, 'module_id' => $template->module_id,
            'email' => 'type-probe-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'logo' => UploadedFile::fake()->image('logo.png'),
            'cover_photo' => UploadedFile::fake()->image('cover.png'),
            'tin' => 'TIN-'.random_int(100000, 999999), 'tin_expire_date' => now()->addYear()->toDateString(),
        ];
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token]);
    }
}
