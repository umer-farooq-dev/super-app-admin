<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use App\Models\Admin;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreWallet;
use App\Models\Vendor;
use App\Services\Store\StoreApprovalService;
use App\Services\Vendor\VendorApprovalService;
use App\Support\Storage\FileStorage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 2 of the multi-store plan: vendor accounts and stores are approved separately, the admin
 * manages vendors under Users › Vendor Management, and editing or deleting one store no longer
 * touches the vendor or their other stores.
 */
class VendorManagementTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    private Store $store;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Admin::where('role_id', 1)->first();
        $store = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy', 'ecommerce']))
            ->where('approval_status', Store::APPROVAL_APPROVED)
            ->orderBy('id')
            ->first();

        if (! $admin || ! $store) {
            $this->markTestSkipped('dataset needs the master admin and an approved store');
        }

        $this->admin = $admin;
        $this->store = $store;
        $this->vendor = Vendor::findOrFail($store->vendor_id);
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_every_vendor_management_page_renders(): void
    {
        $pending = $this->makeVendor(Vendor::APPROVAL_PENDING);

        foreach ([
            route('admin.users.vendor.list'),
            route('admin.users.vendor.add-new'),
            route('admin.users.vendor.requests'),
            route('admin.users.vendor.requests', ['tab' => 'pending']),
            route('admin.users.vendor.requests', ['tab' => 'denied']),
            route('admin.users.vendor.view', $this->vendor->id),
            route('admin.users.vendor.view', [$this->vendor->id, 'tab' => 'requests']),
            route('admin.users.vendor.view', [$this->vendor->id, 'tab' => 'transactions']),
            route('admin.users.vendor.view', [$this->vendor->id, 'tab' => 'transactions', 'sub_tab' => 'withdraw']),
            route('admin.users.vendor.list', ['per_page' => 50]),
            route('admin.users.vendor.edit', $this->vendor->id),
            route('admin.users.vendor.edit', [$pending->id, 'approve' => 1]),
            route('admin.users.vendor.add-store', $this->vendor->id),
            route('admin.users.vendor.request-drawer', $pending->id),
            route('admin.users.vendor.store-drawer', $this->store->id),
        ] as $url) {
            $this->asAdmin()->get($url)->assertOk();
        }

        $this->asAdmin()->get(route('admin.users.vendor.list', ['search' => $this->vendor->email]))->assertSee(trim($this->vendor->f_name.' '.$this->vendor->l_name));
        $this->asAdmin()->get(route('admin.users.vendor.requests', ['tab' => 'pending']))->assertSee($pending->email);
        $this->asAdmin()->get(route('admin.users.vendor.view', $this->vendor->id))->assertSee($this->store->name, false);
        $this->asAdmin()->get(route('admin.users.vendor.add-store', $this->vendor->id))
            ->assertSee('store_module_id', false)
            ->assertSee(route('admin.users.vendor.add-store.submit', $this->vendor->id), false);
    }

    public function test_store_management_add_store_picks_an_existing_vendor(): void
    {
        $html = $this->asAdmin()->get(route('admin.store.add', ['module_id' => $this->store->module_id]))->assertOk()->getContent();

        $this->assertStringContainsString('js-vendor-select', $html);
        $this->assertStringNotContainsString('name="password"', $html);
        $this->assertStringNotContainsString('name="f_name"', $html);
    }

    public function test_store_management_creates_an_approved_store_for_an_existing_vendor(): void
    {
        $vendorCount = Vendor::count();
        $phone = '+8801'.random_int(100000000, 999999999);

        $response = $this->asAdmin()->post(route('admin.store.store', ['module_id' => $this->store->module_id]), [
            'vendor_id' => $this->vendor->id,
            'name' => ['Second branch'], 'lang' => ['default'], 'address' => ['Branch road 2'],
            'email' => 'branch-'.Str::random(6).'@example.test',
            'phone' => $phone,
            'zone_id' => $this->store->zone_id,
            'latitude' => $this->store->latitude, 'longitude' => $this->store->longitude,
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'logo' => \Illuminate\Http\UploadedFile::fake()->image('logo.png'),
            'cover_photo' => \Illuminate\Http\UploadedFile::fake()->image('cover.png'),
            'tin' => 'TIN-1234', 'tin_expire_date' => now()->addYear()->toDateString(),
        ])->assertOk();

        $created = Store::withoutGlobalScopes()->where('phone', $phone)->first();

        $this->assertNotNull($created, 'store was not created: '.$response->getContent());
        $this->assertSame($this->vendor->id, (int) $created->vendor_id);
        $this->assertTrue($created->isApproved());
        $this->assertSame($vendorCount, Vendor::count(), 'no new vendor account is made');
    }

    public function test_the_dropdown_lists_approved_vendors_only(): void
    {
        $pending = $this->makeVendor(Vendor::APPROVAL_PENDING, name: 'Zyxpending Probe');

        $ids = collect($this->asAdmin()->getJson(route('admin.users.vendor.dropdown', ['q' => 'Zyxpending']))->assertOk()->json())->pluck('id');

        $this->assertNotContains($pending->id, $ids);
    }

    public function test_vendor_details_status_toggle_uses_the_list_ajax_workflow(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);

        $this->asAdmin()->get(route('admin.users.vendor.view', $vendor->id))
            ->assertOk()
            ->assertSee('id="vendorStatus"', false)
            ->assertSee('class="toggle-switch-input status_change_alert"', false)
            ->assertSee('data-ajax="true"', false)
            ->assertSee(
                'data-url="'.route('admin.users.vendor.status', [$vendor->id, 0]).'"',
                false
            );

        $this->asAdmin()
            ->withHeaders([
                'X-Status-Toggle' => '1',
                'X-Requested-With' => 'XMLHttpRequest',
                'Referer' => route('admin.users.vendor.view', $vendor->id),
            ])
            ->get(route('admin.users.vendor.status', [$vendor->id, 0]))
            ->assertOk()
            ->assertJson(['ok' => true, 'type' => 'success']);

        $this->assertSame(0, (int) $vendor->fresh()->status);
    }

    public function test_adding_a_vendor_creates_an_approved_account_with_no_store(): void
    {
        Storage::fake(FileStorage::getDisk());
        $email = 'vendor-probe-'.Str::random(6).'@example.test';
        $zoneId = DB::table('zones')->value('id');

        $this->asAdmin()->post(route('admin.users.vendor.store'), [
            'name' => 'Darlene Robertson',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'zone_id' => $zoneId,
            'address' => '25 rue Robert Latouche',
            'latitude' => '23.8',
            'longitude' => '90.4',
            'email' => $email,
            'password' => 'Secret#12345',
            'confirm_password' => 'Secret#12345',
            'image' => UploadedFile::fake()->image('vendor-profile.png'),
        ])->assertRedirect();

        $vendor = Vendor::where('email', $email)->firstOrFail();
        $this->assertSame(['Darlene', 'Robertson'], [$vendor->f_name, $vendor->l_name]);
        $this->assertTrue($vendor->isApproved());
        $this->assertSame(1, (int) $vendor->status);
        $this->assertNotEmpty($vendor->image);
        Storage::disk(FileStorage::getDisk())->assertExists('vendor/'.$vendor->image);
        $this->assertSame(0, Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->count());
    }

    public function test_admin_add_vendor_requires_the_profile_image_shown_by_the_form(): void
    {
        $page = $this->asAdmin()->get(route('admin.users.vendor.add-new'))->assertOk();

        $page->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="image"', false)
            ->assertSee('id="vendor_image"', false)
            ->assertSee('vendor-profile-image-card', false)
            ->assertSee('__bg-F8F9FC-card p-3', false)
            ->assertSee('upload-file_custom ratio-1 h-100px m-0', false)
            ->assertSee(translate('Profile image'))
            ->assertSee('('.translate('Ratio').' 1:1)');

        $this->asAdmin()->post(route('admin.users.vendor.store'), [
            'name' => 'Photo Required',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'zone_id' => DB::table('zones')->value('id'),
            'address' => '25 Profile Road',
            'latitude' => '23.8',
            'longitude' => '90.4',
            'email' => 'vendor-photo-'.Str::random(6).'@example.test',
            'password' => 'Secret#12345',
            'confirm_password' => 'Secret#12345',
        ])->assertSessionHasErrors('image');
    }

    public function test_denying_then_approving_a_vendor_keeps_status_in_step(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_PENDING);

        $this->asAdmin()->post(route('admin.users.vendor.deny', $vendor->id), ['rejection_note' => 'TIN does not match'])->assertRedirect();
        $vendor->refresh();
        $this->assertTrue($vendor->isDenied());
        $this->assertSame(0, (int) $vendor->status);
        $this->assertSame('TIN does not match', $vendor->rejection_note);

        $this->asAdmin()->post(route('admin.users.vendor.approve', $vendor->id))->assertRedirect();
        $vendor->refresh();
        $this->assertTrue($vendor->isApproved());
        $this->assertSame(1, (int) $vendor->status);
        $this->assertNull($vendor->rejection_note);
    }

    public function test_a_vendor_review_is_announced_but_the_legacy_bridge_stays_quiet(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Store\VendorAccountReviewed::class, \App\Events\Store\StoreApplicationReviewed::class]);

        $vendor = $this->makeVendor(Vendor::APPROVAL_PENDING);
        $this->asAdmin()->post(route('admin.users.vendor.approve', $vendor->id))->assertRedirect();
        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\Store\VendorAccountReviewed::class, fn ($e) => $e->vendor->id === $vendor->id && $e->approved);

        // A legacy single application: the store's own review mail is the one the vendor gets.
        $legacyVendor = $this->makeVendor(Vendor::APPROVAL_PENDING);
        $legacyStore = $this->makeStore($legacyVendor, Store::APPROVAL_PENDING);
        app(StoreApprovalService::class)->approve($legacyStore);

        \Illuminate\Support\Facades\Event::assertNotDispatched(\App\Events\Store\VendorAccountReviewed::class, fn ($e) => $e->vendor->id === $legacyVendor->id);
        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\Store\StoreApplicationReviewed::class, fn ($e) => $e->store->id === $legacyStore->id);
    }

    public function test_a_denial_needs_a_note(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_PENDING);

        $this->asAdmin()->post(route('admin.users.vendor.deny', $vendor->id), ['rejection_note' => ''])->assertSessionHasErrors('rejection_note');
        $this->assertTrue($vendor->fresh()->isPendingApproval());
    }

    public function test_an_approved_vendor_is_not_approved_twice(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\Store\VendorAccountReviewed::class]);

        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);

        $this->asAdmin()->post(route('admin.users.vendor.approve', $vendor->id))->assertRedirect();

        // There is nothing left to decide, so nothing is announced — otherwise the vendor is told
        // they have been approved a second time.
        \Illuminate\Support\Facades\Event::assertNotDispatched(\App\Events\Store\VendorAccountReviewed::class);
        $this->assertTrue($vendor->fresh()->isApproved());
    }

    /**
     * Denying writes the vendor's own columns and nothing else, while customers are filtered on
     * stores.status alone — so denying an approved account would lock the owner out of the panel
     * and leave every one of their stores taking orders. Taking them back off is setActive().
     */
    public function test_an_approved_vendor_cannot_be_denied(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $store = $this->makeStore($vendor, Store::APPROVAL_APPROVED);

        $this->asAdmin()
            ->post(route('admin.users.vendor.deny', $vendor->id), ['rejection_note' => 'changed my mind'])
            ->assertRedirect();

        $vendor->refresh();
        $this->assertTrue($vendor->isApproved());
        $this->assertSame(1, (int) $vendor->status);
        $this->assertNull($vendor->rejection_note);
        $this->assertSame(1, (int) Store::withoutGlobalScopes()->whereKey($store->id)->value('status'));
    }

    public function test_a_pending_vendor_cannot_be_switched_on(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_PENDING);

        $this->asAdmin()->get(route('admin.users.vendor.status', [$vendor->id, 1]))->assertRedirect();

        $this->assertSame(0, (int) $vendor->fresh()->status);
    }

    public function test_switching_a_vendor_off_hides_every_store_and_on_restores_only_those(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $live = $this->makeStore($vendor, Store::APPROVAL_APPROVED);
        $adminOff = $this->makeStore($vendor, Store::APPROVAL_APPROVED);
        Store::withoutGlobalScopes()->whereKey($adminOff->id)->update(['status' => 0]);
        $vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();

        $this->asAdmin()->get(route('admin.users.vendor.status', [$vendor->id, 0]))->assertRedirect();

        $this->assertSame(0, (int) $live->fresh()->status);
        $this->assertNull($vendor->fresh()->auth_token, 'the vendor is signed out of the app');

        // While the vendor is off, a store cannot be switched back on by itself.
        $this->asAdmin()->get(route('admin.store.status', [$live->id, 1]))->assertRedirect();
        $this->assertSame(0, (int) $live->fresh()->status);

        $this->asAdmin()->get(route('admin.users.vendor.status', [$vendor->id, 1]))->assertRedirect();

        $this->assertSame(1, (int) $live->fresh()->status);
        $this->assertSame(0, (int) $adminOff->fresh()->status, 'a store the admin had turned off stays off');
    }

    public function test_a_store_added_while_the_vendor_is_off_is_created_off(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $vendor->forceFill(['status' => 0])->save();

        $created = $this->addStoreAsAdmin($vendor);

        $this->assertSame(0, (int) $created->status, 'it must not be the one live store on a paused account');
        $this->assertTrue((bool) $created->paused_by_vendor, 'the latch is what brings it back when the vendor is switched on');
        $this->assertTrue($created->isApproved(), 'the admin still needs no review (decision #7)');
    }

    public function test_switching_the_vendor_on_brings_the_store_added_while_off_with_it(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $existing = $this->makeStore($vendor, Store::APPROVAL_APPROVED);
        $this->asAdmin()->get(route('admin.users.vendor.status', [$vendor->id, 0]))->assertRedirect();

        $created = $this->addStoreAsAdmin($vendor);

        $this->assertSame(0, (int) $created->status, 'hidden while the vendor is off, like the rest');

        $this->asAdmin()->get(route('admin.users.vendor.status', [$vendor->id, 1]))->assertRedirect();

        $this->assertSame(1, (int) $existing->fresh()->status);
        $this->assertSame(1, (int) $created->fresh()->status, 'the store added while the vendor was off comes back with the rest');
        $this->assertFalse((bool) $created->fresh()->paused_by_vendor);
    }

    public function test_a_store_added_for_an_active_vendor_is_still_created_live(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);

        $created = $this->addStoreAsAdmin($vendor);

        $this->assertSame(1, (int) $created->status);
        $this->assertFalse((bool) $created->paused_by_vendor);
    }

    public function test_a_store_of_a_pending_vendor_cannot_be_approved_from_the_vendor_page(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_PENDING);
        $store = $this->makeStore($vendor, Store::APPROVAL_PENDING);
        // A second store, so this is not the legacy single-application bridge.
        $this->makeStore($vendor, Store::APPROVAL_PENDING);

        $this->asAdmin()->post(route('admin.users.vendor.store-approve', $store->id))->assertRedirect();

        $this->assertTrue($store->fresh()->isPendingApproval());
    }

    public function test_approving_one_store_of_an_approved_vendor_leaves_the_others_alone(): void
    {
        $pending = $this->makeStore($this->vendor, Store::APPROVAL_PENDING);
        $other = $this->makeStore($this->vendor, Store::APPROVAL_PENDING);

        $this->asAdmin()->post(route('admin.users.vendor.store-approve', $pending->id))->assertRedirect();

        $this->assertTrue($pending->fresh()->isApproved());
        $this->assertSame(1, (int) $pending->fresh()->status);
        $this->assertTrue($other->fresh()->isPendingApproval());
        $this->assertSame(0, (int) $other->fresh()->status);
    }

    public function test_denying_one_store_does_not_lock_the_vendor_out(): void
    {
        $pending = $this->makeStore($this->vendor, Store::APPROVAL_PENDING);

        $this->asAdmin()->post(route('admin.users.vendor.store-deny', $pending->id), ['rejection_note' => 'Wrong documents'])->assertRedirect();

        $this->assertTrue($pending->fresh()->isDenied());
        $this->assertTrue($this->vendor->fresh()->isApproved());
        $this->assertSame(1, (int) $this->vendor->fresh()->status);
        $this->assertTrue($this->store->fresh()->isApproved());
    }

    public function test_the_legacy_single_application_approves_and_denies_its_vendor_too(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_PENDING);
        $store = $this->makeStore($vendor, Store::APPROVAL_PENDING);

        app(StoreApprovalService::class)->approve($store);

        $this->assertTrue($vendor->fresh()->isApproved());
        $this->assertTrue($store->fresh()->isApproved());

        $vendor2 = $this->makeVendor(Vendor::APPROVAL_PENDING);
        $store2 = $this->makeStore($vendor2, Store::APPROVAL_PENDING);

        app(StoreApprovalService::class)->deny($store2, 'Incomplete');

        $this->assertTrue($vendor2->fresh()->isDenied());
        $this->assertTrue($store2->fresh()->isDenied());
    }

    public function test_editing_a_store_no_longer_changes_the_vendor_login(): void
    {
        $before = $this->vendor->only(['f_name', 'email', 'phone', 'password']);

        $response = $this->asAdmin()->post(route('admin.store.update', [$this->store->id]), [
            'name' => ['Renamed store'], 'lang' => ['default'], 'address' => ['Somewhere 1'],
            'email' => 'store-contact-'.Str::random(6).'@example.test',
            'phone' => $this->store->phone,
            'zone_id' => $this->store->zone_id,
            'latitude' => $this->store->latitude, 'longitude' => $this->store->longitude,
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'f_name' => 'Hijack', 'password' => 'Changed#12345',
        ]);
        $response->assertOk()->assertJsonMissingPath('errors');

        // The column itself: Store's name accessor always answers with the locale's translation.
        $this->assertSame('Renamed store', DB::table('stores')->where('id', $this->store->id)->value('name'));
        $this->assertSame($before, $this->vendor->fresh()->only(['f_name', 'email', 'phone', 'password']));
    }

    public function test_deleting_a_store_keeps_the_vendor_and_their_other_stores(): void
    {
        $doomed = $this->makeStore($this->vendor, Store::APPROVAL_APPROVED);

        $this->asAdmin()->delete(route('admin.store.delete', [$doomed->id]))->assertRedirect();

        $this->assertNull(Store::withoutGlobalScopes()->find($doomed->id));
        $this->assertNotNull(Vendor::find($this->vendor->id));
        $this->assertNotNull(Store::withoutGlobalScopes()->find($this->store->id));
    }

    public function test_a_vendor_with_a_running_order_cannot_be_deleted(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $store = $this->makeStore($vendor, Store::APPROVAL_APPROVED);
        $order = Order::withoutGlobalScopes()->first();

        if (! $order) {
            $this->markTestSkipped('dataset has no order to copy');
        }

        $raw = (array) DB::table('orders')->where('id', $order->id)->first();
        unset($raw['id']);
        DB::table('orders')->insert(['store_id' => $store->id, 'order_status' => 'processing'] + $raw);

        $this->asAdmin()->delete(route('admin.users.vendor.delete', $vendor->id))->assertRedirect();

        $this->assertNotNull(Vendor::find($vendor->id));
    }

    public function test_deleting_a_vendor_removes_all_their_stores(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $first = $this->makeStore($vendor, Store::APPROVAL_APPROVED);
        $second = $this->makeStore($vendor, Store::APPROVAL_PENDING);

        $this->asAdmin()->delete(route('admin.users.vendor.delete', $vendor->id))->assertRedirect(route('admin.users.vendor.list'));

        $this->assertNull(Vendor::find($vendor->id));
        $this->assertNull(Store::withoutGlobalScopes()->find($first->id));
        $this->assertNull(Store::withoutGlobalScopes()->find($second->id));
    }

    public function test_bulk_import_matches_rows_to_owners_by_email_and_approves_them(): void
    {
        $newOwner = 'import-owner-'.Str::random(6).'@example.test';
        $headers = ['ownerFirstName', 'ownerLastName', 'storeName', 'phone', 'email', 'logo', 'CoverPhoto', 'latitude', 'longitude',
            'Address', 'zone_id', 'module_id', 'MinimumOrderAmount', 'Comission', 'DeliveryTime', 'MinimumDeliveryFee',
            'PerKmDeliveryFee', 'MaximumDeliveryFee', 'ScheduleOrder', 'Status', 'SelfDeliverySystem', 'Veg', 'NonVeg',
            'FreeDelivery', 'TakeAway', 'Delivery', 'ReviewsSection', 'PosSystem', 'storeOpen', 'FeaturedStore'];
        $row = fn (string $email, string $name) => [
            'Probe', 'Owner', $name, '+8801'.random_int(100000000, 999999999), $email, 'logo.png', 'cover.png',
            $this->store->latitude, $this->store->longitude, 'Imported road', $this->store->zone_id, $this->store->module_id,
            10, 10, '20-30 min', 0, 0, 0, 'no', 'active', 'inactive', 'yes', 'yes', 'no', 'yes', 'yes', 'active', 'inactive', 'yes', 'no',
        ];
        $csv = implode("\n", array_map(fn ($line) => implode(',', $line), [
            $headers,
            $row($newOwner, 'Import A'),
            $row($newOwner, 'Import B'),
            $row($this->vendor->email, 'Import C'),
        ]));
        $vendorCount = Vendor::count();

        $this->asAdmin()->post(url('admin/store/bulk-import').'?module_id='.$this->store->module_id, [
            'products_file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('stores.csv', $csv),
            'button' => 'import',
        ])->assertRedirect();

        $owner = Vendor::where('email', $newOwner)->first();
        $this->assertNotNull($owner, 'the new owner was created');
        $this->assertSame($vendorCount + 1, Vendor::count(), 'one vendor for two rows, none for the existing owner');
        $this->assertTrue($owner->isApproved());
        $this->assertSame(2, Store::withoutGlobalScopes()->where('vendor_id', $owner->id)->approved()->count());
        $this->assertSame(1, Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->where('name', 'Import C')->approved()->count());
    }

    public function test_sign_in_is_refused_for_the_right_reason(): void
    {
        $approval = app(VendorApprovalService::class);

        $pending = $this->makeVendor(Vendor::APPROVAL_PENDING);
        $this->assertNotNull($approval->loginRefusal($pending, null));

        $noStore = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $this->assertSame(translate('messages.No store is associated with this account'), $approval->loginRefusal($noStore, null));

        $waiting = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $store = $this->makeStore($waiting, Store::APPROVAL_PENDING);
        $this->assertSame(translate('messages.Admin did not approve your store yet.'), $approval->loginRefusal($waiting, $store));

        $this->assertNull($approval->loginRefusal($this->vendor, $this->store));
    }

    public function test_sign_in_lands_on_the_first_approved_store(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $this->makeStore($vendor, Store::APPROVAL_PENDING);
        $approved = $this->makeStore($vendor, Store::APPROVAL_APPROVED);

        $this->assertSame($approved->id, app(VendorApprovalService::class)->loginStore($vendor)->id);
    }

    /**
     * MS_04 — a denied vendor's email and phone come free when they are deleted, so the person
     * can apply again. Written from the case list in Part 1 C; `TESTCASE.md` is not in the repo.
     */
    public function test_deleting_a_denied_vendor_frees_their_email_and_phone(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_DENIED);
        [$email, $phone] = [$vendor->email, $vendor->phone];

        $this->asAdmin()->delete(route('admin.users.vendor.delete', $vendor->id))
            ->assertRedirect(route('admin.users.vendor.list'));

        $this->assertNull(Vendor::find($vendor->id));
        $this->assertFalse(Vendor::where('email', $email)->exists(), 'the email is free again');
        $this->assertFalse(Vendor::where('phone', $phone)->exists(), 'the phone is free again');
    }

    /** MS_06 — Edit & Approve is one save: the edit lands and the vendor is approved by it. */
    public function test_edit_and_approve_is_a_single_save(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_PENDING);

        $this->asAdmin()->post(route('admin.users.vendor.update', $vendor->id), [
            'name' => 'Edited Owner',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'zone_id' => $this->store->zone_id,
            'address' => 'Somewhere 42',
            'latitude' => $this->store->latitude,
            'longitude' => $this->store->longitude,
            'email' => 'edited-'.Str::random(8).'@example.test',
            'approve' => 1,
        ])->assertRedirect(route('admin.users.vendor.view', $vendor->id));

        $vendor->refresh();
        $this->assertSame('Edited', $vendor->f_name, 'the edit was saved');
        $this->assertTrue($vendor->isApproved(), 'and the same save approved them');
        $this->assertSame(1, (int) $vendor->status);
    }

    /** MS_10 — money still owed or owing blocks a vendor delete, one reason at a time. */
    public function test_a_vendor_is_not_deleted_while_money_is_outstanding(): void
    {
        // `balance` is derived — earning less what has been withdrawn, is being withdrawn and is
        // still in the store's hands — so each reason is set up through the real columns.
        foreach ([
            'cash in hand' => ['collected_cash' => 25],
            'a balance' => ['total_earning' => 25],
            'a pending withdraw' => ['total_earning' => 25, 'pending_withdraw' => 25],
        ] as $reason => $amounts) {
            $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
            StoreWallet::forceCreate(['vendor_id' => $vendor->id] + $amounts);

            $this->asAdmin()->delete(route('admin.users.vendor.delete', $vendor->id))->assertRedirect();

            $this->assertNotNull(Vendor::find($vendor->id), 'refused for '.$reason);
        }

        // With the wallet settled the same vendor goes.
        $clear = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        StoreWallet::forceCreate(['vendor_id' => $clear->id, 'total_earning' => 25, 'total_withdrawn' => 25, 'collected_cash' => 0, 'pending_withdraw' => 0]);

        $this->asAdmin()->delete(route('admin.users.vendor.delete', $clear->id))
            ->assertRedirect(route('admin.users.vendor.list'));

        $this->assertNull(Vendor::find($clear->id));
    }

    /** MS_11 — a plan belongs to a store, so the vendor's request drawer never shows one. */
    public function test_the_vendor_request_drawer_shows_no_business_plan(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_PENDING);
        $this->makeStore($vendor, Store::APPROVAL_PENDING);

        $this->asAdmin()->get(route('admin.users.vendor.request-drawer', $vendor->id))
            ->assertOk()
            ->assertDontSee(translate('messages.Business plan'))
            ->assertDontSee('Business Plan', false);
    }

    /**
     * The delivery times are compared as NUMBERS. Without a `numeric` rule the min/max/gt bounds
     * sized the string instead, so the pair was capped at two characters — 120 was refused as "not
     * greater than 2 characters" — while -5 slipped through for being two characters as well.
     * A minimum order of 0 is the store saying it has no minimum.
     */
    public function test_store_settings_judge_delivery_times_as_numbers(): void
    {
        $settings = fn (array $overrides) => $this->asAdmin()->post(
            route('admin.store.update-settings', $this->store->id),
            // $overrides first: with `+` the left-hand side wins.
            $overrides + [
                'minimum_order' => '500',
                'minimum_delivery_time' => '20',
                'maximum_delivery_time' => '30',
                'delivery_time_type' => 'min',
            ],
        );

        // A three-digit maximum is a real delivery time, not an over-long string.
        $settings(['maximum_delivery_time' => '120'])->assertSessionHasNoErrors();
        $this->assertSame('20-120 min', $this->store->fresh()->delivery_time);

        // Negative minutes are not a delivery time at all.
        $settings(['minimum_delivery_time' => '-5', 'maximum_delivery_time' => '-3'])
            ->assertSessionHasErrors(['minimum_delivery_time', 'maximum_delivery_time']);

        // Still ordered, and still a number.
        $settings(['minimum_delivery_time' => '30', 'maximum_delivery_time' => '20'])
            ->assertSessionHasErrors('maximum_delivery_time');
        $settings(['minimum_delivery_time' => 'ab', 'maximum_delivery_time' => 'cd'])
            ->assertSessionHasErrors(['minimum_delivery_time', 'maximum_delivery_time']);

        // Zero means "no minimum order", which a store is allowed to want.
        $settings(['minimum_order' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, (float) $this->store->fresh()->minimum_order);

        $settings(['minimum_order' => '-10'])->assertSessionHasErrors('minimum_order');
    }

    /**
     * The add form and the settings screen judge a delivery range the same way, so a range cannot
     * be created here and then be unsaveable there. An expired TIN certificate is no certificate.
     */
    public function test_the_admin_store_form_rejects_a_backwards_range_and_an_expired_tin(): void
    {
        $rules = AdminStoreAddRequest::rules(moduleChosenOnForm: true);

        $backwards = Validator::make(
            ['minimum_delivery_time' => '30', 'maximum_delivery_time' => '20'],
            array_intersect_key($rules, array_flip(['minimum_delivery_time', 'maximum_delivery_time'])),
        );
        $this->assertTrue($backwards->fails());
        $this->assertArrayHasKey('maximum_delivery_time', $backwards->errors()->toArray());

        $forwards = Validator::make(
            ['minimum_delivery_time' => '20', 'maximum_delivery_time' => '120'],
            array_intersect_key($rules, array_flip(['minimum_delivery_time', 'maximum_delivery_time'])),
        );
        $this->assertFalse($forwards->fails(), 'a three-digit maximum is a valid delivery time');

        // Yesterday is refused; today is allowed, matching the vendor's own store form
        // (BusinessStoreRequest uses after_or_equal:today), so the two cannot disagree.
        $tinRules = array_intersect_key($rules, array_flip(['tin_expire_date']));
        $this->assertTrue(Validator::make(['tin_expire_date' => now()->subDay()->toDateString()], $tinRules)->fails());
        $this->assertFalse(Validator::make(['tin_expire_date' => now()->toDateString()], $tinRules)->fails());
        $this->assertFalse(Validator::make(['tin_expire_date' => now()->addYear()->toDateString()], $tinRules)->fails());
    }

    /**
     * The admin add-store form has no plan step and `stores.store_business_model` defaults to
     * `commission`, so a store the admin adds is put on commission without anyone being asked
     * (F-15). One blade serves both admin paths, so both are checked.
     */
    public function test_the_add_store_form_says_the_store_is_created_on_commission(): void
    {
        $note = translate('This store is created on commission. To put it on a subscription package instead, open the store and use its Business plan tab.');

        $this->asAdmin()->get(route('admin.store.add', ['module_id' => $this->store->module_id]))
            ->assertOk()->assertSee($note, false);

        $this->asAdmin()->get(route('admin.users.vendor.add-store', $this->vendor->id))
            ->assertOk()->assertSee($note, false);
    }

    /**
     * The Approved tab filtered `approval_status = approved` — the same filter the All Vendors list
     * uses — so it listed exactly that set, and nothing on a vendor row records whether the account
     * was ever a request at all (F-18). It is gone; an old `?tab=approved` link falls through to All.
     */
    public function test_the_requests_screen_has_no_approved_tab(): void
    {
        $approved = $this->makeVendor(Vendor::APPROVAL_APPROVED);

        foreach ([[], ['tab' => 'all'], ['tab' => 'pending'], ['tab' => 'denied'], ['tab' => 'approved']] as $query) {
            $html = $this->asAdmin()->get(route('admin.users.vendor.requests', $query))
                ->assertOk()->assertDontSee($approved->email)->getContent();

            // Only the tab strip is read. The page echoes its own query string back in pagination
            // and search URLs, so looking for `tab=approved` anywhere would match the request itself.
            $this->assertSame(1, preg_match('/<ul class="[^"]*nav--tabs">(.*?)<\/ul>/s', $html, $strip), 'the tab strip should still render');
            $this->assertSame(3, substr_count($strip[1], 'nav-link'), 'All, Pending and Reject -- and no Approved');
            $this->assertStringNotContainsString('tab=approved', $strip[1]);
        }
    }

    /**
     * Since F-27 an admin store delete takes the store's whole catalogue and content with it. Five
     * admin screens offer that delete and all five described it as little as "You want to remove
     * this store". The copy now lives in one partial, and this stops the five drifting apart.
     */
    public function test_every_admin_store_delete_warns_that_everything_goes(): void
    {
        $warning = translate('Everything it holds goes with it: what it offers, plus its coupons, ads, categories, reviews and wishlist entries. Past orders and payment records are kept, and unused plan time goes back to the vendor\'s wallet. This cannot be undone.');

        $this->makeStore($this->vendor, Store::APPROVAL_DENIED);

        foreach ([
            route('admin.users.vendor.view', [$this->vendor->id, 'tab' => 'stores']),
            route('admin.users.vendor.view', [$this->vendor->id, 'tab' => 'requests']),
            route('admin.store.list', ['module_id' => $this->store->module_id]),
            route('admin.store.view', [$this->store->id, 'module_id' => $this->store->module_id]),
        ] as $url) {
            $this->asAdmin()->get($url)->assertOk()
                ->assertSee($warning)
                ->assertSee(translate('Continue anyway'))
                ->assertDontSee(translate('You want to remove this store'));
        }
    }

    /**
     * The same warning on the two module provider lists, which share the partial. Their own module
     * middleware has to let the admin in for this to mean anything, so an environment where it does
     * not skips rather than reporting a copy problem that is really a routing one.
     */
    public function test_the_module_provider_lists_warn_that_everything_goes(): void
    {
        $warning = translate('Everything it holds goes with it: what it offers, plus its coupons, ads, categories, reviews and wishlist entries. Past orders and payment records are kept, and unused plan time goes back to the vendor\'s wallet. This cannot be undone.');

        foreach (['rental' => 'admin.rental.provider.list', 'service' => 'admin.service.provider.list'] as $addon => $route) {
            if (! addon_published_status(ucfirst($addon)) || ! Route::has($route)) {
                $this->markTestSkipped($addon.' addon is not published here');
            }

            $response = $this->asAdmin()->get(route($route));

            if ($response->getStatusCode() !== 200) {
                $this->markTestSkipped($addon.' provider list is not reachable in this environment');
            }

            $response->assertSee($warning)->assertSee(translate('Continue anyway'));
        }
    }

    /**
     * F-27's own tests exercise the vendor panel. The sweep sits on `Store::deleting` precisely so
     * every delete path gets it, and this is the one that proves the admin path does.
     */
    public function test_deleting_a_store_as_admin_takes_its_products(): void
    {
        $store = $this->makeStore($this->vendor, Store::APPROVAL_APPROVED);
        $item = DB::table('items')->where('store_id', $this->store->id)->first();

        if (! $item) {
            $this->markTestSkipped('dataset needs a product on the template store');
        }

        $row = (array) $item;
        unset($row['id']);
        DB::table('items')->insert(array_merge($row, ['store_id' => $store->id]));
        $this->assertSame(1, DB::table('items')->where('store_id', $store->id)->count());

        $this->asAdmin()->delete(route('admin.store.delete', $store->id))->assertRedirect();

        $this->assertNull(Store::withoutGlobalScopes()->find($store->id), 'the store should be gone');
        $this->assertSame(0, DB::table('items')->where('store_id', $store->id)->count(), 'the admin path must sweep the catalogue too');
    }

    /**
     * VR-AP-011 C asks for "Delete | Approve like the vendor request view" in the denied store's
     * drawer. The row on the requests tab has offered delete all along; the drawer had not, and
     * that was the one real part of F-20. A pending request still offers Deny instead.
     */
    public function test_the_denied_store_drawer_offers_delete_and_a_pending_one_does_not(): void
    {
        $denied = $this->makeStore($this->vendor, Store::APPROVAL_DENIED);
        $pending = $this->makeStore($this->vendor, Store::APPROVAL_PENDING);

        $this->asAdmin()->get(route('admin.users.vendor.store-drawer', $denied->id))
            ->assertOk()
            ->assertSee(route('admin.store.delete', $denied->id), false)
            ->assertSee(translate('Continue anyway'))
            ->assertDontSee(translate('Deny'));

        $this->asAdmin()->get(route('admin.users.vendor.store-drawer', $pending->id))
            ->assertOk()
            ->assertDontSee(route('admin.store.delete', $pending->id), false)
            ->assertSee(translate('Deny'));
    }

    /**
     * F-36: five delete paths ran `$store->deliverymen()->delete()`, a hasMany on the legacy
     * `store_id`. Since decision #33 a courier belongs to the VENDOR and works in one zone, so that
     * destroyed people who still serve the vendor's other stores -- and four of the five deleted
     * their photos and identity documents from disk first. They are left alone everywhere now,
     * because their wallet, earnings and transaction rows depend on them existing.
     */
    public function test_deleting_a_store_leaves_the_vendors_couriers_alone(): void
    {
        $store = $this->makeStore($this->vendor, Store::APPROVAL_APPROVED);
        $courier = $this->courierFor($store);

        if (! $courier) {
            $this->markTestSkipped('dataset needs a delivery man row to copy');
        }

        $before = DB::table('delivery_men')->where('id', $courier)->value('image');

        $this->asAdmin()->delete(route('admin.store.delete', $store->id))->assertRedirect();

        $this->assertNull(Store::withoutGlobalScopes()->find($store->id), 'the store should be gone');
        $this->assertSame(1, DB::table('delivery_men')->where('id', $courier)->count(), 'the courier must outlive the store');
        $this->assertSame($before, DB::table('delivery_men')->where('id', $courier)->value('image'), 'and keep their photo');
    }

    /** The same holds when the whole vendor goes: the person stays, because money points at them. */
    public function test_deleting_a_vendor_leaves_their_couriers_alone(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $store = $this->makeStore($vendor, Store::APPROVAL_APPROVED);
        $courier = $this->courierFor($store, $vendor->id);

        if (! $courier) {
            $this->markTestSkipped('dataset needs a delivery man row to copy');
        }

        $this->asAdmin()->delete(route('admin.users.vendor.delete', $vendor->id))->assertRedirect();

        $this->assertNull(Vendor::find($vendor->id), 'the vendor should be gone');
        $this->assertSame(1, DB::table('delivery_men')->where('id', $courier)->count(), 'the courier must outlive the vendor');
    }

    /**
     * A courier carrying the legacy `store_id` -- the row these deletes used to take. Copied from an
     * existing row so the test need not know every non-null column; only `phone` is unique.
     */
    private function courierFor(Store $store, mixed $vendorId = null): ?int
    {
        $row = DB::table('delivery_men')->first();

        if (! $row) {
            return null;
        }

        $raw = (array) $row;
        unset($raw['id']);

        return DB::table('delivery_men')->insertGetId(array_merge($raw, [
            'store_id' => $store->id,
            'vendor_id' => $vendorId ?? $this->vendor->id,
            'phone' => '+8801'.random_int(100000000, 999999999),
        ]));
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token]);
    }

    public function test_the_admin_add_store_form_refuses_a_tin_that_is_not_a_tin(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);

        $refused = $this->asAdmin()->post(route('admin.users.vendor.add-store.submit', $vendor->id),
            ['tin' => 'ghyrt'] + $this->addStorePayload())->assertOk();

        $this->assertStringContainsString('TIN', $refused->getContent());
        $this->assertSame(0, Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->count());
    }

    /**
     * The edit screen wrote `tin` with no rule of any kind, so this is the half of F-17b that had
     * no validation at all rather than merely no format.
     */
    public function test_the_admin_store_edit_judges_the_tin_the_same_way(): void
    {
        $store = $this->makeStore($this->vendor, Store::APPROVAL_APPROVED);
        $was = $store->tin;
        $payload = fn (string $tin) => [
            'lang' => ['default'], 'name' => [$store->name], 'address' => ['1 Probe Road'],
            'email' => $store->email, 'phone' => $store->phone, 'zone_id' => $store->zone_id,
            'latitude' => $store->latitude, 'longitude' => $store->longitude,
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'tin' => $tin,
        ];

        $refused = $this->asAdmin()->post(route('admin.store.update', $store->id), $payload('ghyrt'))->assertOk();

        $this->assertStringContainsString('TIN', $refused->getContent());
        $this->assertSame($was, $store->fresh()->tin, 'a refused edit saves nothing');

        $this->asAdmin()->post(route('admin.store.update', $store->id), $payload('489494914896'))
            ->assertOk()->assertJsonStructure(['redirect']);

        $this->assertSame('489494914896', $store->fresh()->tin);
    }

    /**
     * The form prints an asterisk on Business cover and the vendor's own add form requires it, so
     * this request refusing a blank cover is what makes the three agree (F-17b).
     */
    public function test_the_admin_add_store_form_requires_a_cover(): void
    {
        $vendor = $this->makeVendor(Vendor::APPROVAL_APPROVED);
        $payload = $this->addStorePayload();
        unset($payload['cover_photo']);

        $refused = $this->asAdmin()
            ->post(route('admin.users.vendor.add-store.submit', $vendor->id), $payload)
            ->assertOk();

        $this->assertStringContainsString('Cover', $refused->getContent());
        $this->assertSame(0, Store::withoutGlobalScopes()->where('vendor_id', $vendor->id)->count());
    }

    /** A complete, valid Add Store body; callers override the one field under test. */
    private function addStorePayload(): array
    {
        return [
            'store_module_id' => $this->store->module_id,
            'name' => ['Branch '.Str::random(4)], 'lang' => ['default'], 'address' => ['Branch road'],
            'email' => 'branch-'.Str::random(6).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'zone_id' => $this->store->zone_id,
            'latitude' => $this->store->latitude, 'longitude' => $this->store->longitude,
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'logo' => \Illuminate\Http\UploadedFile::fake()->image('logo.png'),
            'cover_photo' => \Illuminate\Http\UploadedFile::fake()->image('cover.png'),
            'tin' => 'TIN-1234', 'tin_expire_date' => now()->addYear()->toDateString(),
        ];
    }

    /** The admin's Add Store on the vendor's page, with the module chosen on the form. */
    private function addStoreAsAdmin(Vendor $vendor): Store
    {
        $payload = $this->addStorePayload();

        $response = $this->asAdmin()
            ->post(route('admin.users.vendor.add-store.submit', $vendor->id), $payload)
            ->assertOk();

        $created = Store::withoutGlobalScopes()->where('phone', $payload['phone'])->first();
        $this->assertNotNull($created, 'store was not created: '.$response->getContent());

        return $created;
    }

    private function makeVendor(string $approval, string $name = 'Probe Vendor'): Vendor
    {
        return Vendor::forceCreate([
            'f_name' => explode(' ', $name)[0],
            'l_name' => explode(' ', $name)[1] ?? null,
            'email' => 'vendor-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'),
            'approval_status' => $approval,
            'status' => $approval === Vendor::APPROVAL_APPROVED ? 1 : 0,
            'zone_id' => $this->store->zone_id,
        ]);
    }

    private function makeStore(Vendor $vendor, string $approval): Store
    {
        $raw = (array) DB::table('stores')->where('id', $this->store->id)->first();
        unset($raw['id']);
        $raw['vendor_id'] = $vendor->id;
        $raw['name'] = 'Probe store '.Str::random(4);
        $raw['phone'] = '+8801'.random_int(100000000, 999999999);
        $raw['slug'] = 'probe-store-'.Str::random(8);
        $raw['approval_status'] = $approval;
        $raw['status'] = $approval === Store::APPROVAL_APPROVED ? 1 : 0;
        $raw['created_at'] = $raw['updated_at'] = now();

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
