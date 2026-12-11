<?php

namespace App\Http\Controllers\Vendor\Profile;

use App\Support\Vendor\StoreContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Profile\ProfilePasswordUpdateRequest;
use App\Http\Requests\Panel\Vendor\Profile\ProfileUpdateRequest;
use App\Services\Vendor\BusinessOverviewService;
use App\Services\Vendor\VendorEmployeeService;
use App\Services\Vendor\VendorService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * The signed-in vendor's own profile — served to the store owner and to a store employee.
 *
 * Which of the two is signed in is auth state, so it resolves here and the controller then picks
 * the owning service. That is the designed seam (architecture rule 4); neither service knows
 * about the other.
 *
 * Extends `Controller`, not `BaseController`: the two are identical apart from
 * `ControllerInterface` forcing an `index()`, and this controller has no listing. See the
 * refactor doc §5 D1.
 */
class ProfileController extends Controller
{
    public function __construct(
        protected VendorService $vendorService,
        protected VendorEmployeeService $vendorEmployeeService,
    ) {
    }

    public function view(): View
    {
        $isEmployee = ! auth('vendor')->check();
        $profileUser = $isEmployee ? auth('vendor_employee')->user() : auth('vendor')->user();

        // Eager-loaded here so the template never resolves a relation itself (rule 7).
        $profileUser?->loadMissing($isEmployee ? ['storage', 'role'] : ['storage']);

        return view('vendor-views.profile.index', [
            'profile_user' => $profileUser,
            'is_employee' => $isEmployee,
            'store' => StoreContext::store(),
            // The owner's business at a glance, all stores together (multi-store plan, Phase 5).
            'counters' => $isEmployee ? null : app(BusinessOverviewService::class)->profileCounters($profileUser),
            // Prepared here, not in the template: D11 keeps computation out of Blade entirely.
            'is_demo' => getEnvMode() === 'demo',
            'full_name' => trim($profileUser->f_name.' '.$profileUser->l_name),
            'role_name' => $isEmployee
                ? ($profileUser->role?->name ?? translate('messages.Employee'))
                : translate('Store owner'),
            'placeholder_image' => asset('public/assets/admin/img/160x160/img1.jpg'),
            'password_rules' => [
                'length' => translate('Minimum characters').': 8',
                'lower' => translate('Lowercase letter'),
                'upper' => translate('Uppercase letter'),
                'number' => translate('Number'),
                'symbol' => translate('Symbol'),
            ],
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->isOwner()
            ? $this->vendorService->updateProfile($request->account(), $request->payload())
            : $this->vendorEmployeeService->updateProfile($request->account(), $request->payload());

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function updatePassword(ProfilePasswordUpdateRequest $request): RedirectResponse
    {
        $password = (string) $request->input('password');

        $request->isOwner()
            ? $this->vendorService->setPassword($request->account(), $password)
            : $this->vendorEmployeeService->setPassword($request->account(), $password);

        Toastr::success(translate('Updated successfully'));

        return back();
    }
}
