<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\EmployeeRole;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * StoreContext is the one answer to "which store is this vendor request about"
 * (Documentation/multi-store/multi-store-implementation.md §2.2). These cases build a
 * vendor with two stores and check
 * that the default is unchanged, a choice is honoured only for an accessible store, and an
 * employee never reaches a store they are not assigned to.
 */
class StoreContextTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $first;

    private Store $second;

    private Store $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        $first = Store::withoutGlobalScopes()
            ->whereHas('vendor', fn ($q) => $q->where('status', 1))
            ->whereHas('module', fn ($q) => $q->whereNotIn('module_type', ['rental', 'service']))
            ->where('status', 1)
            ->orderBy('id')
            ->first();
        $foreign = $first ? Store::withoutGlobalScopes()->where('vendor_id', '!=', $first->vendor_id)->first() : null;

        if (! $first || ! $foreign) {
            $this->markTestSkipped('dataset needs an active store and a second vendor');
        }

        $this->vendor = Vendor::findOrFail($first->vendor_id);
        // Only this vendor's lowest-id store stays theirs, so "first store" is unambiguous.
        $this->first = Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->orderBy('id')->firstOrFail();
        $this->second = $this->makeSecondStore($this->first);
        $this->foreign = $foreign;
    }

    public function test_the_owner_gets_their_first_store_when_nothing_is_chosen(): void
    {
        $this->actingAs($this->vendor, 'vendor');

        $this->assertSame($this->first->id, StoreContext::id());
        $this->assertSame($this->first->id, Helpers::get_store_id());
        $this->assertEqualsCanonicalizing([$this->first->id, $this->second->id], StoreContext::accessibleStoreIds());
    }

    public function test_the_owner_can_choose_their_other_store(): void
    {
        $this->actingAs($this->vendor, 'vendor');

        $this->assertTrue(StoreContext::select($this->second->id));
        $this->assertSame($this->second->id, Helpers::get_store_id());
    }

    public function test_a_foreign_store_cannot_be_chosen(): void
    {
        $this->actingAs($this->vendor, 'vendor');

        $this->assertFalse(StoreContext::select($this->foreign->id));
        $this->assertSame($this->first->id, StoreContext::id());
    }

    public function test_a_foreign_store_planted_in_the_session_is_ignored(): void
    {
        $this->actingAs($this->vendor, 'vendor');
        session()->put(StoreContext::SESSION_KEY, $this->foreign->id);

        $this->assertSame($this->first->id, StoreContext::id());
    }

    public function test_an_employee_opens_on_their_own_store_not_the_owners_first(): void
    {
        $employee = $this->makeEmployee($this->second);
        $this->actingAs($employee, 'vendor_employee');

        $this->assertSame($this->second->id, StoreContext::id());
    }

    public function test_an_employee_can_switch_to_any_store_of_their_vendor(): void
    {
        // An employee is the vendor's, not a store's (decision #25): the column on their row only
        // says where the panel opens, never what they may reach.
        $employee = $this->makeEmployee($this->second);
        $this->actingAs($employee, 'vendor_employee');

        $this->assertEqualsCanonicalizing([$this->first->id, $this->second->id], StoreContext::accessibleStoreIds());
        $this->assertTrue(StoreContext::select($this->first->id));
        $this->assertSame($this->first->id, StoreContext::id());
    }

    public function test_an_inactive_legacy_default_store_does_not_block_employee_login(): void
    {
        $employee = $this->makeEmployee($this->first);
        $employee->forceFill(['is_logged_in' => 0])->saveQuietly();
        $this->first->forceFill([
            'status' => 0,
            'approval_status' => Store::APPROVAL_PENDING,
            'store_business_model' => 'none',
        ])->saveQuietly();
        $this->second->forceFill([
            'status' => 1,
            'approval_status' => Store::APPROVAL_APPROVED,
            'store_business_model' => 'commission',
        ])->saveQuietly();

        $response = $this->withSession(['six_captcha' => 'employee-login-probe'])->post(route('login_post'), [
            'email' => $employee->email,
            'password' => 'Secret#1234',
            'role' => 'vendor_employee',
            'set_default_captcha' => 1,
            'custome_recaptcha' => 'employee-login-probe',
        ]);

        $response->assertSessionDoesntHaveErrors();
        $this->assertAuthenticatedAs($employee, 'vendor_employee');
        $this->assertSame(1, (int) $employee->fresh()->is_logged_in);
    }

    public function test_an_owner_login_opens_at_the_business_level(): void
    {
        $this->vendor->forceFill(['password' => bcrypt('Secret#1234')])->saveQuietly();

        $response = $this->withSession([
            'six_captcha' => 'owner-login-probe',
            // A store chosen in an earlier session must not carry over into the new login.
            StoreContext::SESSION_KEY => $this->second->id,
        ])->post(route('login_post'), [
            'email' => $this->vendor->email,
            'password' => 'Secret#1234',
            'role' => 'vendor',
            'set_default_captcha' => 1,
            'custome_recaptcha' => 'owner-login-probe',
        ]);

        $response->assertSessionDoesntHaveErrors()->assertRedirect(route('vendor.business.dashboard'));
        $this->assertSame(StoreContext::BUSINESS, session(StoreContext::SESSION_KEY));
    }

    public function test_an_employee_without_the_business_level_still_logs_in_to_a_store(): void
    {
        $employee = $this->makeEmployee($this->first);

        $this->withSession(['six_captcha' => 'employee-login-probe'])->post(route('login_post'), [
            'email' => $employee->email,
            'password' => 'Secret#1234',
            'role' => 'vendor_employee',
            'set_default_captcha' => 1,
            'custome_recaptcha' => 'employee-login-probe',
        ])->assertSessionDoesntHaveErrors();

        $this->assertNotSame(StoreContext::BUSINESS, session(StoreContext::SESSION_KEY));
    }

    public function test_the_api_header_selects_an_accessible_store(): void
    {
        $this->giveToken();

        $this->getJson('/api/v1/vendor/profile', $this->ownerHeaders() + [StoreContext::HEADER => (string) $this->second->id])
            ->assertOk();

        $this->assertSame($this->second->id, StoreContext::id());
    }

    public function test_the_api_header_refuses_a_foreign_store(): void
    {
        $this->giveToken();

        $this->getJson('/api/v1/vendor/profile', $this->ownerHeaders() + [StoreContext::HEADER => (string) $this->foreign->id])
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'store');
    }

    public function test_an_api_employee_works_in_their_own_store(): void
    {
        $employee = $this->makeEmployee($this->second);

        $this->getJson('/api/v1/vendor/profile', [
            'Authorization' => 'Bearer '.$employee->auth_token,
            'vendorType' => 'employee',
            'Accept' => 'application/json',
        ])->assertOk();

        $this->assertSame($this->second->id, StoreContext::id());
    }

    public function test_suspending_one_store_keeps_the_owner_signed_in_while_another_is_active(): void
    {
        $this->giveToken();
        $this->second->forceFill(['status' => 1])->saveQuietly();

        $this->second->revokeApiTokens();

        $this->assertNotNull($this->vendor->fresh()->auth_token);
    }

    public function test_suspending_the_only_active_store_still_signs_the_owner_out(): void
    {
        $this->giveToken();
        Store::withoutGlobalScopes()->whereKey($this->second->id)->update(['status' => 0]);

        $this->first->revokeApiTokens();

        $this->assertNull($this->vendor->fresh()->auth_token);
    }

    /**
     * An employee works in every store of the vendor (decision #25), so suspending one of several
     * leaves them signed in and suspending the last active one signs them out -- the same test the
     * owner's own token gets, and at the same moment.
     */
    public function test_an_employees_token_follows_the_owners_when_a_store_is_suspended(): void
    {
        $employee = $this->makeEmployee($this->first);
        $this->second->forceFill(['status' => 1])->saveQuietly();

        $this->second->revokeApiTokens();
        $this->assertNotNull($employee->fresh()->auth_token, 'another store is still active');

        Store::withoutGlobalScopes()->whereKey($this->second->id)->update(['status' => 0]);
        $this->first->revokeApiTokens();
        $this->assertNull($employee->fresh()->auth_token, 'no active store left');
    }

    private function makeSecondStore(Store $from): Store
    {
        $raw = (array) DB::table('stores')->where('id', $from->id)->first();
        unset($raw['id']);
        $raw['name'] = 'Second store probe';
        $raw['phone'] = '+8801'.random_int(100000000, 999999999);
        $raw['slug'] = 'second-store-probe-'.Str::random(8);
        $raw['created_at'] = $raw['updated_at'] = now();

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }

    /** $store is only where the panel opens for them; they reach every store of the vendor. */
    private function makeEmployee(Store $store): VendorEmployee
    {
        $role = EmployeeRole::forceCreate(['name' => 'context probe', 'modules' => '[]', 'status' => 1, 'store_id' => $store->id, 'vendor_id' => $this->vendor->id]);

        $employee = VendorEmployee::forceCreate([
            'f_name' => 'Context', 'l_name' => 'Probe',
            'email' => 'context-probe-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#1234'),
            'employee_role_id' => $role->id,
            'vendor_id' => $this->vendor->id,
            'store_id' => $store->id,
            'status' => 1,
            'is_logged_in' => 1,
            'auth_token' => Str::random(40),
        ]);

        return $employee;
    }

    private function giveToken(): void
    {
        if (! $this->vendor->auth_token) {
            $this->vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();
        }
    }

    private function ownerHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
    }
}
