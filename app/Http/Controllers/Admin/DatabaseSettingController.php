<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\System\DatabaseMaintenanceService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DatabaseSettingController extends Controller
{
    public function __construct(
        protected DatabaseMaintenanceService $databaseMaintenanceService,
    ) {
    }

    public function db_index(): View
    {
        return view('admin-views.business-settings.db-index',
            $this->databaseMaintenanceService->tableCounts());
    }

    public function clean_db(Request $request): RedirectResponse
    {
        if (getEnvMode() == 'demo') {
            Toastr::info(translate('messages.Update option is disable for demo'));

            return back();
        }

        $result = $this->databaseMaintenanceService->clean($request->tables);

        match ($result['type']) {
            'success' => Toastr::success($result['message']),
            default => Toastr::error($result['message']),
        };

        return back();
    }
}
