<?php

namespace App\Http\Controllers\Admin\Erp;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ErpApiTokenStoreRequest;
use App\Http\Requests\Admin\ErpApiTokenWebhookRequest;
use App\Models\ErpApiToken;
use App\Services\Admin\AdminService;
use App\Services\System\ErpApiTokenService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ERP integration tokens (doc section 61).
 *
 * The permission gate asks `AdminService::canManageModule()`. Section 61 argued for keeping the
 * CentralLogics call here instead, on the grounds that the admin side had no wrapper for it. That
 * was wrong: the vendor twin had already settled it with `VendorEmployeeService::canManageModule()`,
 * a wrapper of exactly this shape, which I had not looked for before deciding (doc section 62).
 */
class ErpIntegrationController extends Controller
{
    public function __construct(
        protected ErpApiTokenService $erpApiTokenService,
    ) {
    }

    public function index(Request $request): View|RedirectResponse
    {
        if (! app(AdminService::class)->canManageModule('settings')) {
            Toastr::error(translate('Access denied'));

            return back();
        }

        return view('admin-views.business-settings.erp-integration', [
            'tokens' => $this->erpApiTokenService->getAdminList($request->input('search')),
        ]);
    }

    public function store(ErpApiTokenStoreRequest $request): RedirectResponse
    {
        $credentials = $this->erpApiTokenService->create($request->name, $request->webhook_url);

        Toastr::success(translate('messages.token_generated_successfully'));

        // The plaintext secret exists only on this response -- the row keeps a hash of it.
        return back()->with('new_credentials', $credentials);
    }

    public function updateWebhook(ErpApiTokenWebhookRequest $request, ErpApiToken $token): RedirectResponse
    {
        $this->erpApiTokenService->updateWebhook($token, $request->webhook_url);

        Toastr::success(translate('messages.webhook_url_updated'));

        return back();
    }

    public function revoke(ErpApiToken $token): RedirectResponse
    {
        $this->erpApiTokenService->revoke($token);

        Toastr::success(translate('messages.token_revoked_successfully'));

        return back();
    }

    public function destroy(ErpApiToken $token): RedirectResponse
    {
        $this->erpApiTokenService->delete($token);

        Toastr::success(translate('Deleted successfully'));

        return back();
    }
}
