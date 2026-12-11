<?php

namespace App\Services\Vendor;

use App\Models\VendorEmployee;
use App\Services\BaseService;
use App\Support\Storage\FileStorage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use App\CentralLogics\Helpers;

class VendorEmployeeService extends BaseService
{
    public function findByEmail(mixed $email): ?VendorEmployee
    {
        return VendorEmployee::where('email', $email)->first();
    }

    public function updateFirebaseToken(mixed $id, mixed $token): bool
    {
        return (bool) VendorEmployee::where('id', $id)->update(['firebase_token' => $token]);
    }

    /**
     * One store's employees. The search spans name, phone and email, matching the old controller.
     */
    /**
     * May the acting vendor-panel actor manage this module?
     *
     * Owner accounts always can; an employee can only when their role grants it.
     * `VendorLayoutService` asks the same question for the sidebar.
     */
    /**
     * Where to send an employee who cannot see the dashboard, or null for anyone who can.
     *
     * The first module their role grants wins, in a fixed order, so the landing page is stable
     * rather than depending on how the role was built.
     */
    public function landingUrl(): ?string
    {
        return Helpers::employee_landing_url();
    }

    public function canManageModule(string $module): bool
    {
        return Helpers::employee_module_permission_check($module) === true;
    }

    public function getStoreList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storeQuery($filters)
            ->withStorage()
            ->with(['stores:id,name,vendor_id', 'stores.translations'])
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** The same rows for the export — one query path, so screen and file cannot disagree. */
    public function getStoreExportRows(array $filters = []): Collection
    {
        return $this->storeQuery($filters)->latest()->get();
    }

    /** One of the vendor's employees, with the vendor's stores (all of them -- decision #25). */
    public function findForVendor(mixed $id, mixed $vendorId): ?VendorEmployee
    {
        return VendorEmployee::withStorage()->with('stores:id,vendor_id')->where('vendor_id', $vendorId)->find($id);
    }

    public function create(array $data): VendorEmployee
    {
        $employee = new VendorEmployee;
        $employee->f_name = $data['f_name'];
        $employee->l_name = $data['l_name'];
        $employee->phone = $data['phone'];
        $employee->email = $data['email'];
        $employee->employee_role_id = $data['role_id'];
        $employee->password = bcrypt($data['password']);
        $employee->vendor_id = $data['vendor_id'];
        $employee->image = isset($data['image']) ? FileStorage::upload('vendor/', $data['image']) : null;
        // No store is chosen: an employee reaches every store of the vendor (decision #25), and
        // `store_id` is only the store the panel opens on, which StoreContext fills in from the
        // vendor's first store when it is empty.
        $employee->save();

        return $employee;
    }

    /**
     * A blank password leaves the stored hash alone; a new one also clears both remember tokens so
     * existing sessions cannot continue, which is what the old controller did.
     */
    public function updateForStore(VendorEmployee $employee, array $data): VendorEmployee
    {
        if (($data['password'] ?? null) !== null) {
            $employee->password = bcrypt($data['password']);
            $employee->remember_token = null;
            $employee->login_remember_token = null;
        }

        if (isset($data['image'])) {
            $employee->image = FileStorage::update('vendor/', $employee->image, $data['image']);
        }

        $employee->f_name = $data['f_name'];
        $employee->l_name = $data['l_name'];
        $employee->phone = $data['phone'];
        $employee->email = $data['email'];
        $employee->employee_role_id = $data['role_id'];
        $employee->vendor_id = $data['vendor_id'];
        $employee->updated_at = now();
        $employee->is_logged_in = 0;
        $employee->save();

        return $employee;
    }

    public function deleteForVendor(mixed $id, mixed $vendorId): bool
    {
        return (bool) VendorEmployee::where('vendor_id', $vendorId)->where('id', $id)->delete();
    }

    private function storeQuery(array $filters): mixed
    {
        $terms = explode(' ', (string) ($filters['search'] ?? ''));

        // Employees are the vendor's, across all their stores (multi-store plan, decision #25).
        return VendorEmployee::where('vendor_id', $filters['vendor_id'] ?? null)
            ->with(['role'])
            ->when($filters['search'] ?? null, fn ($query) => $query->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere('f_name', 'like', "%{$term}%")
                        ->orWhere('l_name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%");
                }
            }));
    }

    /**
     * An employee has no store of their own, so unlike VendorService::updateProfile() there is
     * no store address to keep in step.
     */
    public function updateProfile(VendorEmployee $employee, array $data): VendorEmployee
    {
        $employee->f_name = $data['f_name'];
        $employee->l_name = $data['l_name'];
        $employee->phone = $data['phone'];

        if (array_key_exists('email', $data)) {
            $employee->email = $data['email'];
        }

        if (isset($data['image'])) {
            $employee->image = FileStorage::update('vendor/', $employee->image, $data['image']);
        }

        $employee->save();

        return $employee;
    }

    public function setPassword(VendorEmployee $employee, string $password): bool
    {
        $employee->password = bcrypt($password);

        return $employee->save();
    }

    /** The vendor id an employee's API token belongs to, or null. */
    public function vendorIdByAuthToken($token)
    {
        return VendorEmployee::where('auth_token', $token)->value('vendor_id');
    }

    /** The employee a vendor-employee login resolves, with the vendor and the store's module. */
    public function findByEmailForLogin(mixed $email): ?VendorEmployee
    {
        return VendorEmployee::with(['vendor', 'store.module'])->where('email', $email)->first();
    }
}
