<?php

namespace App\Http\Controllers\Admin;

use App\Services\System\BusinessSettingService;
use App\Services\System\PdfService;
use App\Support\Storage\FileStorage;
use App\Exports\DisbursementExport;
use App\Http\Controllers\Controller;
use App\Services\Payment\DisbursementBatchService;
use App\Services\Payment\DisbursementDetailService;
use App\Services\DeliveryMan\DeliveryManService;
use App\Models\BusinessSetting;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\ProvideDMEarning;
use App\Support\DisbursementStatusMessage;

class DeliveryManDisbursementController extends Controller
{
    public function list(Request $request)
    {
        $status = $request->status ?? 'all';
        $key = $request->filled('search') ? explode(' ', $request['search']) : null;

        $disbursements = app(DisbursementBatchService::class)->batchList('delivery_man', $status, $key)
            ->appends($request->except('page'));

        return view('admin-views.dm-disbursement.index', [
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
        return app(DisbursementBatchService::class)->batchSummary('delivery_man');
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
        return app(DisbursementBatchService::class)->payoutSummary('delivery_man', $disbursement_id);
    }

    public function view(Request $request,$id)
    {
        $key = explode(' ', $request['search'] ?? '');
        $delivery_man_id = $request->query('delivery_man_id', 'all');
        $payment_method_id = $request->query('payment_method_id', 'all');
        $disbursement = app(DisbursementBatchService::class)->findBatchOrFail('delivery_man', $id);
        $disbursements = app(DisbursementDetailService::class)->deliveryManPayoutQuery(['delivery_man.storage', 'delivery_man.zone', 'withdraw_method'], $id, $request['search'], $key, $delivery_man_id, $payment_method_id);
        $dm_ids = json_encode($disbursements->pluck('delivery_man_id')->toArray());
        $disbursement_delivery_mans = $disbursements->paginate(config('default_pagination'))
            ->appends($request->except('page'));
        $delivery_men = app(DeliveryManService::class)->earningPickerOptions();
        $payout_summary = $this->payoutSummary($id);

        return view('admin-views.dm-disbursement.view', compact('disbursement','disbursement_delivery_mans','delivery_man_id','dm_ids','payment_method_id','delivery_men','payout_summary'));
    }
    public function export(Request $request,$id,$type='excel')
    {
        $key = explode(' ', $request['search'] ?? '');
        $delivery_man_id = $request->query('delivery_man_id', 'all');
        $payment_method_id = $request->query('payment_method_id', 'all');
        $disbursement = app(DisbursementBatchService::class)->findBatchOrFail('delivery_man', $id);
        $disbursements = app(DisbursementDetailService::class)->deliveryManPayoutQuery(['delivery_man','withdraw_method'], $id, $request['search'], $key, $delivery_man_id, $payment_method_id)
            ->get();
        $data=[
            'type'=>'dm',
            'disbursement' =>$disbursement,
            'disbursements' =>$disbursements,
        ];
        if($type == 'pdf'){
            $logoFullUrl = FileStorage::fullUrl(
                'business',
                app(BusinessSettingService::class)->value('logo', false),
                app(BusinessSettingService::class)->findStorageDisk('logo')
            );
            $mpdf_view = View::make('admin-views.dm-disbursement.pdf', compact('disbursement', 'disbursements', 'logoFullUrl'));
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
        $validator = Validator::make($request->all(), [
            'disbursement_id' => 'required',
            'delivery_man_ids' => 'required|array',
            'status' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()->first(),
            ]);
        }

        try {
            app(DisbursementBatchService::class)->updateDeliveryManStatuses($request);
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
            app(DisbursementBatchService::class)->updateDeliveryManStatus($id, $status);
            Toastr::success(DisbursementStatusMessage::for($status));
            return back();
        } catch (\Throwable $e) {
            Toastr::error($e->getMessage());
            return back();
        }
    }

    public function generate_disbursement()
    {
        $delivery_mans = app(DisbursementBatchService::class)->payableDeliveryMen();
        $minimum_amount = app(BusinessSettingService::class)->value('dm_disbursement_min_amount', false);

        return app(DisbursementBatchService::class)->generateDeliveryManBatch($delivery_mans, $minimum_amount);
    }

    public function check_status($id) {
        return app(DisbursementBatchService::class)->syncBatchStatus($id);
    }
}
