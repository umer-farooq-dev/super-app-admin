<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The vendor's employee edit page uses the same form as the add page (_form.blade.php, 2026-11-19):
 * same layout, filled with the employee, and with the photo and password optional, as
 * EmployeeUpdateRequest has always allowed.
 */
class VendorEmployeeFormSharedTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private VendorEmployee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->employee = VendorEmployee::query()->whereNotNull('employee_role_id')
            ->whereHas('vendor', fn ($q) => $q->where('status', 1))->orderBy('id')->first()
            ?? $this->markTestSkipped('needs a vendor employee with a role');
        $this->vendor = Vendor::findOrFail($this->employee->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => $this->vendor->login_remember_token ?: Str::random(40)])->saveQuietly();
    }

    public function test_add_and_edit_render_the_same_form(): void
    {
        $add = $this->owner()->get(route('vendor.employee.add-new'))->assertOk()->getContent();
        $edit = $this->owner()->get(route('vendor.employee.edit', [$this->employee->id]))->assertOk()->getContent();

        foreach (['add' => $add, 'edit' => $edit] as $page => $html) {
            $this->assertStringContainsString('id="employee_form"', $html, $page);
            $this->assertStringContainsString('class="tps empf"', $html, $page);
            $this->assertStringContainsString('empf-identity', $html, $page);
            $this->assertStringContainsString('id="password_rules"', $html, $page);
        }

        $this->assertStringContainsString('action="'.route('vendor.employee.update', [$this->employee->id]).'"', $edit);
        $this->assertStringContainsString('value="'.e($this->employee->f_name).'"', $edit);
        $this->assertStringContainsString('value="'.e($this->employee->email).'"', $edit);
        $this->assertMatchesRegularExpression('/<option value="'.$this->employee->employee_role_id.'"\s+selected>/', $edit);
        $this->assertStringContainsString('has-image', $edit);
    }

    public function test_photo_and_password_are_required_only_when_adding(): void
    {
        $add = $this->owner()->get(route('vendor.employee.add-new'))->assertOk()->getContent();
        $edit = $this->owner()->get(route('vendor.employee.edit', [$this->employee->id]))->assertOk()->getContent();

        foreach (['employee_image', 'password', 'confirm_password'] as $id) {
            $this->assertTrue($this->isRequired($add, $id), "add: {$id} required");
            $this->assertFalse($this->isRequired($edit, $id), "edit: {$id} optional");
        }
    }

    public function test_saving_the_edit_form_without_photo_or_password_keeps_them(): void
    {
        $before = $this->employee->only(['image', 'password']);

        $this->owner()->post(route('vendor.employee.update', [$this->employee->id]), [
            'f_name' => 'Edited',
            'l_name' => $this->employee->l_name,
            'email' => $this->employee->email,
            'phone' => $this->employee->phone,
            'role_id' => $this->employee->employee_role_id,
            'password' => '',
            'confirmPassword' => '',
        ])->assertRedirect(route('vendor.employee.list'));

        $after = $this->employee->fresh();
        $this->assertSame('Edited', $after->f_name);
        $this->assertSame($before, $after->only(['image', 'password']));
    }

    private function isRequired(string $html, string $id): bool
    {
        preg_match('/<input\b[^>]*\bid="'.$id.'"[^>]*>/s', $html, $tag);
        $this->assertNotEmpty($tag, "no #{$id}");

        return (bool) preg_match('/\srequired(\s|=|>)/', $tag[0]);
    }

    private function owner(): static
    {
        $store = Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->orderBy('id')->first();

        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            StoreContext::SESSION_KEY => $store?->id ?? StoreContext::BUSINESS,
        ]);
    }
}
