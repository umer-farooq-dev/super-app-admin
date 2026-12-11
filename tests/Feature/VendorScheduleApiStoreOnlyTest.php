<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreSchedule;
use App\Models\Vendor;
use App\Models\VendorConfig;
use App\Models\VendorSchedule;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The vendor app's opening-hours endpoints follow the panels' rule (settled 2026-10-19): a slot
 * added or removed on a store is that store's alone -- never the vendor's common hours, never
 * another store -- and the store stops following the common hours. Both the main vendor API and
 * the Rental provider API.
 */
class VendorScheduleApiStoreOnlyTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_store_schedule_api_edits_that_store_only(): void
    {
        $this->assertStoreOnly('grocery', 'api/v1/vendor/schedule/store', fn (int $id) => "api/v1/vendor/schedule/{$id}");
    }

    public function test_the_rental_provider_schedule_api_edits_that_provider_only(): void
    {
        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon is not published');
        }

        $this->assertStoreOnly('rental', 'api/v1/rental/vendor/schedule/create', fn (int $id) => "api/v1/rental/vendor/schedule/delete/{$id}");
    }

    private function assertStoreOnly(string $moduleType, string $addUrl, callable $deleteUrl): void
    {
        $store = Store::withoutGlobalScopes()->approved()->withModuleType($moduleType)
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->whereIn('store_business_model', ['commission', 'subscription'])->orderBy('id')->first();

        if (! $store) {
            $this->markTestSkipped("dataset needs an approved {$moduleType} store");
        }

        $sibling = $this->sibling($store);
        foreach ([$store, $sibling] as $each) {
            StoreSchedule::where('store_id', $each->id)->delete();
            $each->forceFill(['follows_vendor_schedule' => 1])->saveQuietly();
        }
        $commonBefore = VendorSchedule::where('vendor_id', $store->vendor_id)->count();

        $vendor = Vendor::findOrFail($store->vendor_id);
        $vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();
        $headers = ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json', StoreContext::HEADER => (string) $store->id];

        // Store-specific hours off: the store is on the common hours and may not change its own.
        VendorConfig::updateOrCreate(['vendor_id' => $vendor->id], ['store_specific_hours' => false]);
        $this->getJson('api/v1/vendor/profile', $headers)->assertOk()->assertJsonPath('content.stores.can_edit_opening_hours', false);
        $this->postJson($addUrl, ['day' => 2, 'opening_time' => '09:00:00', 'closing_time' => '12:00:00'], $headers)->assertForbidden();
        $this->assertSame(0, StoreSchedule::where('store_id', $store->id)->count());

        VendorConfig::updateOrCreate(['vendor_id' => $vendor->id], ['store_specific_hours' => true]);
        $this->getJson('api/v1/vendor/profile', $headers)->assertOk()->assertJsonPath('content.stores.can_edit_opening_hours', true);

        $id = $this->postJson($addUrl, ['day' => 2, 'opening_time' => '09:00:00', 'closing_time' => '12:00:00'], $headers)
            ->assertSuccessful()->json('content.id');

        $this->assertNotNull($id, 'the new slot id is returned');
        $this->assertSame([2], StoreSchedule::where('store_id', $store->id)->pluck('day')->all());
        $this->assertSame(0, StoreSchedule::where('store_id', $sibling->id)->count(), 'the other store is untouched');
        $this->assertSame($commonBefore, VendorSchedule::where('vendor_id', $store->vendor_id)->count(), 'the common hours are untouched');
        $this->assertSame(0, (int) $store->fresh()->follows_vendor_schedule, 'the store keeps its own hours now');

        $this->postJson($addUrl, ['day' => 2, 'opening_time' => '11:00:00', 'closing_time' => '13:00:00'], $headers)->assertStatus(400);

        $this->deleteJson($deleteUrl((int) $id), [], $headers)->assertSuccessful();
        $this->assertSame(0, StoreSchedule::where('store_id', $store->id)->count());
    }

    private function sibling(Store $template): Store
    {
        $raw = (array) DB::table('stores')->where('id', $template->id)->first();
        unset($raw['id']);
        $raw['name'] = 'Schedule Probe '.Str::random(6);
        $raw['slug'] = 'schedule-probe-'.Str::random(8);
        $raw['email'] = 'schedule-probe-'.Str::random(8).'@example.test';
        $raw['phone'] = '+8801'.random_int(100000000, 999999999);
        $raw['created_at'] = $raw['updated_at'] = now();

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
