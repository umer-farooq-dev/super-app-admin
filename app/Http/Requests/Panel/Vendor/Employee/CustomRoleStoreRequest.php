<?php

namespace App\Http\Requests\Panel\Vendor\Employee;

use App\CentralLogics\Helpers;
use App\Models\EmployeeRole;
use App\Navigation\VendorRolePermissionForm;
use App\Services\Vendor\EmployeeRoleService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Panel request — plain FormRequest, so a failure redirects back with the error bag rather than
 * emitting the API envelope (§5 D2).
 *
 * The rules are the controller's old inline set, moved verbatim. Note that `unique` is applied to
 * the `name` ARRAY rather than to `name.0`; that is how it has always been and it does reject a
 * duplicate, so it is left alone (R2).
 */
class CustomRoleStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'modules' => 'required|array|min:1',
            // The posted keys were unvalidated: anything a hand-edited form sent was stored and
            // later honoured by Helpers::employee_module_permission_check(), so an employee who
            // holds `role` could grant a permission the form had never offered them. Whitelisted
            // against the form this vendor is actually shown (QA Vendor-44/45 made that knowable).
            'modules.*' => [Rule::in($this->grantableKeys())],
            'name' => [
                'required',
                Rule::unique('employee_roles')->where(fn ($query) => $query->where('vendor_id', Helpers::get_vendor_id())),
            ],
            'name.0' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('messages.Role name is required'),
            'modules.required' => translate('messages.Please select at least one module'),
            'modules.*.in' => translate('messages.A permission your business cannot use was submitted'),
            'name.0.required' => translate('Default name is required'),
        ];
    }

    /**
     * What this vendor's role form offers, plus the older finer-grained keys the group boxes stand
     * for, plus whatever the role being edited already holds.
     *
     * Built from the form, never hand-listed: the two would drift and a whitelist that is wrong
     * breaks role saving outright. That is not hypothetical -- the first cut rejected `bank_info`
     * and `custom_website`, which the Rental module's own role form
     * (Modules/Rental/Resources/views/provider/employee/*.blade.php) posts and which belong to no
     * VendorNav unit, so an unchanged re-save of an existing role failed validation outright.
     *
     * Hence `heldKeys()`: the rule exists to stop a NEW permission being granted, not to refuse a
     * role the vendor already has. Anything already stored is passed through untouched.
     */
    private function grantableKeys(): array
    {
        $offered = VendorRolePermissionForm::forVendor()->offeredKeys();

        return array_values(array_unique(array_merge(
            $offered,
            $this->legacyLeavesOf($offered),
            $this->heldKeys(),
        )));
    }

    /**
     * The finer-grained keys the offered group boxes stand for.
     *
     * Scoped to the groups this vendor was actually offered, not every group there is. The blanket
     * union let a service-only vendor grant `deliveryman_list` -- the Deliveryman card is pruned
     * for them, but `Helpers::storeCapability('deliveryman_list')` reads the raw
     * `self_delivery_system` column with no module-type rule, so the page then opened. Six rental
     * stores in the live data carry that column set. Keys a role already holds come back through
     * heldKeys() regardless, so nothing that used to save stops saving.
     */
    private function legacyLeavesOf(array $offered): array
    {
        $leaves = [];

        foreach (EmployeeRoleService::MERGED_PERMISSIONS as $group => $covered) {
            if (in_array($group, $offered, true)) {
                $leaves = array_merge($leaves, $covered);
            }
        }

        return $leaves;
    }

    /**
     * The keys the role under edit already carries. Empty on create, and read straight off the
     * stored row rather than off the request, so a hand-edited form cannot widen it.
     */
    private function heldKeys(): array
    {
        $roleId = $this->route('id');

        if ($roleId === null) {
            return [];
        }

        $stored = EmployeeRole::where('vendor_id', Helpers::get_vendor_id())->find($roleId)?->modules;

        return array_values(array_filter((array) json_decode((string) $stored, true), 'is_string'));
    }

    public function payload(): array
    {
        return [
            'name' => $this->defaultName(),
            'modules' => (array) $this->input('modules'),
            'vendor_id' => Helpers::get_vendor_id(),
            'store_id' => Helpers::get_store_id(),
            'translations' => $this->translationRows(),
        ];
    }

    public function defaultName(): mixed
    {
        return $this->input('name.'.array_search('default', (array) $this->input('lang', [])));
    }

    /**
     * `default` is skipped, a filled value is written as-is, and an EMPTY value whose locale is the
     * app's current locale falls back to the default name.
     */
    public function translationRows(): array
    {
        $appLocale = str_replace('_', '-', app()->getLocale());
        $default = $this->defaultName();
        $rows = [];

        foreach ((array) $this->input('lang', []) as $index => $locale) {
            if ($locale === 'default') {
                continue;
            }

            $value = $this->input('name.'.$index);

            if ($appLocale === $locale && ! $value) {
                $rows[] = ['locale' => $locale, 'key' => 'name', 'value' => $default];
            } elseif ($value) {
                $rows[] = ['locale' => $locale, 'key' => 'name', 'value' => $value];
            }
        }

        return $rows;
    }
}
