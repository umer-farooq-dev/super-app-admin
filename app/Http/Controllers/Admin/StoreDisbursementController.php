<?php

namespace App\Http\Controllers\Admin;

use App\Services\System\BusinessSettingService;
use App\Services\System\PdfService;
use App\Support\Storage\FileStorage;
use App\Exports\DisbursementExport;
use App\Http\Controllers\Controller;
use App\Services\Payment\DisbursementBatchService;
use App\Services\Payment\DisbursementDetailService;
use App\Services\Store\StoreService;
use App\Models\BusinessSetting;
use App\Models\Store;
use App\Models\Disbursement;
use App\Models\DisbursementDetails;
use App\Models\StoreWallet;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\WithdrawRequest;
use App\Support\DisbursementStatusMessage;

class StoreDisbursementController extends Controller
{
    public function list(Request $request)
    {
        $status = $request->status ?? 'all';
        $key = $request->filled('search') ? explode(' ', $request['search']) : null;

        $disbursements = app(DisbursementBatchService::class)->batchList('store', $status, $key)
            ->appends($request->except('page'));

        return view('admin-views.store-disbursement.index', [
            'disbursements' => $disbursements,
            'status' => $status,
            'batch_summary' => $this->batchSummary(),
            'payout_summary' => $this->payoutSummary(),
        ]);
    }

    /**
     * Batch counts per status, for the tab counters. One grouped query rather
     * than a count() per tab.
     */
    private function batchSummary()
    {
        return app(DisbursementBatchService::class)->batchSummary('store');
    }

    /**
     * Money is summed per payout, not per batch: a partially completed batch
     * has part of its `total_amount` already paid, so that column cannot
     * answer "how much is still owed".
     *
     * Pass a batch id for one run's breakdown, or nothing for the ledger.
     */
    private function payoutSummary($disbursement_id = null)
    {
        return app(DisbursementBatchService::class)->payoutSummary('store', $disbursement_id);
    }

    public function view(Request $request,$id)
    {
        $key = explode(' ', $request['search'] ?? '');
        $store_id = $request->query('store_id', 'all');
        $payment_method_id = $request->query('payment_method_id', 'all');
        $disbursement = app(DisbursementBatchService::class)->findBatchOrFail('store', $id);
        $store = is_numeric($store_id) ? app(StoreService::class)->adminFindWithStorageOrFail($store_id) : null;
        $module_id = $request->query('module_id', 'all');


        $disbursements = $this->detailQuery($request, $id, $store)
            ->with('vendor.stores:id,vendor_id,name,module_id', 'vendor.stores.module:id,module_name', 'withdraw_method');
        $vendor_ids = json_encode($disbursements->pluck('vendor_id')->toArray());
        $disbursement_stores = $disbursements->paginate(config('default_pagination'))
            ->appends($request->except('page'));
        $payout_summary = $this->payoutSummary($id);

        return view('admin-views.store-disbursement.view', compact('disbursement','disbursement_stores','vendor_ids','store_id','payment_method_id','store','payout_summary'));
    }
    public function export(Request $request,$id, $type = 'excel')
    {
        $key = explode(' ', $request['search'] ?? '');
        $store_id = $request->query('store_id', 'all');
        $payment_method_id = $request->query('payment_method_id', 'all');
        $disbursement = app(DisbursementBatchService::class)->findBatchOrFail('store', $id);
        $store = is_numeric($store_id) ? app(StoreService::class)->adminFindOrFail($store_id) : null;
        $disbursements = $this->detailQuery($request, $id, $store)->with(['vendor.stores:id,vendor_id,name', 'withdraw_method'])->get();
        $data=[
            'type'=>'store',
            'disbursement' =>$disbursement,
            'disbursements' =>$disbursements,
        ];
        if($type == 'pdf'){
            $logoFullUrl = FileStorage::fullUrl(
                'business',
                app(BusinessSettingService::class)->value('logo', false),
                app(BusinessSettingService::class)->findStorageDisk('logo')
            );
            $mpdf_view = View::make('admin-views.store-disbursement.pdf', compact('disbursement', 'disbursements', 'logoFullUrl'));
            app(PdfService::class)->download($mpdf_view, 'Disbursement', $id);

            // mPDF's 'D' output writes the file and returns rather than exiting, so without this
            // the xlsx below was appended to the PDF the browser had already started saving (D-99).
            return response()->noContent();
        }elseif($type == 'csv'){
            return Excel::download(new DisbursementExport($data), 'Disbursement.csv');
        }
        return Excel::download(new DisbursementExport($data), 'Disbursement.xlsx');
    }

    public function status(Request $request)
    {
        try {
            app(DisbursementBatchService::class)->updateStoreStatuses($request);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => DisbursementStatusMessage::for($request->status)
        ]);
    }

    public function statusById($id, $status)
    {
        try {
            app(DisbursementBatchService::class)->updateStoreStatus($id, $status);
            Toastr::success(DisbursementStatusMessage::for($status));
            return back();
        } catch (\Throwable $e) {
            Toastr::error($e->getMessage());
            return back();
        }
    }

    /**
     * One payout per vendor, to the vendor's default method, for the balance of all their stores
     * (multi-store plan, decision #17). It used to loop over stores and lean on every store of a
     * vendor sharing one in-memory wallet so the balance was not paid twice; each wallet is now
     * read under a row lock instead.
     */
    public function generate_disbursement()
    {
        $vendors = app(DisbursementBatchService::class)->payableStoreVendors();
        $minimum_amount = app(BusinessSettingService::class)->value('store_disbursement_min_amount', false);

        return app(DisbursementBatchService::class)->generateStoreBatch($vendors, $minimum_amount);
    }

    /**
     * Lines of one store disbursement, filtered as the detail screen and its export are. Lines are
     * the vendor's; a store filter means "the vendor who owns this store".
     */
    private function detailQuery(Request $request, $id, ?Store $store)
    {
        $key = explode(' ', $request['search'] ?? '');
        $module_id = $request->query('module_id', 'all');
        $payment_method_id = $request->query('payment_method_id', 'all');

        return app(DisbursementDetailService::class)->storePayoutQuery($id, $request['search'], $key, $store, $module_id, $payment_method_id);
    }

    public function check_status($id) {
        return app(DisbursementBatchService::class)->syncBatchStatus($id);
    }
}
