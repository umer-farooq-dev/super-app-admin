<?php

namespace App\Http\Controllers\Vendor\Prescription;

use App\Exports\ListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Vendor\Prescription\PrescriptionOfferRequest;
use App\Models\PrescriptionRequest;
use App\Models\Store;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Prescription\PrescriptionRequestService;
use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PrescriptionRequestController extends BaseController
{
    private const FILTERS = ['search', 'status', 'order_type', 'from', 'to'];

    public function __construct(
        private readonly PrescriptionRequestService $prescriptionRequestService,
        private readonly PrescriptionOfferService $prescriptionOfferService,
    ) {
    }

    public function index(?Request $request): View
    {
        $store = $this->pharmacyStore();
        $requests = $this->prescriptionRequestService->getStoreList(
            store: $store,
            filters: $request->only(self::FILTERS),
            paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
        )->withQueryString();

        return view('vendor-views.prescription-request.list', [
            'requests' => $requests,
            'rows' => $requests->getCollection()->map(fn (PrescriptionRequest $prescriptionRequest) => $this->prescriptionRequestService->storeRow($prescriptionRequest, $store))->all(),
            'filters' => $request->only(self::FILTERS),
            'filterCount' => $this->prescriptionRequestService->filterCount($request->only(self::FILTERS)),
        ]);
    }

    public function view(mixed $id): View
    {
        $store = $this->pharmacyStore();
        $prescriptionRequest = $this->prescriptionRequestService->findForStore($store, $id);

        abort_unless($prescriptionRequest, 404);

        return view('vendor-views.prescription-request.view', [
            'detail' => $this->prescriptionRequestService->storeDetail($prescriptionRequest, $store),
        ]);
    }

    public function medicines(Request $request, mixed $id): JsonResponse
    {
        $store = $this->pharmacyStore();

        abort_unless($this->prescriptionRequestService->findForStore($store, $id), 404);

        return response()->json($this->prescriptionOfferService->searchMedicines(
            $store, $request->input('search'), is_numeric($request->input('for_item_id')) ? (int) $request->input('for_item_id') : null,
        ));
    }

    public function submit(PrescriptionOfferRequest $request, mixed $id): JsonResponse
    {
        $store = $this->pharmacyStore();
        $prescriptionRequest = $this->prescriptionRequestService->findForStore($store, $id);

        abort_unless($prescriptionRequest, 404);

        if ($reason = $this->prescriptionRequestService->offerBlockedReason($prescriptionRequest, $store)) {
            return response()->json(['message' => $reason], 422);
        }

        if (! $this->prescriptionOfferService->submit($prescriptionRequest, $store, $request->available(), $request->unavailable())) {
            return response()->json(['message' => $this->prescriptionRequestService->offerBlockedReason($this->prescriptionRequestService->findForStore($store, $id) ?? $prescriptionRequest, $store) ?? translate('messages.This request can no longer take an offer')], 422);
        }

        Toastr::success(translate('messages.Offer sent to the customer'));

        return response()->json(['redirect' => route('vendor.prescription-request.view', [$prescriptionRequest->id])]);
    }

    public function export(Request $request, string $type): BinaryFileResponse
    {
        $store = $this->pharmacyStore();
        $data = [
            'title' => translate('Prescription Requests'),
            'info' => array_merge([translate('messages.Store') => $store->name], $this->prescriptionRequestService->exportFilterInfo($request->only(self::FILTERS))),
            'data' => $this->prescriptionRequestService->getStoreExportRows($store, $request->only(self::FILTERS)),
            'search' => $request->input('search'),
            'text_columns' => [translate('messages.Phone')],
        ];

        return Excel::download(new ListExport($data), $type === 'csv' ? 'PrescriptionRequests.csv' : 'PrescriptionRequests.xlsx');
    }

    private function pharmacyStore(): Store
    {
        $store = StoreContext::store();

        abort_unless($store?->module_type === 'pharmacy', 403, translate('messages.Prescription requests are only for pharmacy stores'));
        // The sidebar hides these pages while the store or the platform takes no prescription
        // orders (VendorNav 'prescription_order'); a bookmark must not reopen them either.
        abort_unless($store->prescription_order && app(BusinessSettingService::class)->value('prescription_order_status'), 403, translate('messages.Prescription orders are turned off for this store'));

        return $store;
    }
}
