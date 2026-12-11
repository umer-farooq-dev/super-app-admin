<?php

namespace App\Http\Controllers\Vendor\Employee;

use App\Exports\StoreEmployeeListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Employee\EmployeeExportRequest;
use App\Http\Requests\Panel\Vendor\Employee\EmployeeStoreRequest;
use App\Http\Requests\Panel\Vendor\Employee\EmployeeUpdateRequest;
use App\Navigation\VendorRolePermissionForm;
use App\Services\System\DataSettingService;
use App\Services\Vendor\EmployeeRoleService;
use App\Services\Vendor\VendorEmployeeService;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Carbon\Carbon;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\System\DateTimeFormatService;

/**
 * The vendor's employees. An employee is the vendor's, not a store's: they work in every store
 * the vendor has, so there is nothing to assign (multi-store plan, decision #25).
 *
 * `VendorEmployeeService` owns `VendorEmployee`; `EmployeeRoleService` was added for `EmployeeRole`,
 * which had no service at all (architecture rule 1). Every lookup is scoped to the signed-in vendor.
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature;
 * see the refactor doc §5 D1.
 */
class EmployeeController extends BaseController
{
    public function __construct(
        protected VendorEmployeeService $employeeService,
        protected EmployeeRoleService $employeeRoleService,
        protected DataSettingService $dataSettingService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $employees = $this->employeeService->getStoreList(
            filters: $this->storeFilters($request?->input('search')),
            paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        return view('vendor-views.employee.list', [
            'em' => $employees,
            'current_employee_id' => auth('vendor_employee')->id(),
            'display' => $this->employeeDisplay($employees),
        ]);
    }

    public function create(): View
    {
        return view('vendor-views.employee.add-new', $this->formData(null));
    }

    /** What the shared employee form (_form.blade.php) needs, for add (null) or edit. */
    private function formData(mixed $employee): array
    {
        $permissionForm = VendorRolePermissionForm::forVendor();
        $loginSlug = $this->dataSettingService->findValueByKey('store_employee_login_url');

        $roles = $this->employeeRoleService->getVendorRoles(StoreContext::vendorId(), ordered: true);

        return [
            'employee' => $employee,
            'rls' => $roles,
            'permission_labels' => $permissionForm->labels(),
            'permission_total' => $permissionForm->total(),
            'login_url' => $loginSlug ? route('login', [$loginSlug]) : null,
            // D11: prepared here so the template makes no class call.
            'selected_role' => (string) old('role_id', $employee?->employee_role_id),
            'can_manage_roles' => $this->employeeService->canManageModule('role'),
            'role_permissions' => $roles->mapWithKeys(fn ($role) => [
                $role->id => array_values(array_intersect(
                    array_keys($permissionForm->labels()),
                    (array) json_decode($role->modules)
                )),
            ]),
            'password_rules' => [
                'length' => translate('Minimum characters').': 8',
                'lower' => translate('Lowercase letter'),
                'upper' => translate('Uppercase letter'),
                'number' => translate('Number'),
                'symbol' => translate('Symbol'),
            ],
        ];
    }

    public function store(EmployeeStoreRequest $request): RedirectResponse
    {
        $this->employeeService->create($request->payload());

        Toastr::success(translate('messages.Employee added successfully!'));

        return to_route('vendor.employee.list');
    }

    public function edit(mixed $id): View|RedirectResponse
    {
        $employee = $this->employeeService->findForVendor($id, StoreContext::vendorId());

        if (! $employee) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        // An employee may not edit their own record.
        if (auth('vendor_employee')->id() == $employee['id']) {
            Toastr::warning(translate('messages.Access denied'));

            return back();
        }

        return view('vendor-views.employee.edit', $this->formData($employee));
    }

    public function update(EmployeeUpdateRequest $request, mixed $id): RedirectResponse
    {
        $employee = $this->employeeService->findForVendor($id, StoreContext::vendorId());

        if (! $employee) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        // edit() refuses an employee their own record; update() did not, so an employee could post
        // their own id and give themselves another role.
        if (auth('vendor_employee')->id() == $employee->id) {
            Toastr::warning(translate('messages.Access denied'));

            return back();
        }

        $this->employeeService->updateForStore($employee, $request->payload());

        Toastr::success(translate('messages.Employee updated successfully!'));

        return to_route('vendor.employee.list');
    }

    public function destroy(mixed $id): RedirectResponse
    {
        $this->employeeService->deleteForVendor($id, StoreContext::vendorId());

        Toastr::info(translate('Deleted successfully'));

        return back();
    }

    public function listExport(EmployeeExportRequest $request): BinaryFileResponse
    {
        $export = new StoreEmployeeListExport([
            'employees' => $this->employeeService->getStoreExportRows(
                $this->storeFilters($request->input('search'))
            ),
            'search' => $request->input('search'),
        ]);

        return Excel::download($export, 'Employees.'.($request->isCsv() ? 'csv' : 'xlsx'));
    }

    /** Finished per-employee values for the listing — D11 keeps computation out of Blade. */
    private function employeeDisplay(iterable $employees): array
    {
        $currentId = auth('vendor_employee')->id();
        $rows = [];

        foreach ($employees as $employee) {
            $rows[$employee->id] = [
                'is_self' => $currentId == $employee->id,
                'created_date' => app(DateTimeFormatService::class)->date($employee->created_at),
                'created_at_full' => app(DateTimeFormatService::class)->dateTime($employee->created_at),
                'created_ago' => Carbon::parse($employee->created_at)->diffForHumans(),
            ];
        }

        return $rows;
    }

    private function storeFilters(?string $search): array
    {
        return [
            'vendor_id' => StoreContext::vendorId(),
            'search' => $search,
        ];
    }
}
