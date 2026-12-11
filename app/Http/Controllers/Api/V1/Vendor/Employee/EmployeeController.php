<?php

namespace App\Http\Controllers\Api\V1\Vendor\Employee;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Employee\EmployeeStoreRequest;
use App\Http\Requests\Vendor\Employee\EmployeeUpdateRequest;
use App\Services\Store\StoreService;
use App\Services\Vendor\EmployeeRoleService;
use App\Services\Vendor\VendorEmployeeService;
use App\Support\Vendor\StoreContext;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Employees in the vendor app (plan decision #25, tracker area 6).
 *
 * Employees belong to the **vendor**, not to a store: one person works in every store the vendor
 * has and is reached from any of them. So every endpoint here is vendor-scoped —
 * `StoreContext::vendor()?->id`, never the `storeId` header — and the app can call them from either
 * level.
 *
 * There is nothing to assign, so no store is asked for when adding or editing one; a `store_ids`
 * field from an older build of the app is accepted and ignored. Unlike delivery men and
 * servicemen there is no zone rule either: an employee works in the panel, so stores in different
 * zones sit together without trouble.
 */
class EmployeeController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly VendorEmployeeService $employeeService,
        private readonly EmployeeRoleService $employeeRoleService,
    ) {}

    /** 6.1 — the vendor's employees, with the stores each one covers. */
    public function index(Request $request): JsonResponse
    {
        $employees = $this->employeeService->getStoreList(
            filters: ['vendor_id' => StoreContext::vendor()?->id, 'search' => $request->input('search')],
            paginate: $this->pageParams($request),
        );

        return $this->responseFormatter(config('response.default_200'), [
            'data' => collect($employees->items())->map(fn ($employee) => $this->row($employee))->all(),
            'pagination' => $this->paginateFormatter($employees),
        ]);
    }

    /** 6.2 */
    public function store(EmployeeStoreRequest $request): JsonResponse
    {
        $employee = $this->employeeService->create($request->payload());

        return $this->responseFormatter(
            ['message' => translate('messages.Employee added successfully!')] + config('response.default_store_201'),
            ['employee_id' => $employee->id]
        );
    }

    /** 6.3 */
    public function update(EmployeeUpdateRequest $request, mixed $id): JsonResponse
    {
        $employee = $this->employeeService->findForVendor($id, StoreContext::vendor()?->id);

        if (! $employee) {
            return $this->errorResponse(config('response.default_404'), translate('messages.No data found'), 'employee_id');
        }

        // The panel refuses an employee their own record so they cannot grant themselves another
        // role; the app has to refuse it for the same reason. The signed-in party comes from
        // StoreContext, not the web guards -- those are never authenticated on an API request.
        if ($this->signedInEmployeeId() == $employee->id) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Access denied'), 'employee_id');
        }

        $this->employeeService->updateForStore($employee, $request->payload());

        return $this->responseFormatter(
            ['message' => translate('messages.Employee updated successfully!')] + config('response.default_update_200'),
            ['employee_id' => $employee->id]
        );
    }

    /** 6.4 */
    public function destroy(mixed $id): JsonResponse
    {
        if ($this->signedInEmployeeId() == $id) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Access denied'), 'employee_id');
        }

        if (! $this->employeeService->deleteForVendor($id, StoreContext::vendor()?->id)) {
            return $this->errorResponse(config('response.default_404'), translate('messages.No data found'), 'employee_id');
        }

        return $this->responseFormatter(
            ['message' => translate('Deleted successfully')] + config('response.default_delete_200')
        );
    }

    /** 6.5 — the roles this vendor has written, for the role picker on the form. */
    public function roles(): JsonResponse
    {
        $roles = $this->employeeRoleService->getVendorRoles(StoreContext::vendor()?->id, ordered: true);

        return $this->responseFormatter(config('response.default_200'), $roles->map(fn ($role) => [
            'id' => (int) $role->id,
            'name' => $role->name,
        ])->values()->all());
    }

    /**
     * 6.6 — the vendor's stores.
     *
     * Kept for the app, which still calls it; there is nothing to assign any more, so the answer
     * is simply every store the vendor has — which is where an employee may work.
     */
    public function assignableStores(): JsonResponse
    {
        $stores = app(StoreService::class)->getAssignableStores(StoreContext::accessibleStoreIds());

        return $this->responseFormatter(config('response.default_200'), $stores->map(fn ($store) => [
            'id' => (int) $store->id,
            'name' => $store->name,
        ])->values()->all());
    }

    /** The employee making this request, or null when the owner is signed in. */
    private function signedInEmployeeId(): ?int
    {
        $actor = StoreContext::actor();

        return $actor instanceof \App\Models\VendorEmployee ? (int) $actor->id : null;
    }

    /** One employee as the app draws them: who they are, their role, and the stores they cover. */
    private function row(mixed $employee): array
    {
        return [
            'id' => (int) $employee->id,
            'f_name' => $employee->f_name,
            'l_name' => $employee->l_name,
            'email' => $employee->email,
            'phone' => $employee->phone,
            'image_full_url' => $employee->image_full_url,
            'role' => $employee->role?->name,
            'role_id' => (int) $employee->employee_role_id,
            'stores' => $employee->stores->map(fn ($store) => [
                'id' => (int) $store->id,
                'name' => $store->name,
            ])->values()->all(),
        ];
    }
}
