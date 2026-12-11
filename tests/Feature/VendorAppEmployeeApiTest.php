<?php

namespace Tests\Feature;

use App\Models\EmployeeRole;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tracker area 6 — employees in the vendor app.
 *
 * Employees belong to the vendor and are assigned to one or more of that vendor's stores
 * (plan decision #25). The app had no employee endpoints at all; these are them.
 */
class VendorAppEmployeeApiTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $storeA;

    private Store $storeB;

    private EmployeeRole $role;

    private Vendor $other;

    private Store $otherStore;

    private EmployeeRole $otherRole;

    private VendorEmployee $otherEmployee;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $template = Store::withoutGlobalScopes()->approved()
            ->whereNotNull('zone_id')->whereNotNull('vendor_id')->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved store');
        }

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Emp', 'l_name' => 'Owner', 'email' => 'emp-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'zone_id' => $template->zone_id, 'auth_token' => Str::random(40),
        ]);

        $this->storeA = $this->storeFor($template);
        $this->storeB = $this->storeFor($template);

        $this->role = EmployeeRole::forceCreate([
            'name' => 'Probe Role '.Str::random(4), 'modules' => json_encode(['order']),
            'status' => 1, 'vendor_id' => $this->vendor->id,
        ]);

        // A second vendor with their own store, role and employee. Built here rather than looked
        // for: the three tests below are the cross-vendor isolation checks, and a dataset that
        // happens not to have a neighbour would skip exactly the ones worth running.
        $this->other = Vendor::forceCreate([
            'f_name' => 'Other', 'l_name' => 'Owner', 'email' => 'other-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1, 'zone_id' => $template->zone_id,
        ]);

        $this->otherStore = $this->storeFor($template);
        $this->otherStore->forceFill(['vendor_id' => $this->other->id])->saveQuietly();

        $this->otherRole = EmployeeRole::forceCreate([
            'name' => 'Other Role '.Str::random(4), 'modules' => json_encode(['order']),
            'status' => 1, 'vendor_id' => $this->other->id,
        ]);

        $this->otherEmployee = VendorEmployee::forceCreate([
            'f_name' => 'Other', 'l_name' => 'Staff',
            'email' => 'other-emp-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'),
            'employee_role_id' => $this->otherRole->id,
            'vendor_id' => $this->other->id,
            'store_id' => $this->otherStore->id,
        ]);
    }

    private function storeFor(Store $template): Store
    {
        $store = $template->replicate(['slug']);
        $store->vendor_id = $this->vendor->id;
        $store->name = 'Emp Probe '.Str::random(6);
        $store->slug = 'emp-probe-'.Str::random(8);
        $store->email = 'emp-store-'.Str::random(8).'@example.test';
        $store->phone = '+8801'.random_int(100000000, 999999999);
        $store->approval_status = Store::APPROVAL_APPROVED;
        $store->status = 1;
        $store->save();

        return $store;
    }

    private function headers(?string $storeId = null): array
    {
        return array_filter([
            'Authorization' => 'Bearer '.$this->vendor->auth_token,
            'vendorType' => 'owner',
            'storeId' => $storeId,
            'Accept' => 'application/json',
        ]);
    }

    /** No store is chosen: an employee reaches every store of the vendor (decision #25). */
    private function payload(): array
    {
        return [
            'f_name' => 'Probe', 'l_name' => 'Employee',
            'email' => 'probe-emp-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'role_id' => $this->role->id,
            'password' => 'Secret#12345',
            'image' => UploadedFile::fake()->image('emp.png'),
        ];
    }

    public function test_the_picker_offers_the_vendors_stores(): void
    {
        $rows = $this->getJson('/api/v1/vendor/employee/assignable-stores', $this->headers())
            ->assertOk()->json('content');

        $ids = array_column($rows, 'id');
        $this->assertContains($this->storeA->id, $ids);
        $this->assertContains($this->storeB->id, $ids);
    }

    /** An employee is not a courier: no zone, so no zone key and no zone rule. */
    public function test_the_employee_picker_carries_no_zone(): void
    {
        $rows = $this->getJson('/api/v1/vendor/employee/assignable-stores', $this->headers())
            ->assertOk()->json('content');

        $this->assertArrayNotHasKey('zone_id', $rows[0]);
    }

    public function test_the_role_list_is_this_vendors_own(): void
    {
        $ids = array_column(
            $this->getJson('/api/v1/vendor/employee/roles', $this->headers())->assertOk()->json('content'),
            'id'
        );

        $this->assertContains($this->role->id, $ids);
        $this->assertNotContains($this->otherRole->id, $ids, 'another vendor’s role must not be offered');
    }

    public function test_an_added_employee_reaches_every_store_of_the_vendor(): void
    {
        $response = $this->post('/api/v1/vendor/employee/store', $this->payload(), $this->headers())
            ->assertSuccessful();

        $id = $response->json('content.employee_id');
        $this->assertNotNull($id);

        $employee = VendorEmployee::findOrFail($id);
        $reaches = $employee->stores()->pluck('stores.id')->map('intval')->all();

        $this->assertSame((int) $this->vendor->id, (int) $employee->vendor_id);
        $this->assertContains($this->storeA->id, $reaches);
        $this->assertContains($this->storeB->id, $reaches);
        $this->assertNotContains($this->otherStore->id, $reaches, 'another vendor’s store is never reached');
    }

    public function test_the_list_shows_the_employee_and_the_stores_they_cover(): void
    {
        $id = $this->post('/api/v1/vendor/employee/store', $this->payload(), $this->headers())
            ->json('content.employee_id');

        $rows = $this->getJson('/api/v1/vendor/employee/list', $this->headers())->assertOk()->json('content.data');
        $row = collect($rows)->firstWhere('id', $id);

        $this->assertNotNull($row, 'the new employee must appear in the vendor’s list');

        $covered = array_column($row['stores'], 'id');
        $this->assertContains($this->storeA->id, $covered);
        $this->assertContains($this->storeB->id, $covered);
        $this->assertNotContains($this->otherStore->id, $covered);
        $this->assertSame($this->role->name, $row['role']);
    }

    /** Vendor-scoped, so it answers the same from either level — with or without a storeId. */
    public function test_the_list_is_the_same_from_either_level(): void
    {
        $this->post('/api/v1/vendor/employee/store', $this->payload(), $this->headers());

        $business = $this->getJson('/api/v1/vendor/employee/list', $this->headers())->json('content.data');
        $store = $this->getJson('/api/v1/vendor/employee/list', $this->headers((string) $this->storeA->id))->json('content.data');

        $this->assertEqualsCanonicalizing(array_column($business, 'id'), array_column($store, 'id'));
    }

    public function test_a_role_of_another_vendor_is_refused(): void
    {
        $this->post('/api/v1/vendor/employee/store',
            ['role_id' => $this->otherRole->id] + $this->payload(), $this->headers())
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'role_id');
    }

    /**
     * There is no moving an employee between stores -- they work in all of them. An older build of
     * the app still posts `store_ids`; it must be ignored rather than refused, and must not narrow
     * what the employee reaches.
     */
    public function test_a_store_ids_field_from_an_older_app_is_ignored(): void
    {
        $id = $this->post('/api/v1/vendor/employee/store', $this->payload(), $this->headers())
            ->json('content.employee_id');

        $employee = VendorEmployee::findOrFail($id);

        $this->post('/api/v1/vendor/employee/update/'.$id, [
            'f_name' => 'Moved', 'l_name' => 'Employee',
            'email' => $employee->email, 'phone' => $employee->phone,
            'role_id' => $this->role->id,
            'store_ids' => [$this->storeB->id],
        ], $this->headers())->assertSuccessful();

        $reaches = $employee->fresh()->stores()->pluck('stores.id')->map('intval')->all();
        $this->assertContains($this->storeA->id, $reaches, 'the ignored field must not narrow their reach');
        $this->assertContains($this->storeB->id, $reaches);
    }

    public function test_an_employee_of_another_vendor_cannot_be_edited(): void
    {
        $foreign = $this->otherEmployee;

        $this->post('/api/v1/vendor/employee/update/'.$foreign->id, [
            'f_name' => 'Hijack', 'email' => $foreign->email, 'phone' => $foreign->phone,
            'role_id' => $this->role->id,
        ], $this->headers())->assertStatus(404);
    }

    public function test_an_employee_can_be_deleted(): void
    {
        $id = $this->post('/api/v1/vendor/employee/store',
            $this->payload(), $this->headers())->json('content.employee_id');

        $this->deleteJson('/api/v1/vendor/employee/delete/'.$id, [], $this->headers())->assertOk();

        $this->assertNull(VendorEmployee::find($id));
    }

    public function test_deleting_an_employee_of_another_vendor_is_refused(): void
    {
        $foreign = $this->otherEmployee->id;

        $this->deleteJson('/api/v1/vendor/employee/delete/'.$foreign, [], $this->headers())->assertStatus(404);
        $this->assertNotNull(VendorEmployee::find($foreign));
    }
}
