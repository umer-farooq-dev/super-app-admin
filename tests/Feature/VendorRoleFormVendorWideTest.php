<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\EmployeeRole;
use App\Navigation\VendorNav;
use App\Navigation\VendorRolePermissionForm;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * Phase 3 of the vendor role permissions (QA Vendor-44/45): the role form is the VENDOR's, not the
 * open store's, and the POST that saves it is whitelisted against what that form offered.
 *
 * The bug this pins: a role is the vendor's and is shared by all their stores (decision #25), but
 * the form was built from `Helpers::get_store_data()`. At the Business level -- which since
 * Vendor-43 is where vendor-wide roles are made -- there is no store, the form fell through to a
 * grocery-shaped default, and a role could never carry a service or a rental permission while it
 * could carry `item` and `pos` for a vendor who sells neither.
 *
 * `VendorNav::can()` keeps its old meaning throughout ("may this actor open this page, on the
 * store the panel is on"); only `applicable()`, which the form reads, went vendor-wide. The two
 * are tested apart: this file is the form and the POST, `VendorModulePermissionGateTest` is the
 * pages and the sidebars.
 */
class VendorRoleFormVendorWideTest extends TestCase
{
    use BuildsVendorRoleFixtures, DatabaseTransactions;

    /** Every key a core store's form offers, for a store that can do everything one can do. */
    private const CORE_STORE_BOXES = [
        'dashboard', 'profile',
        'order', 'pos',
        'item', 'category', 'my_category',
        'campaign', 'coupon', 'banner', 'advertisement_management', 'reels', 'flash_sale',
        'deliveryman_management', 'employee',
        'wallet_management', 'report_section',
        'business_management', 'business_overview', 'store_management', 'business_settings',
        'business_section', 'customer_engagement',
    ];

    /**
     * ...and a service provider's. `campaign` is C3; the four report keys are offered one by one by
     * the Service group's own card, and `report_section` by the Finance card -- prune() lets the
     * second card keep the key the first did not claim.
     */
    private const SERVICE_BOXES = [
        'dashboard', 'profile',
        'service_booking', 'service_request', 'custom_request', 'serviceman',
        'service_management', 'category',
        'report', 'vat_report', 'expense_report', 'disbursement_report', 'report_section',
        'campaign', 'coupon', 'banner', 'advertisement_management', 'reels',
        'employee', 'wallet_management',
        'business_management', 'business_overview', 'store_management', 'business_settings',
        'business_section', 'customer_engagement',
    ];

    private const RENTAL_BOXES = [
        'dashboard', 'profile',
        'trip', 'vehicle', 'driver', 'marketing',
        'coupon', 'banner', 'advertisement_management', 'reels',
        'employee', 'wallet_management', 'report', 'report_section',
        'business_management', 'business_overview', 'store_management', 'business_settings',
        'business_section', 'customer_engagement',
    ];

    /**
     * The box lists above were measured on a store with every capability switched on, so the
     * fixtures force those columns rather than inheriting whatever the template row happened to
     * carry. What is left is global: three settings that add or drop a box for every vendor at
     * once, and none of which this phase touches.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (Helpers::check_website_builder_status()) {
            $this->markTestSkipped('the website builder is on, which adds a `custom_website` box these lists were measured without');
        }

        if (! Helpers::storeCategoryStatus()) {
            $this->markTestSkipped('store categories are off, so `my_category` is not offered');
        }

        if (! addon_published_status('ReelsModule') || ! Helpers::get_business_settings('vendor_can_upload_reels')) {
            $this->markTestSkipped('reels are off, so the `reels` box is not offered');
        }
    }

    /** A vendor with one store of this type, with every capability its module allows. */
    private function vendorRunning(string ...$moduleTypes): array
    {
        $templates = [];
        foreach ($moduleTypes as $type) {
            $templates[$type] = $this->storeTemplateOrSkip($type);
        }

        $vendor = $this->makeVendor(reset($templates)->zone_id);
        $stores = [];

        foreach ($templates as $type => $template) {
            $stores[$type] = $this->copyStoreTo($vendor, $template, [
                'zone_id' => $vendor->zone_id,
                'pos_system' => 1,
                'self_delivery_system' => 1,
                'reviews_section' => 1,
                'item_section' => 1,
            ]);
        }

        return [$vendor, $stores];
    }

    private function boxesAt(mixed $level, $vendor): array
    {
        return $this->offeredBoxes(
            $this->asVendor($vendor, $level)->get(route('vendor.custom-role.create'))->assertOk()->getContent()
        );
    }

    /**
     * Vendor-44/45. The form is the union over the vendor's stores, and the same union whichever
     * level the panel is on -- so the Business level no longer hands out a grocery-shaped form.
     *
     * The union is asserted against the two single-store forms rather than against a list written
     * out here: that is the actual promise ("what any of my stores can do"), and it cannot drift
     * with the dataset.
     */
    public function test_the_role_form_is_the_union_of_what_the_vendors_stores_can_do(): void
    {
        [$groceryOnly, ] = $this->vendorRunning('grocery');
        [$serviceOnly, ] = $this->vendorRunning('service');
        [$both, $stores] = $this->vendorRunning('grocery', 'service');

        // A plain union, nothing subtracted: prune() de-duplicates the keys two cards share, so
        // the vendor who runs both is offered exactly what the two single-store vendors are.
        $expected = array_values(array_unique(array_merge(
            $this->boxesAt(StoreContext::BUSINESS, $groceryOnly),
            $this->boxesAt(StoreContext::BUSINESS, $serviceOnly),
        )));

        foreach ([StoreContext::BUSINESS, $stores['grocery'], $stores['service']] as $level) {
            $this->assertEqualsCanonicalizing($expected, $this->boxesAt($level, $both),
                'the form is the vendor\'s: the same union at the Business level and on either store');
        }
    }

    /**
     * The regression that matters most (plan C2): for a vendor with ONE store the union IS that
     * store, so the form must not have changed shape -- and in particular must not change when the
     * panel moves between that store and the Business level.
     */
    public function test_a_single_store_vendors_form_is_the_same_at_both_levels(): void
    {
        foreach (['grocery', 'food', 'pharmacy', 'ecommerce', 'service', 'rental'] as $type) {
            if (! $this->storeTemplate($type)) {
                continue;
            }

            [$vendor, $stores] = $this->vendorRunning($type);

            $this->assertEqualsCanonicalizing(
                $this->boxesAt($stores[$type], $vendor),
                $this->boxesAt(StoreContext::BUSINESS, $vendor),
                "a {$type}-only vendor must be offered the same boxes at both levels"
            );
        }
    }

    public function test_a_core_store_vendors_form_is_the_measured_set(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery');

        $this->assertEqualsCanonicalizing(self::CORE_STORE_BOXES, $this->boxesAt($stores['grocery'], $vendor));
    }

    /**
     * A service-only vendor: every Service key, `campaign` (C3), and none of the store pages a
     * service provider does not have.
     */
    public function test_a_service_only_vendors_form_carries_the_service_keys_and_no_store_keys(): void
    {
        [$vendor, $stores] = $this->vendorRunning('service');

        foreach ([StoreContext::BUSINESS, $stores['service']] as $level) {
            $boxes = $this->boxesAt($level, $vendor);

            $this->assertEqualsCanonicalizing(self::SERVICE_BOXES, $boxes);

            foreach (['service_management', 'service_booking', 'service_request', 'custom_request', 'serviceman', 'report', 'campaign'] as $key) {
                $this->assertContains($key, $boxes, "a service vendor must be able to grant {$key}");
            }

            foreach (['item', 'pos', 'addon', 'flash_sale', 'order', 'my_category', 'deliveryman_management', 'trip', 'vehicle', 'driver', 'marketing'] as $key) {
                $this->assertNotContains($key, $boxes, "a service vendor has no {$key} page to grant");
            }
        }
    }

    public function test_a_rental_only_vendors_form_carries_the_rental_keys_and_not_campaign(): void
    {
        [$vendor, $stores] = $this->vendorRunning('rental');

        foreach ([StoreContext::BUSINESS, $stores['rental']] as $level) {
            $boxes = $this->boxesAt($level, $vendor);

            $this->assertEqualsCanonicalizing(self::RENTAL_BOXES, $boxes);

            foreach (['trip', 'vehicle', 'driver', 'marketing', 'report'] as $key) {
                $this->assertContains($key, $boxes, "a rental vendor must be able to grant {$key}");
            }

            // Rental has no campaign screens of its own -- it uses `marketing` (plan C3).
            $this->assertNotContains('campaign', $boxes);

            foreach (['item', 'pos', 'order', 'service_management', 'serviceman'] as $key) {
                $this->assertNotContains($key, $boxes);
            }
        }
    }

    /**
     * `applicable()` promises to be independent of who is logged in, so the form offers the same
     * boxes to the owner and to an employee who manages roles. The union is the vendor's, and both
     * actors resolve to the same vendor.
     */
    public function test_an_owner_and_a_role_holding_employee_are_offered_the_same_form(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery', 'service');
        $employee = $this->makeEmployee($vendor, $this->makeRole($vendor, ['role', 'employee', 'dashboard']), $stores['grocery']);

        $asEmployee = $this->offeredBoxes(
            $this->asEmployee($employee, $stores['grocery'])->get(route('vendor.custom-role.create'))->assertOk()->getContent()
        );

        $this->assertEqualsCanonicalizing($this->boxesAt($stores['grocery'], $vendor), $asEmployee);
    }

    /**
     * The form and the whitelist that validates its POST have to be the same list, or saving the
     * form the panel just rendered fails. `offeredKeys()` is what `CustomRoleStoreRequest` builds
     * `Rule::in()` from; the checkboxes are what the vendor can actually tick.
     */
    public function test_every_box_the_form_draws_is_a_key_the_post_accepts(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery', 'service', 'rental');

        foreach ([StoreContext::BUSINESS, $stores['service']] as $level) {
            $boxes = $this->boxesAt($level, $vendor);

            // Resolved in the same request scope the form was rendered in.
            $this->asVendor($vendor, $level);
            session()->put(StoreContext::SESSION_KEY, $level instanceof \App\Models\Store ? $level->id : $level);
            StoreContext::forget();
            VendorNav::flush();

            $this->assertEqualsCanonicalizing($boxes, VendorRolePermissionForm::forVendor()->offeredKeys());
        }
    }

    /**
     * Vendor-44's other half: `modules[]` was stored unvalidated, so a hand-edited form could
     * grant a permission the vendor's stores cannot even use -- and
     * `employee_module_permission_check()` honours whatever is in the row.
     */
    public function test_a_key_the_form_did_not_offer_is_refused_on_create(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery');

        foreach ([['order', 'trip'], ['order', 'serviceman'], ['order', 'not_a_permission']] as $modules) {
            $name = 'Escalation probe '.Str::random(6);

            $this->asVendor($vendor, $stores['grocery'])
                ->post(route('vendor.custom-role.store'), ['lang' => ['default'], 'name' => [$name], 'modules' => $modules])
                ->assertSessionHasErrors('modules.1');

            $this->assertSame(0, EmployeeRole::where('vendor_id', $vendor->id)->where('name', $name)->count(),
                'a refused POST must write nothing: '.implode(',', $modules));
        }

        // The same POST without the forbidden key is saved, so the whitelist is not simply refusing
        // everything.
        $good = 'Legit probe '.Str::random(6);
        $this->asVendor($vendor, $stores['grocery'])
            ->post(route('vendor.custom-role.store'), ['lang' => ['default'], 'name' => [$good], 'modules' => ['order']])
            ->assertRedirect(route('vendor.custom-role.index'));

        $this->assertSame(1, EmployeeRole::where('vendor_id', $vendor->id)->where('name', $good)->count());
    }

    public function test_a_key_the_form_did_not_offer_is_refused_on_update(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery');
        $role = $this->makeRole($vendor, ['order', 'item'], $stores['grocery']);

        $this->asVendor($vendor, $stores['grocery'])
            ->post(route('vendor.custom-role.update-role', $role->id), [
                'lang' => ['default'], 'name' => [$role->name], 'modules' => ['order', 'trip'],
            ])
            ->assertSessionHasErrors('modules.1');

        $this->assertSame(['order', 'item'], (array) json_decode(EmployeeRole::findOrFail($role->id)->modules),
            'a refused update must leave the stored role exactly as it was');
    }

    /**
     * The whitelist must not break the screen it guards: a role written by an older form holds the
     * finer-grained keys the group boxes now stand for, and re-saving it untouched has to work.
     * `EmployeeRoleService::legacyPermissionKeys()` is why.
     */
    public function test_a_legacy_role_re_saves_untouched(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery');

        $legacy = [
            'order', 'business_management', 'business_overview', 'store_management', 'business_settings',
            'reviews', 'chat', 'store_setup', 'notification_setup', 'my_shop', 'business_plan',
            'wallet', 'wallet_method', 'advertisement', 'advertisement_list',
            'expense_report', 'store_earning_report', 'disbursement_report', 'vat_report',
            'deliveryman', 'deliveryman_list', 'role',
            // The two that make this test bite. They belong to no VendorNav unit and no
            // MERGED_PERMISSIONS group, so only heldKeys() lets them through -- the Rental
            // module's own role form posts `bank_info`, and 4 of 5 real roles could not be
            // saved before that was added. Without them the rest of this list is already in
            // the whitelist by other means and the case proves nothing.
            'bank_info', 'custom_website',
        ];
        $role = $this->makeRole($vendor, $legacy, $stores['grocery']);

        $this->asVendor($vendor, $stores['grocery'])
            ->post(route('vendor.custom-role.update-role', $role->id), [
                'lang' => ['default'], 'name' => [$role->name], 'modules' => $legacy,
            ])
            ->assertRedirect(route('vendor.custom-role.index'))
            ->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing($legacy, (array) json_decode(EmployeeRole::findOrFail($role->id)->modules));
    }

    /**
     * A key two cards both claim is drawn once.
     *
     * `category` sits in the Store group's Catalog card and the Service group's, `report` in the
     * Service group's Reports card and the Finance one. prune() hands each key to the first card
     * that claims it. Asserted on the raw HTML and on total(), because offeredKeys() and the box
     * scraper both array_unique() and so cannot see a duplicate at all -- without this, dropping
     * the de-duplication draws every shared box twice and breaks the "x / N selected" counter
     * while every other assertion in this file stays green.
     */
    public function test_a_key_two_groups_share_is_offered_once(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery', 'service');

        $html = $this->asVendor($vendor, $stores['grocery'])
            ->get(route('vendor.custom-role.create'))->assertOk()->getContent();

        foreach (['category', 'report'] as $shared) {
            $this->assertSame(1, substr_count($html, 'name="modules[]" value="'.$shared.'"'),
                "{$shared} is claimed by a card in two groups and must be drawn once");
        }

        $form = VendorRolePermissionForm::forVendor();
        $this->assertSame(count($form->offeredKeys()), $form->total(),
            'the selected-count denominator must be the number of distinct boxes drawn');
    }

    /**
     * FOUND, NOT FIXED -- documents today's behaviour, which is not what the plan's C4 claimed.
     *
     * C4 was written to close "an employee who holds `role` can grant themselves
     * `business_management` -- the Business level, every store, the wallet -- even though the form
     * never offered the box". The form DOES offer that box: `business_management` is a unit with
     * `form_section => 'business'` and no capability rule, so `applicable()` answers true for every
     * vendor and the key is in `offeredKeys()`. The whitelist therefore accepts it, and a
     * role-holding employee can still write it -- for themselves, by editing their own role.
     *
     * So the hole C4 names is only closed for keys the vendor's stores cannot use (the case above).
     * Closing this one needs a different rule -- the actor's own grants, not the vendor's
     * capabilities -- which is a decision about what `role` means, not a validation fix. Flipped
     * to an assertion of refusal the day that lands.
     */
    public function test_an_employee_holding_role_can_still_grant_business_management(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery');
        $employee = $this->makeEmployee($vendor, $this->makeRole($vendor, ['role', 'dashboard'], $stores['grocery']), $stores['grocery']);
        $name = 'Self granted '.Str::random(6);

        $this->asEmployee($employee, $stores['grocery'])
            ->post(route('vendor.custom-role.store'), [
                'lang' => ['default'], 'name' => [$name], 'modules' => ['business_management'],
            ])
            ->assertRedirect(route('vendor.custom-role.index'));

        $this->assertSame(1, EmployeeRole::where('vendor_id', $vendor->id)->where('name', $name)->count(),
            'documents the open hole: the Business-level box is offered to every vendor, so the whitelist lets it through');
    }

    /**
     * FOUND, NOT FIXED -- a real regression this phase introduced, pinned here so it is not lost.
     *
     * `VendorRolePermissionForm`'s Finance group has a Reports card whose only registry key is
     * `report_section` -- the umbrella that grants the four core report pages, `store_earning_report`
     * among them. C2 gave that card `'show' => ! $this->runsService`, to stop it duplicating the
     * Report card inside the Service group. With the groups no longer mutually exclusive, a vendor
     * who runs a service provider AND a core store lost the card at every level, so no role of
     * theirs could be granted the store earning report -- `vendor.report.store-earning-*` is
     * guarded by `module:store_earning_report`, which only `report_section` carries.
     *
     * Fixed by dropping that `show`: `prune()` already drops a key a previous card claimed, which
     * is what the flag was for. This test now holds the fix rather than the bug.
     */
    public function test_a_vendor_running_a_service_provider_keeps_the_stores_report_section_box(): void
    {
        [$vendor, $stores] = $this->vendorRunning('grocery', 'service');

        $boxes = $this->boxesAt($stores['grocery'], $vendor);

        $this->assertContains('report_section', $boxes,
            'a vendor who also runs a service provider must still be able to grant their core store reports');

        // ...and the page behind it opens for a role granted every box the form offers. Saved
        // through the real POST, so the stored row is what the panel would have written.
        $name = 'Everything '.Str::random(6);
        $this->asVendor($vendor, $stores['grocery'])
            ->post(route('vendor.custom-role.store'), ['lang' => ['default'], 'name' => [$name], 'modules' => $boxes])
            ->assertRedirect(route('vendor.custom-role.index'))
            ->assertSessionHasNoErrors();

        $role = EmployeeRole::where('vendor_id', $vendor->id)->where('name', $name)->firstOrFail();
        // expandModules() fans the umbrella out to its four leaves on save.
        $this->assertContains('store_earning_report', (array) json_decode($role->modules));

        $employee = $this->makeEmployee($vendor, $role, $stores['grocery']);
        $this->asEmployee($employee, $stores['grocery'])
            ->get(route('vendor.report.store-earning-report'))
            ->assertOk();
    }

    /**
     * Asked for by name in the phase 3 write-up.
     *
     * `applicable()` deliberately no longer evaluates a unit's `visible` closure: the closure
     * answers the store-level question ("the store the panel is on"), `applicable()` the
     * vendor-wide one ("any store this vendor owns"). The cost of that split is that a unit given a
     * `visible` condition without its vendor-wide twin falls into `default => true`, and the role
     * form would then offer a permission the sidebar refuses to draw and the route refuses to open
     * -- QA Vendor-46 all over again, from the other end.
     *
     * The arms are read off the method's own tokens rather than by regex over the file, so
     * reformatting it cannot quietly turn this green.
     */
    public function test_every_unit_with_a_visible_condition_has_a_vendor_wide_arm_in_applicable(): void
    {
        $armed = $this->applicableArmKeys();

        $missing = [];
        foreach (VendorNav::units() as $key => $unit) {
            if (($unit['visible'] ?? null) !== null && ! in_array($key, $armed, true)) {
                $missing[] = $key;
            }
        }

        $this->assertSame([], $missing,
            'these units carry a `visible` condition but no arm in VendorNav::applicable(), so the role form '
            .'offers them to every vendor while the sidebar and the route guard refuse them: '.implode(', ', $missing));
    }

    /** ...and the reverse, which is a typo check: no arm may name a key that is not a unit. */
    public function test_applicable_only_answers_for_keys_that_are_units(): void
    {
        $this->assertSame([], array_values(array_diff($this->applicableArmKeys(), VendorNav::permissions())));
    }

    /**
     * The keys on the left of `=>` in `VendorNav::applicable()`'s match, by walking the method's
     * tokens: strings that lead to a `=>`, through commas. A string inside an arm's body (the
     * `in_array('service', $types)` ones) is followed by a variable or a bracket, not an arrow, so
     * it is dropped.
     *
     * @return string[]
     */
    private function applicableArmKeys(): array
    {
        $method = new \ReflectionMethod(VendorNav::class, 'applicable');
        $lines = array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);

        $keys = [];
        $pending = [];

        foreach (token_get_all('<?php '.implode('', $lines)) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $pending[] = trim($token[1], "'\"");

                    continue;
                }
                if ($token[0] === T_DOUBLE_ARROW) {
                    $keys = array_merge($keys, $pending);
                    $pending = [];

                    continue;
                }
                $pending = [];

                continue;
            }

            if ($token !== ',') {
                $pending = [];
            }
        }

        $this->assertNotEmpty($keys, 'the arms could not be read -- this sweep must never pass by finding nothing');

        return array_values(array_unique($keys));
    }
}
