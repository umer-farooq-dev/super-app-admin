<?php

namespace App\Http\Controllers\Vendor\Employee;

use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Employee\CustomRoleStoreRequest;
use App\Http\Requests\Panel\Vendor\Employee\CustomRoleUpdateRequest;
use App\Navigation\VendorRolePermissionForm;
use App\Services\Vendor\EmployeeRoleService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use App\Services\System\DateTimeFormatService;

/**
 * The roles a vendor defines for their employees, shared by all their stores (decision #25).
 *
 * `EmployeeRoleService` owns the rows and the permission-group expansion;
 * `App\Navigation\VendorRolePermissionForm` owns which permissions this VENDOR may grant at all.
 * What is left here is the two forms and the list.
 */
class CustomRoleController extends BaseController
{
    public function __construct(
        protected EmployeeRoleService $roleService,
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $roles = $this->roleService->getPanelList(
            ['vendor_id' => StoreContext::vendorId(), 'search' => $request?->input('search')],
            ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
        );

        $form = VendorRolePermissionForm::forVendor();

        return view('vendor-views.custom-role.index', [
            'rl' => $roles,
            'permissionLabels' => $form->labels(),
            'permissionTotal' => $form->total(),
            'display' => $this->roleDisplay($roles, $form->labels()),
        ]);
    }

    public function create(): View
    {
        return view('vendor-views.custom-role.create', $this->roleFormData());
    }

    public function store(CustomRoleStoreRequest $request): RedirectResponse
    {
        $this->roleService->create($request->payload());

        Toastr::success(translate('Added successfully'));

        return redirect()->route('vendor.custom-role.index');
    }

    public function edit(mixed $id): View
    {
        $role = $this->roleService->findForVendorOrFail($id, StoreContext::vendorId());

        return view('vendor-views.custom-role.edit', [
            'role' => $role,
            'selectedModules' => $this->roleService->normalizeSelected((array) json_decode($role['modules'])),
        ] + $this->roleFormData());
    }

    /** The read-only drawer on the list screen. */
    public function view(mixed $id): JsonResponse
    {
        $role = $this->roleService->findForVendorOrFail($id, StoreContext::vendorId());
        $form = VendorRolePermissionForm::forVendor();

        return response()->json([
            'view' => view('vendor-views.custom-role.partials._view_role', [
                'role' => $role,
                'permissionGroups' => $form->groups(),
                'permissionLabels' => $form->labels(),
                'legacyPermissions' => $this->roleService->legacyPermissionKeys(),
            ])->render(),
        ]);
    }

    public function update(CustomRoleUpdateRequest $request, mixed $id): RedirectResponse
    {
        $this->roleService->update($id, StoreContext::vendorId(), $request->payload());

        Toastr::success(translate('Updated successfully'));

        return redirect()->route('vendor.custom-role.index');
    }

    public function destroy(mixed $id): RedirectResponse
    {
        $vendorId = StoreContext::vendorId();

        if ($this->roleService->hasEmployees($id, $vendorId)) {
            Toastr::error(translate('Move its employees to another role before deleting this one.'));

            return back();
        }

        $this->roleService->delete($id, $vendorId);

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    /** Both forms offer the same language tabs and the same permission tree. */
    private function roleFormData(): array
    {
        $language = $this->businessSettingService->value('language', false) ?? null;
        $languages = $language ? (array) json_decode($language) : [];

        $languageLabels = $this->businessSettingService->languageLabels($languages);

        return [
            'language' => $language,
            'languages' => $languages,
            'languageLabels' => $languageLabels,
            'permissionGroups' => VendorRolePermissionForm::forVendor()->groups(),
        ];
    }

    /**
     * Per-row values the list used to work out in the Blade, keyed by role id.
     *
     * `edited` allows a minute's grace: a role saved once has `updated_at` a fraction after
     * `created_at`, and showing that as "Edited" would be wrong.
     */
    private function roleDisplay(iterable $roles, array $permissionLabels): array
    {
        $rows = [];

        foreach ($roles as $role) {
            $permissions = array_values(array_intersect(
                array_keys($permissionLabels),
                (array) json_decode($role['modules'])
            ));

            $edited = $role->updated_at
                && $role->created_at
                && $role->updated_at->gt($role->created_at->copy()->addMinute());

            $stamp = $edited ? $role->updated_at : $role->created_at;

            $rows[$role['id']] = [
                'name_short' => Str::limit($role['name'], 30, '...'),
                'permissions' => $permissions,
                'permission_count' => count($permissions),
                'employees' => $role->employees_count ?? 0,
                'edited' => $edited,
                'created_label' => $role->created_at ? app(DateTimeFormatService::class)->date($role->created_at) : null,
                'created_title' => $role->created_at ? app(DateTimeFormatService::class)->dateTime($stamp) : null,
                'created_human' => $role->created_at
                    ? ($edited ? translate('Edited').' '.$role->updated_at->diffForHumans() : $role->created_at->diffForHumans())
                    : null,
            ];
        }

        return $rows;
    }
}
