<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\EmployeeRole;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Support\Vendor\StoreContext;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Phase 5 of the multi-store plan: the vendor panel's Business level (the vendor, all stores) and
 * store level, the switcher between them, and the store gate (decision #28).
 */
class VendorBusinessPanelTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $template;

    protected function setUp(): void
    {
        parent::setUp();

        $template = Store::withoutGlobalScopes()
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy']))
            ->approved()->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved grocery/food/pharmacy store');
        }

        $this->template = $template;
        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Business', 'l_name' => 'Probe', 'email' => 'business-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $template->zone_id,
            'login_remember_token' => Str::random(40),
        ]);
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_a_vendor_with_no_store_lands_on_the_business_level(): void
    {
        $this->asVendor()->get(route('vendor.dashboard'))->assertRedirect(route('vendor.business.dashboard'));

        $this->asVendor()->get(route('vendor.business.dashboard'))->assertOk()
            ->assertSee(route('vendor.business.stores.create'), false)
            ->assertSee(translate('No Store Yet'))
            ->assertSee('business-welcome-modal', false)
            ->assertSee('create-store-tip', false);
    }

    public function test_each_period_filter_reloads_onto_its_own_card(): void
    {
        $url = route('vendor.business.dashboard');

        $this->asVendor()->get($url)->assertOk()
            ->assertSee('id="business-overview-card"', false)
            ->assertSee('id="gross-earning-card"', false)
            ->assertSee('action="'.$url.'#business-overview-card"', false)
            ->assertSee('action="'.$url.'#gross-earning-card"', false);
    }

    public function test_every_business_page_renders(): void
    {
        $approved = $this->copyStore();
        $pending = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0, 'store_business_model' => 'none']);
        $denied = $this->copyStore(['approval_status' => Store::APPROVAL_DENIED, 'status' => 0, 'rejection_note' => 'TIN mismatch']);

        foreach ([
            route('vendor.business.dashboard'),
            route('vendor.business.dashboard', ['period' => 'today', 'chart_period' => 'today']),
            route('vendor.business.dashboard', ['period' => 'this_week', 'chart_period' => 'this_month']),
            route('vendor.business.stores.index'),
            route('vendor.business.stores.requests'),
            route('vendor.business.stores.create'),
            route('vendor.business.stores.show', $approved->id),
            route('vendor.business.stores.show', $pending->id),
            route('vendor.business.stores.show', $denied->id),
            route('vendor.business.stores.plan', $pending->id),
            route('vendor.business.settings.index'),
            route('vendor.business.settings.notifications'),
            route('vendor.wallet.index'),
            route('vendor.wallet-method.index'),
            route('vendor.profile.view'),
        ] as $url) {
            $this->asVendor()->get($url)->assertOk();
        }

        $this->asVendor()->get(route('vendor.business.stores.show', $denied->id))->assertSee('TIN mismatch');
    }

    /**
     * A denied store is not listed to the vendor (Vendor-23): with resubmitting gone (settled
     * 2026-11-01) there is nothing they can do with it. Its details page still opens, which is
     * where the admin's reason is read -- asserted above.
     */
    public function test_a_denied_store_is_not_listed_anywhere(): void
    {
        $pending = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0]);
        $denied = $this->copyStore(['approval_status' => Store::APPROVAL_DENIED, 'status' => 0]);

        $this->asVendor()->get(route('vendor.business.stores.requests'))->assertOk()
            ->assertSee($pending->name)
            ->assertDontSee($denied->name);

        $this->asVendor()->get(route('vendor.business.stores.index'))->assertOk()
            ->assertDontSee($denied->name);
    }

    /** A store under review has nothing to open or close, so the requested list has no Status toggle. */
    public function test_the_requested_list_has_no_status_toggle(): void
    {
        $pending = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0]);

        $this->asVendor()->get(route('vendor.business.stores.requests'))->assertOk()
            ->assertSee($pending->name)
            ->assertDontSee(route('vendor.business.stores.active', $pending->id))
            ->assertDontSee('toggle-switch-input', false);
    }

    public function test_the_switcher_moves_between_the_levels_and_gates_a_store_under_review(): void
    {
        $approved = $this->copyStore();
        $pending = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0]);

        $this->asVendor()->get(route('vendor.switch', $pending->id))->assertRedirect(route('vendor.dashboard'));

        // The dashboard still renders -- blurred behind the review notice (decision #32).
        $this->asVendor([StoreContext::SESSION_KEY => $pending->id])->get(route('vendor.dashboard'))
            ->assertOk()->assertSee(translate('Your Store Is Under Review'))->assertSee('store-review-lock');

        $this->asVendor([StoreContext::SESSION_KEY => $approved->id])->get(route('vendor.dashboard'))
            ->assertOk()->assertDontSee(translate('Your Store Is Under Review'));

        // Under review the panel narrows to the dashboard and item management.
        $this->asVendor([StoreContext::SESSION_KEY => $pending->id])->get(route('vendor.order.list', ['all']))
            ->assertRedirect(route('vendor.dashboard'));

        $this->asVendor([StoreContext::SESSION_KEY => $approved->id])->get(route('vendor.switch', 'business'))
            ->assertRedirect(route('vendor.business.dashboard'))
            ->assertSessionHas(StoreContext::SESSION_KEY, StoreContext::BUSINESS);

        // Another vendor's store is not on offer.
        $this->asVendor()->get(route('vendor.switch', $this->template->id))->assertRedirect();
        $this->asVendor()->get(route('vendor.business.stores.show', $this->template->id))->assertNotFound();
    }

    /** The Add New Store form, minus the business model. */
    private function storeForm(): array
    {
        return [
            'lang' => ['default'], 'name' => ['Probe Mart'], 'address' => ['1 Probe Road'],
            'latitude' => $this->template->latitude, 'longitude' => $this->template->longitude,
            'zone_id' => $this->template->zone_id, 'module_id' => $this->template->module_id,
            'email' => 'probe-mart-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'logo' => UploadedFile::fake()->image('logo.png'),
            'cover_photo' => UploadedFile::fake()->image('cover.png'),
            // Str::random can come back without a digit, which the TIN rule refuses -- a real
            // flake, not a style point, so the number is explicit.
            'tin' => 'TIN-'.random_int(100000, 999999), 'tin_expire_date' => now()->addYear()->toDateString(),
        ];
    }

    private function vendorStoreCount(): int
    {
        return Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->count();
    }

    public function test_a_store_added_by_the_vendor_waits_for_review_with_its_plan(): void
    {
        Storage::fake('public');

        // Step one holds the form; it does not create anything.
        $this->asVendor()->post(route('vendor.business.stores.store'), $this->storeForm())
            ->assertOk()
            ->assertJson(['redirect' => route('vendor.business.stores.plan-draft')]);

        $this->assertSame(0, $this->vendorStoreCount(), 'a store with no business model must not exist');

        // Step two creates it, with the model attached, and sends it for review.
        $this->asVendor()->post(route('vendor.business.stores.save-draft-plan'), ['business_plan' => 'commission'])
            ->assertRedirect();

        $store = Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->latest('id')->first();
        $this->assertNotNull($store);
        $this->assertSame(
            [Store::APPROVAL_PENDING, 0, 'commission'],
            [$store->approval_status, (int) $store->status, $store->store_business_model]
        );
    }

    public function test_the_vendors_store_form_refuses_a_tin_that_is_not_a_tin(): void
    {
        Storage::fake('public');

        $refused = $this->asVendor()->post(route('vendor.business.stores.store'),
            ['tin' => 'ghyrt'] + $this->storeForm())->assertOk();

        $this->assertStringContainsString('TIN', $refused->getContent());
        $this->assertSame(0, $this->vendorStoreCount(), 'nothing is held for the plan step either');
    }

    public function test_the_form_alone_sends_nothing_for_review(): void
    {
        Storage::fake('public');

        $this->asVendor()->post(route('vendor.business.stores.store'), $this->storeForm())->assertOk();

        // The admin's requested list is built from pending stores; there must be none to find.
        $this->assertSame(0, Store::withoutGlobalScopes()
            ->where('vendor_id', $this->vendor->id)->pendingApproval()->count());
    }

    public function test_a_refused_plan_leaves_no_store_behind(): void
    {
        Storage::fake('public');

        $this->asVendor()->post(route('vendor.business.stores.store'), $this->storeForm())->assertOk();

        // No plan picked at all.
        $this->asVendor()->post(route('vendor.business.stores.save-draft-plan'), [])->assertRedirect();

        $this->assertSame(0, $this->vendorStoreCount(), 'a refused choice must not leave a half-made store');
    }

    public function test_the_plan_step_sends_a_vendor_with_no_draft_back_to_the_form(): void
    {
        $this->asVendor()->get(route('vendor.business.stores.plan-draft'))
            ->assertRedirect(route('vendor.business.stores.create'));
    }

    /**
     * A vendor does not edit a store from the panel -- Figma has no screen for it -- so the routes
     * are gone rather than only unlinked, and nothing can post to them.
     *
     * Editing a denied store was also how it was resubmitted for review: that path went with it.
     * The vendor API's own update endpoint is untouched.
     */
    public function test_the_panel_offers_no_way_to_edit_a_store(): void
    {
        $routes = app('router')->getRoutes();

        $this->assertNull($routes->getByName('vendor.business.stores.edit'));
        $this->assertNull($routes->getByName('vendor.business.stores.update'));
    }

    public function test_open_closed_is_for_approved_stores_only_and_a_store_can_be_deleted(): void
    {
        $approved = $this->copyStore(['active' => 1]);
        $pending = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0, 'active' => 1]);

        $this->asVendor()->post(route('vendor.business.stores.active', $approved->id))->assertRedirect();
        $this->asVendor()->post(route('vendor.business.stores.active', $pending->id))->assertRedirect();
        $this->assertSame(0, (int) DB::table('stores')->where('id', $approved->id)->value('active'));
        $this->assertSame(1, (int) DB::table('stores')->where('id', $pending->id)->value('active'));

        // Deleting returns to the list the store was in: a pending or denied store is deleted
        // from the requested list, and sending the vendor to the approved list instead read as
        // if the store had moved rather than gone (Vendor-10/21).
        $this->asVendor()->delete(route('vendor.business.stores.destroy', $pending->id))->assertRedirect(route('vendor.business.stores.requests'));
        $this->assertNull(DB::table('stores')->where('id', $pending->id)->first());

        $this->asVendor()->delete(route('vendor.business.stores.destroy', $approved->id))->assertRedirect(route('vendor.business.stores.index'));
        $this->assertNull(DB::table('stores')->where('id', $approved->id)->first());
    }

    /**
     * The store lists now print the figure the header switcher prints, so there is one counter and
     * it has to know where each module keeps its catalogue (Vendor-36/40). A pharmacy store's
     * `items` rows are the shared master list; what that store sells is in `pharmacy_store_items`.
     */
    public function test_the_catalogue_counter_reads_the_table_the_module_sells_from(): void
    {
        // Read off the table: PharmacyStoreItem carries a ZoneScope, which whereHas would apply.
        $storeId = DB::table('pharmacy_store_items')->select('store_id')
            ->groupBy('store_id')->orderByRaw('COUNT(*) DESC')->value('store_id');
        $pharmacy = $storeId ? Store::withoutGlobalScopes()->with('module')->find($storeId) : null;

        if (! $pharmacy || $pharmacy->module?->module_type !== 'pharmacy') {
            $this->markTestSkipped('dataset needs a pharmacy store with its own listings');
        }

        $listings = (int) DB::table('pharmacy_store_items')->where('store_id', $pharmacy->id)->count();

        if ($listings === (int) DB::table('items')->where('store_id', $pharmacy->id)->count()) {
            $this->markTestSkipped('both tables hold the same number for this store, so the case proves nothing');
        }

        $counts = app(\App\Services\Vendor\VendorLayoutService::class)->catalogueCounts(collect([$pharmacy]));

        $this->assertSame($listings, $counts[$pharmacy->id]['count']);
    }

    /**
     * Vendor-9: the plan step was linked from the requested list and the details ribbon for every
     * waiting store, but `savePlan()` refuses to swap a plan that was already paid for -- and a
     * store cannot exist without one, since `saveDraftPlan()` creates it only after the choice. So
     * the link could only ever lead to a form that errored. Offered now only where it works.
     */
    public function test_the_plan_link_is_offered_only_to_a_store_with_no_plan(): void
    {
        $withPlan = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0]);
        $withoutPlan = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0, 'store_business_model' => 'none']);

        $this->asVendor()->get(route('vendor.business.stores.requests'))->assertOk()
            ->assertDontSee('Change business plan')
            ->assertSee('Choose business plan');

        $this->asVendor()->get(route('vendor.business.stores.show', $withPlan->id))->assertOk()
            ->assertDontSee('Change business plan')
            ->assertDontSee('Choose business plan');

        $this->asVendor()->get(route('vendor.business.stores.show', $withoutPlan->id))->assertOk()
            ->assertSee('Choose business plan');
    }

    public function test_business_settings_are_the_vendors(): void
    {
        $store = $this->copyStore(['follows_vendor_schedule' => 1]);

        $this->asVendor()->post(route('vendor.business.settings.add-slot'), ['day' => 1, 'start_time' => '09:00', 'end_time' => '17:00'])
            ->assertOk()->assertJsonStructure(['view']);
        $this->assertSame([1], DB::table('store_schedule')->where('store_id', $store->id)->pluck('day')->map(fn ($d) => (int) $d)->all());

        $this->asVendor()->post(route('vendor.business.settings.hours-mode'), ['store_specific_hours' => 1])->assertRedirect();
        $this->assertSame(1, (int) DB::table('vendor_configs')->where('vendor_id', $this->vendor->id)->value('store_specific_hours'));
    }

    public function test_an_employee_needs_the_business_permission_for_the_business_level(): void
    {
        $store = $this->copyStore();
        $role = EmployeeRole::forceCreate(['name' => 'Cashier '.Str::random(4), 'modules' => json_encode(['order']), 'store_id' => $store->id, 'vendor_id' => $this->vendor->id]);
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'Emp', 'l_name' => 'Loyee', 'email' => 'emp-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'), 'employee_role_id' => $role->id, 'vendor_id' => $this->vendor->id, 'store_id' => $store->id,
            'is_logged_in' => 1, 'login_remember_token' => Str::random(40),
        ]);

        $as = fn () => $this->actingAs($employee->fresh(), 'vendor_employee')->withSession(['login_remember_token' => $employee->login_remember_token]);
        $as()->get(route('vendor.business.dashboard'))->assertRedirect(route('vendor.dashboard'));

        // Phase 3 (QA Vendor-47) split the Business level's pages into their own permissions, so
        // BUSINESS_PERMISSION now only decides whether the actor may be AT this level -- the
        // overview itself is `business_overview`, guarded on vendor.business.dashboard. Roles that
        // were in the database before the split were given the three new keys by the
        // 2026_11_01_000001 migration; a fixture built here has to say so itself.
        $role->forceFill(['modules' => json_encode(['order', StoreContext::BUSINESS_PERMISSION])])->save();
        $as()->get(route('vendor.business.dashboard'))->assertRedirect();

        $role->forceFill(['modules' => json_encode(['order', StoreContext::BUSINESS_PERMISSION, 'business_overview'])])->save();
        $as()->get(route('vendor.business.dashboard'))->assertOk();
    }

    /**
     * An employee is the vendor's, not a store's (decision #25): the form asks for no store and
     * the employee reaches every store the vendor has -- but never one of another vendor's.
     */
    public function test_employees_are_the_vendors_and_reach_every_store(): void
    {
        Storage::fake('public');
        $first = $this->copyStore();
        $second = $this->copyStore();
        $role = EmployeeRole::forceCreate(['name' => 'Packer '.Str::random(4), 'modules' => json_encode(['order']), 'store_id' => $first->id, 'vendor_id' => $this->vendor->id]);

        foreach ([route('vendor.employee.list'), route('vendor.employee.add-new'), route('vendor.custom-role.create')] as $url) {
            $this->asVendor()->get($url)->assertOk();
        }

        $this->asVendor()->post(route('vendor.employee.store'), [
            'f_name' => 'Two', 'l_name' => 'Stores', 'role_id' => $role->id,
            'email' => 'two-'.Str::random(6).'@example.test', 'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => 'Secret#12345', 'image' => UploadedFile::fake()->image('me.png'),
        ])->assertRedirect(route('vendor.employee.list'));

        $employee = VendorEmployee::where('vendor_id', $this->vendor->id)->latest('id')->firstOrFail();
        $reaches = $employee->stores()->pluck('stores.id')->map('intval')->all();

        $this->assertContains($first->id, $reaches);
        $this->assertContains($second->id, $reaches);
        $this->assertNotContains($this->template->id, $reaches, 'another vendor’s store is never reached');

        // Seen from either store, and from the Business level.
        $this->asVendor([StoreContext::SESSION_KEY => $second->id])->get(route('vendor.employee.list'))->assertOk()->assertSee($employee->email);

        // The add form offers no store picker to post to.
        $this->asVendor()->get(route('vendor.employee.add-new'))->assertOk()->assertDontSee('name="store_ids[]"', false);
    }

    public function test_reports_at_the_business_level_cover_the_vendors_stores_and_nothing_else(): void
    {
        $first = $this->copyStore();
        $second = $this->copyStore();

        foreach ([
            route('vendor.report.store-earning-report'),
            route('vendor.report.store-earning-summary'),
            route('vendor.report.store-earning-breakdown'),
            route('vendor.report.store-expense-breakdown'),
            route('vendor.report.store-earning-trend'),
            route('vendor.report.store-earning-transactions'),
            route('vendor.report.store-earning-transactions', ['store_id' => $second->id]),
            route('vendor.report.expense-report'),
            route('vendor.report.disbursement-report'),
            route('vendor.report.vendorTax'),
        ] as $url) {
            $this->asVendor()->get($url)->assertOk();
        }

        $this->actingAs($this->vendor, 'vendor');
        StoreContext::forget();
        session()->put(StoreContext::SESSION_KEY, StoreContext::BUSINESS);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], StoreContext::reportStoreIds());
        $this->assertSame([$second->id], StoreContext::reportStoreIds($second->id));
        $this->assertEqualsCanonicalizing([$first->id, $second->id], StoreContext::reportStoreIds($this->template->id), 'another vendor\'s store is ignored');

        // The platform has earnings; this vendor's stores do not — and a vendor's report must not
        // fall back to every store, which is what 'all' means to the shared report queries.
        $service = app(\App\Services\Order\OrderTransactionService::class);
        $this->assertSame(0.0, (float) $service->storeEarningSummary(['store_id' => StoreContext::reportStoreIds(), 'filter' => 'all_time'])['total_earnings_with_admin_commission']);
        $this->assertSame(0.0, (float) $service->storeEarningSummary(['store_id' => [], 'filter' => 'all_time'])['total_earnings_with_admin_commission']);
    }

    /**
     * MS_13 — a free trial is per store: a vendor may take one for every store they add
     * (decision #13). Since A5 it is taken as the payment on the package they picked, so the
     * same package can be trialled twice over. Written from the case list in Part 1 C.
     */
    public function test_a_free_trial_can_be_taken_for_every_store(): void
    {
        $package = DB::table('subscription_packages')->where('status', 1)->first();

        if (! $package) {
            $this->markTestSkipped('dataset has no subscription package');
        }

        DB::table('business_settings')->updateOrInsert(['key' => 'subscription_free_trial_status'], ['value' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'subscription_business_model'], ['value' => 1]);
        Helpers::clearBusinessSettingsCache();

        $first = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0, 'store_business_model' => 'none']);
        $second = $this->copyStore(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0, 'store_business_model' => 'none']);

        foreach ([$first, $second] as $store) {
            $this->asVendor()->post(route('vendor.business.stores.save-plan', $store->id), [
                'business_plan' => 'subscription',
                'package_id' => $package->id,
                'payment' => 'free_trial',
            ])->assertRedirect();

            $store->refresh();
            $this->assertSame('subscription', $store->store_business_model, 'store '.$store->id.' took the plan');
            $this->assertSame((int) $package->id, (int) $store->package_id);
            $this->assertTrue(
                DB::table('store_subscriptions')->where('store_id', $store->id)->where('is_trial', 1)->exists(),
                'store '.$store->id.' took it on a free trial'
            );
        }
    }

    /**
     * MS_22 — Minimum Processing Time belongs to the modules whose config carries
     * `order_place_to_schedule_interval`; a food store's setup page must not offer it.
     */
    public function test_store_setup_offers_no_minimum_processing_time_where_the_module_has_none(): void
    {
        // A module whose config has no `order_place_to_schedule_interval` -- food, typically.
        // The template store is a grocery, which does carry one, so the copy takes another module.
        $module = DB::table('modules')->where('status', 1)
            ->get(['id', 'module_type'])
            ->first(fn ($m) => ! (config('module.'.$m->module_type)['order_place_to_schedule_interval'] ?? false));

        if (! $module) {
            $this->markTestSkipped('every active module carries a processing time');
        }

        $store = $this->copyStore(['module_id' => $module->id]);

        $this->asVendor([StoreContext::SESSION_KEY => $store->id])
            ->get(route('vendor.business-settings.store-setup'))
            ->assertOk()
            ->assertDontSee('order_place_to_schedule_interval')
            ->assertDontSee(translate('messages.Minimum processing time'));
    }

    /**
     * Changing the password used to need only the new one twice, so a borrowed session could set it
     * and lock the owner out. `current_password` is scoped to the actor's own guard, which is also
     * why an employee still cannot reach the owner's (decision #26).
     */
    public function test_a_password_change_needs_the_current_one(): void
    {
        $store = $this->copyStore();
        $before = $this->vendor->fresh()->password;

        $this->asVendor([StoreContext::SESSION_KEY => $store->id])
            ->post(route('vendor.profile.settings-password'), [
                'current_password' => 'NotTheOne#99',
                'password' => 'NewSecret#12345',
                'confirm_password' => 'NewSecret#12345',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame($before, $this->vendor->fresh()->password, 'a wrong current password must change nothing');

        $this->asVendor([StoreContext::SESSION_KEY => $store->id])
            ->post(route('vendor.profile.settings-password'), [
                'current_password' => 'Secret#12345',
                'password' => 'NewSecret#12345',
                'confirm_password' => 'NewSecret#12345',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewSecret#12345', $this->vendor->fresh()->password));
    }

    /**
     * The green "your store is active now" ribbon is first-day guidance, so it has to retire.
     *
     * It used to be the `@else` of a status branch with no condition of its own, which meant every
     * approved store with a plan showed first-day setup advice for ever. Two things end it: the
     * store's first order, because the ribbon's own sentence is about the time before orders; and
     * the store no longer being newly approved.
     */
    public function test_the_welcome_ribbon_shows_only_while_the_store_is_new(): void
    {
        $fresh = $this->copyStore(['approved_at' => now()]);

        $this->asVendor()->get(route('vendor.business.stores.show', $fresh->id))
            ->assertOk()
            ->assertSee('Your store is active now', false);

        // It has begun taking orders, so advice about the time before that has expired.
        $this->cloneOrderTo($fresh);
        $this->asVendor()->get(route('vendor.business.stores.show', $fresh->id))
            ->assertOk()
            ->assertDontSee('Your store is active now', false);

        // And an older store never shows it at all. The template was approved years ago and the
        // copy inherits that, which the assertion pins rather than assumes.
        $old = $this->copyStore();
        $this->assertTrue(
            Carbon::parse($old->approved_at)->lt(now()->subDays(30)),
            'this fixture is only meaningful if the copied store is an older one'
        );
        $this->asVendor()->get(route('vendor.business.stores.show', $old->id))
            ->assertOk()
            ->assertDontSee('Your store is active now', false);
    }

    /**
     * `active` is the vendor's own open/closed switch and a different column from
     * `approval_status`, which the welcome ribbon is the `@else` of. So a freshly approved store the
     * vendor had closed used to be told it was active -- the one state where the page said
     * something untrue.
     */
    public function test_a_store_the_vendor_closed_does_not_claim_to_be_active(): void
    {
        $closed = $this->copyStore(['approved_at' => now(), 'active' => 0]);

        $this->asVendor()->get(route('vendor.business.stores.show', $closed->id))
            ->assertOk()
            ->assertSee('Store temporarily closed', false)
            ->assertSee('Customers cannot order until you reopen.', false)
            ->assertDontSee('Your store is active now', false);
    }

    /**
     * Manage store used to live inside the welcome ribbon, so retiring the ribbon would have taken
     * the page's only way into the store with it. It moved to the header; this pins that it is
     * still reachable on exactly the store where no ribbon renders any more.
     */
    public function test_manage_store_stays_on_the_details_page_of_an_established_store(): void
    {
        $store = $this->copyStore();

        $this->asVendor()->get(route('vendor.business.stores.show', $store->id))
            ->assertOk()
            ->assertDontSee('Your store is active now', false)
            ->assertSee(route('vendor.switch', $store->id), false);
    }

    /**
     * F-27: a deleted store used to leave its catalogue and nearly all its content behind. Of the
     * 56 tables keyed by a store, 7 carry a foreign key, and the four delete paths each cleaned a
     * different five things -- so the rest survived pointing at a row that no longer existed.
     */
    public function test_deleting_a_store_takes_its_content_with_it(): void
    {
        $store = $this->copyStore();
        $this->assertNotNull($this->copyRowTo('items', $store), 'dataset needs a product on the template store');
        $seeded = ['items'];

        foreach ([
            'add_ons' => [],
            'advertisements' => [],
            'coupons' => ['code' => 'PROBE'.Str::random(6)],
            'item_campaigns' => [],
            'reviews' => [],
            'store_categories' => ['slug' => 'probe-cat-'.Str::random(8)],
            'store_notification_settings' => [],
            'wishlists' => [],
        ] as $table => $overrides) {
            if ($this->copyRowTo($table, $store, $overrides)) {
                $seeded[] = $table;
            }
        }

        $this->assertGreaterThan(2, count($seeded), 'the dataset supplied almost none of the content tables');

        $this->asVendor()->delete(route('vendor.business.stores.destroy', $store->id))->assertRedirect();

        $this->assertNull(Store::withoutGlobalScopes()->find($store->id), 'the store itself should be gone');

        foreach ($seeded as $table) {
            $this->assertSame(0, DB::table($table)->where('store_id', $store->id)->count(), $table.' outlived its store');
        }
    }

    /**
     * The other half of F-27, and the more important one: the sweep has to stop where the store
     * stops. Order history and money are not the store's to take, and since decision #33 neither
     * are the vendor's couriers -- their `store_id` is history current code no longer writes.
     */
    public function test_deleting_a_store_keeps_orders_and_the_vendors_courier(): void
    {
        $store = $this->copyStore();
        $this->cloneOrderTo($store, ['order_status' => 'delivered']);
        $courier = $this->legacyCourierFor($store);

        $this->asVendor()->delete(route('vendor.business.stores.destroy', $store->id))->assertRedirect();

        $this->assertNull(Store::withoutGlobalScopes()->find($store->id));
        $this->assertSame(1, DB::table('orders')->where('store_id', $store->id)->count(), 'order history must outlive the store');

        if ($courier) {
            $this->assertSame(1, DB::table('delivery_men')->where('id', $courier)->count(), "the vendor's courier must outlive one of their stores");
        }
    }

    /** The sweep is keyed on one store id, so another store's content is none of its business. */
    public function test_deleting_a_store_leaves_another_stores_content_alone(): void
    {
        $store = $this->copyStore();
        $this->copyRowTo('items', $store);

        $before = DB::table('items')->where('store_id', $this->template->id)->count();
        $this->assertGreaterThan(0, $before, 'dataset needs products on the template store');

        $this->asVendor()->delete(route('vendor.business.stores.destroy', $store->id))->assertRedirect();

        $this->assertSame($before, DB::table('items')->where('store_id', $this->template->id)->count());
        $this->assertSame(0, DB::table('items')->where('store_id', $store->id)->count());
    }

    /**
     * The warning has to say what the delete now does, in the same words on both screens that offer
     * it -- the details page reads $labels, the list partial has its own copy, and this is what
     * stops the two drifting apart.
     */
    public function test_both_delete_buttons_warn_that_everything_goes(): void
    {
        $store = $this->copyStore();
        $warning = translate('Everything it holds goes with it: what you sell, plus coupons, ads, categories, reviews and wishlist entries. Past orders and payment records are kept. Plan time you paid for and did not use goes back to your wallet. This cannot be undone.');

        foreach ([
            route('vendor.business.stores.show', $store->id),
            route('vendor.business.stores.index'),
        ] as $url) {
            $this->asVendor()->get($url)->assertOk()
                ->assertSee($warning, false)
                ->assertSee(translate('Continue anyway'), false);
        }
    }

    /**
     * Copy one of the template store's rows in `$table` across to `$store`, so a test can give the
     * probe store real content without knowing every non-null column on it. Returns the new id, or
     * null where the dataset has no row to copy.
     *
     * `$overrides` carries the unique columns: only `coupons.code`, `store_categories.slug` and
     * `delivery_men.phone` are unique among the tables used here, and
     * `store_notification_settings` is unique on (store_id, key, module_type), which the new
     * store_id already satisfies.
     */
    private function copyRowTo(string $table, Store $store, array $overrides = []): ?int
    {
        $row = DB::table($table)->where('store_id', $this->template->id)->first();

        if (! $row) {
            return null;
        }

        $raw = (array) $row;
        unset($raw['id']);

        try {
            return DB::table($table)->insertGetId(array_merge($raw, ['store_id' => $store->id], $overrides));
        } catch (\Illuminate\Database\QueryException) {
            // A unique column on the copied row -- that table sits this one out.
            return null;
        }
    }

    /**
     * Give the probe store a courier carrying the legacy `store_id` -- the row the sweep must NOT
     * touch. Since decision #33 a courier belongs to the vendor and serves every store of theirs in
     * the zone (`DeliveryMan::forStore()` resolves them by vendor + zone), so deleting one with a
     * store would take away somebody still working. Only `phone` is unique.
     */
    private function legacyCourierFor(Store $store): ?int
    {
        $row = DB::table('delivery_men')->first();

        if (! $row) {
            return null;
        }

        $raw = (array) $row;
        unset($raw['id']);

        return DB::table('delivery_men')->insertGetId(array_merge($raw, [
            'store_id' => $store->id,
            'vendor_id' => $this->vendor->id,
            'phone' => '+8801'.random_int(100000000, 999999999),
        ]));
    }

    /**
     * F-26 itself was retracted: the guard against a discount at or above the price has been in
     * `ItemService::storeFromVendorPanel` since August, and it covers percent as well as amount.
     * What was real is that it added its message to `unit_price` -- a key no form has, only a stale
     * selector in admin product edit -- so `ajax-framework`'s showErrors() could not place it and
     * fell back to a toast of whichever error came first, dropping this one whenever another sorted
     * ahead of it. This pins both halves: the save is refused, and the message is keyed to the
     * field it is about.
     */
    public function test_a_discount_above_the_price_is_refused_on_the_discount_field(): void
    {
        $store = $this->copyStore();

        $response = $this->asVendor([StoreContext::SESSION_KEY => $store->id])
            ->post(route('vendor.item.store'), [
                'price' => 150,
                'discount' => 200,
                'discount_type' => 'amount',
            ]);

        if ($response->getStatusCode() !== 200) {
            $this->markTestSkipped('the item form is not reachable for this store in this dataset');
        }

        $errors = collect($response->json('errors') ?? []);

        $this->assertTrue(
            $errors->contains(fn ($e) => ($e['code'] ?? null) === 'discount'),
            'the refusal has to be keyed to the discount field, not to a key no form carries'
        );
        $this->assertStringContainsString(
            translate('messages.Discount can not be more than the selling price'),
            $errors->where('code', 'discount')->pluck('message')->implode(' ')
        );
    }

    /**
     * F-29: the Discount info panel formatted the discount as money whatever its type, so a
     * percentage was shown as a cash figure -- on this dataset every one of the 17 live discounts
     * is a percentage. And it joined `min_purchase` and `max_discount` with a dash under one
     * "Purchase conditions" heading, which reads as a price band the discount applies between;
     * they are really "spend at least X" and "the discount is capped at Y".
     *
     * 17.5% is deliberately distinctive, so the assertion cannot pass on some other number that
     * happens to be on the page.
     */
    public function test_a_percentage_discount_is_shown_as_a_percentage(): void
    {
        $store = $this->copyStore();

        $template = DB::table('discounts')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs a discount row to copy');
        }

        $row = (array) $template;
        unset($row['id']);
        DB::table('discounts')->insert(array_merge($row, [
            'store_id' => $store->id,
            'discount' => 17.50,
            'discount_type' => 'percent',
            'min_purchase' => 50,
            'max_discount' => 1000,
        ]));

        $html = $this->asVendor()->get(route('vendor.business.stores.show', $store->id))
            ->assertOk()->getContent();

        $this->assertStringContainsString('17.5%', $html, 'a percentage discount has to read as a percentage');
        $this->assertStringContainsString(translate('Min purchase'), $html, 'the spend-at-least figure needs its own row');
        $this->assertStringContainsString(translate('Max discount'), $html, 'the cap needs its own row');
        $this->assertStringNotContainsString(translate('Purchase conditions'), $html, 'the two settings should no longer be joined as a range');
    }

    private function asVendor(array $session = []): self
    {
        return $this->actingAs($this->vendor, 'vendor')
            ->withSession(['login_remember_token' => $this->vendor->login_remember_token] + $session);
    }

    private function copyStore(array $overrides = []): Store
    {
        $raw = (array) DB::table('stores')->where('id', $this->template->id)->first();
        unset($raw['id']);
        $raw = array_merge($raw, [
            'vendor_id' => $this->vendor->id,
            'name' => 'Business store '.Str::random(4),
            'phone' => '+8801'.random_int(100000000, 999999999),
            'email' => 'store-'.Str::random(6).'@example.test',
            'slug' => 'business-store-'.Str::random(8),
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);

        $copy = Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
        $this->copyLivePlan($copy);

        return $copy;
    }

    /**
     * The copy inherits `store_business_model = 'subscription'` and the template's package id, so
     * it needs the plan row that goes with them. `store_sub` is the subscription whose status is 1,
     * and the Subscription middleware turns away a subscription store whose `store_sub` is null —
     * "You are not subscribed to any package" — so every page behind `subscription:` answered 302
     * instead of rendering. Where the template has no live plan, the copy trades on commission
     * instead, which the middleware lets straight through.
     */
    private function copyLivePlan(Store $copy): void
    {
        $live = DB::table('store_subscriptions')
            ->where('store_id', $this->template->id)->where('status', 1)->orderByDesc('id')->first();

        if (! $live) {
            Store::withoutGlobalScopes()->whereKey($copy->id)->update(['store_business_model' => 'commission']);

            return;
        }

        $row = (array) $live;
        unset($row['id']);

        DB::table('store_subscriptions')->insert(array_merge($row, [
            'store_id' => $copy->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    /**
     * Give a store one order by copying an existing row, so "has it begun trading" is true without
     * this test needing to know every non-null column on `orders`.
     */
    private function cloneOrderTo(Store $store, array $overrides = []): void
    {
        $order = DB::table('orders')->where('store_id', $this->template->id)->orderByDesc('id')->first();

        if (! $order) {
            $this->markTestSkipped('dataset needs at least one order on the template store');
        }

        $row = (array) $order;
        unset($row['id']);

        DB::table('orders')->insert(array_merge($row, [
            'store_id' => $store->id,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

}
