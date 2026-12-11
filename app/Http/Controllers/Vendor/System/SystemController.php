<?php

namespace App\Http\Controllers\Vendor\System;

use App\Services\Vendor\PanelStoreService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\Vendor\VendorManagementService;
use App\Services\Order\OrderService;

class SystemController extends Controller
{
    public function dashboard()
    {
        $withdraw_req=app(VendorManagementService::class)->withdrawRequestsPageOfVendor(StoreContext::vendorId());
        return view('vendor-views.dashboard', compact('withdraw_req'));
    }

    public function restaurant_data()
    {
        $new_order = app(OrderService::class)->uncheckedOrderCountOfStore(app(PanelStoreService::class)->storeId());
        return response()->json([
            'success' => 1,
            'data' => ['new_order' => $new_order]
        ]);
    }
}
