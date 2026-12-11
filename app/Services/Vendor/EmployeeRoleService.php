<?php

namespace App\Services\Vendor;

use App\Models\EmployeeRole;
use App\Services\BaseService;
use App\Traits\System\TranslationsTrait;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Owns `EmployeeRole` (architecture rule 1 — one service per model).
 *
 * Created in the EmployeeController slice with only the read the employee screens needed; the
 * create/update/delete it promised arrived with the CustomRoleController slice.
 *
 * Roles are the vendor's, shared by all their stores (multi-store plan, decision #25), so every
 * lookup is keyed on `vendor_id`. `store_id` is still stamped on a new role — the column is
 * required — but it no longer decides who may see or change it.
 */
class EmployeeRoleService extends BaseService
{
    use TranslationsTrait;

    /**
     * Permission keys that stand for a group of older, finer-grained keys.
     *
     * A role saved from the form stores the group key AND every key it covers, so that permission
     * checks written against the old keys keep passing. `expandModules()` does that on the way in;
     * `normalizeSelected()` reverses it on the way out so the form can tick the group box for a
     * role saved before the group existed.
     *
     * `App\Navigation\VendorNav` encodes the same relationships from the other direction, in its
     * per-item `grant` lists. The two are kept by hand and could drift. Deriving one from the
     * other would change which permissions a role expands to, so it is out of scope for a
     * refactor — recorded in the refactor doc instead.
     */
    public const MERGED_PERMISSIONS = [
        'customer_engagement' => ['reviews', 'chat'],
        'business_section' => ['store_setup', 'notification_setup', 'my_shop', 'business_plan'],
        'report_section' => ['expense_report', 'store_earning_report', 'disbursement_report', 'vat_report'],
        'wallet_management' => ['wallet', 'wallet_method'],
        'deliveryman_management' => ['deliveryman', 'deliveryman_list'],
        'advertisement_management' => ['advertisement', 'advertisement_list'],
        'employee' => ['role'],
    ];

    /**
     * The vendor's roles. `$ordered` exists because the two employee screens differ: the add form
     * lists them by name, the edit form in natural key order.
     */
    public function getVendorRoles(mixed $vendorId, bool $ordered = false): Collection
    {
        return EmployeeRole::where('vendor_id', $vendorId)
            ->when($ordered, fn ($query) => $query->orderBy('name'))
            ->get();
    }

    /** The role list screen: by name, with each role's employee count, optional keyword search. */
    public function getPanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $terms = array_filter(explode(' ', (string) ($filters['search'] ?? '')));

        return EmployeeRole::where('vendor_id', $filters['vendor_id'] ?? null)
            ->withCount('employees')
            ->orderBy('name')
            ->when($terms, fn ($query) => $query->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere('name', 'like', "%{$term}%");
                }
            }))
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * One of the vendor's roles with its translations, for the edit and view screens.
     *
     * Missing, or another vendor's, is a 404 — the vendor filter is what makes the id in the URL
     * safe to trust.
     */
    public function findForVendorOrFail(mixed $roleId, mixed $vendorId): EmployeeRole
    {
        return EmployeeRole::withAllTranslations()
            ->where('vendor_id', $vendorId)
            ->where(['id' => $roleId])
            ->firstOrFail(['id', 'name', 'modules']);
    }

    public function create(array $data): EmployeeRole
    {
        $role = new EmployeeRole();
        $this->fill($role, $data);
        $role->save();

        $this->insertTranslations($role, $data['translations'] ?? []);

        return $role;
    }

    public function update(mixed $roleId, mixed $vendorId, array $data): ?EmployeeRole
    {
        $role = EmployeeRole::where('vendor_id', $vendorId)->where(['id' => $roleId])->first();

        if (! $role) {
            return null;
        }

        $this->fill($role, $data);
        $role->save();

        $this->syncTranslations($role, $data['translations'] ?? []);

        return $role;
    }

    public function hasEmployees(mixed $roleId, mixed $vendorId): bool
    {
        $role = EmployeeRole::where('vendor_id', $vendorId)->where(['id' => $roleId])->first();

        return (bool) $role?->employees()->exists();
    }

    public function delete(mixed $roleId, mixed $vendorId): bool
    {
        $role = EmployeeRole::where('vendor_id', $vendorId)->where(['id' => $roleId])->first();

        return (bool) $role?->delete();
    }

    /** The group keys a role's stored module list implies, so the form can tick them. */
    public function normalizeSelected(array $modules): array
    {
        foreach (self::MERGED_PERMISSIONS as $merged => $covered) {
            if (! in_array($merged, $modules, true) && array_intersect($covered, $modules)) {
                $modules[] = $merged;
            }
        }

        return $modules;
    }

    /** Every older key that the group keys in `$modules` stand for, flattened and de-duplicated. */
    public function legacyPermissionKeys(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::MERGED_PERMISSIONS))));
    }

    private function fill(EmployeeRole $role, array $data): void
    {
        $role->name = $data['name'];
        $role->modules = json_encode($this->expandModules($data['modules'] ?? []));
        $role->status = 1;
        $role->vendor_id = $data['vendor_id'];
        // Kept from creation: an edit made at another store must not move the role.
        $role->store_id ??= $data['store_id'] ?? null;
    }

    private function expandModules(array $modules): array
    {
        foreach (self::MERGED_PERMISSIONS as $merged => $covered) {
            if (in_array($merged, $modules, true)) {
                $modules = array_merge($modules, $covered);
            }
        }

        return array_values(array_unique($modules));
    }
}
