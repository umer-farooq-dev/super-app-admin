<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\Vendor\VendorLayoutService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

/** Row 75 / row 65: the vendor's own store lists (panel switcher, app cards) never showed the badge. */
class VendorSideVerifiedBadgeTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $badged;

    private Store $plain;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->approved()->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved grocery/food/pharmacy store');
        }

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Badge', 'l_name' => 'Owner', 'email' => 'badge-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $template->zone_id,
            'auth_token' => Str::random(40),
        ]);

        $this->badged = $this->copyStore($template, 1);
        $this->plain = $this->copyStore($template, 0);

        BusinessSetting::updateOrCreate(['key' => 'verified_seller_badge'], ['value' => '1']);
        Helpers::clearBusinessSettingsCache();
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    private function copyStore(Store $template, int $verified): Store
    {
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $id = DB::table('stores')->insertGetId(array_merge($raw, [
            'vendor_id' => $this->vendor->id, 'name' => 'Badge store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999), 'email' => 'bs-'.Str::random(6).'@example.test',
            'slug' => 'bs-'.Str::random(8), 'approval_status' => Store::APPROVAL_APPROVED, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]));
        DB::table('store_configs')->where('store_id', $id)->delete();
        DB::table('store_configs')->insert(['store_id' => $id, 'verified_seller' => $verified, 'created_at' => now(), 'updated_at' => now()]);

        return Store::withoutGlobalScopes()->findOrFail($id);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }

    public function test_the_vendor_app_store_cards_say_which_store_is_verified(): void
    {
        foreach (['/api/v1/vendor/business/my-stores' => 'content.stores', '/api/v1/vendor/business/stores' => 'content.stores'] as $url => $path) {
            $cards = collect($this->getJson($url, $this->headers())->assertOk()->json($path))->keyBy('id');

            $this->assertSame(1, $cards[$this->badged->id]['verified_seller'], $url);
            $this->assertSame(0, $cards[$this->plain->id]['verified_seller'], $url);
        }
    }

    public function test_the_card_stays_unverified_when_the_admin_switch_is_off(): void
    {
        BusinessSetting::where('key', 'verified_seller_badge')->update(['value' => '0']);
        Helpers::clearBusinessSettingsCache();

        $cards = collect($this->getJson('/api/v1/vendor/business/my-stores', $this->headers())->assertOk()->json('content.stores'))->keyBy('id');

        $this->assertSame(0, $cards[$this->badged->id]['verified_seller']);
    }

    public function test_the_panel_switcher_marks_the_verified_store_only(): void
    {
        $this->actingAs($this->vendor, 'vendor');

        $method = new ReflectionMethod(VendorLayoutService::class, 'switcher');
        $switcher = $method->invoke(app(VendorLayoutService::class), $this->badged);

        $rows = collect($switcher['stores'])->keyBy('id');
        $this->assertTrue($rows[$this->badged->id]['verified']);
        $this->assertFalse($rows[$this->plain->id]['verified']);
        $this->assertTrue($switcher['currentVerified']);

        $this->assertFalse($method->invoke(app(VendorLayoutService::class), $this->plain)['currentVerified']);
    }
}
