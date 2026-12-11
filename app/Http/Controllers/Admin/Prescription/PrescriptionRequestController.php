<?php

namespace App\Http\Controllers\Admin\Prescription;

use App\Exports\ListExport;
use App\Http\Controllers\BaseController;
use App\Models\PrescriptionRequest;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Prescription\PrescriptionRequestService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\Zone\ZoneService;

class PrescriptionRequestController extends BaseController
{
    private const FILTERS = ['search', 'status', 'order_type', 'zone_id', 'from', 'to'];

    public function __construct(
        private readonly PrescriptionRequestService $prescriptionRequestService,
        private readonly PrescriptionOfferService $prescriptionOfferService,
    ) {
    }

    public function index(?Request $request): View
    {
        $filters = $request->only(self::FILTERS);

        return view('admin-views.prescription-request.list', [
            'requests' => $this->prescriptionRequestService->getAdminList(
                moduleId: $this->moduleId(),
                adminZoneId: $this->adminZoneId(),
                filters: $filters,
                paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            )->withQueryString(),
            'filters' => $filters,
            'filterCount' => $this->prescriptionRequestService->filterCount($filters),
            'zones' => $this->adminZoneId() ? [] : app(ZoneService::class)->getDropdown(),
        ]);
    }

    public function show(mixed $id): JsonResponse
    {
        $prescriptionRequest = $this->findOrFail($id);

        return response()->json([
            'view' => view('admin-views.prescription-request.partials._request-offcanvas', [
                'prescriptionRequest' => $prescriptionRequest,
                'offers' => $prescriptionRequest->offers->map(fn ($offer) => $this->prescriptionOfferService->offerSummary($offer, $prescriptionRequest))->all(),
                'assignableStores' => $prescriptionRequest->status === PrescriptionRequest::STATUS_PENDING && $prescriptionRequest->offers->isEmpty()
                    ? $this->prescriptionRequestService->eligibleStores($prescriptionRequest)->orderBy('name')->get(['id', 'name', 'phone', 'email'])
                    : collect(),
            ])->render(),
        ]);
    }

    public function offer(mixed $id, mixed $offer_id): JsonResponse
    {
        $prescriptionRequest = $this->findOrFail($id);
        $offer = $prescriptionRequest->offers->firstWhere('id', (int) $offer_id);

        abort_unless($offer, 404);

        return response()->json([
            'view' => view('admin-views.prescription-request.partials._offer-offcanvas', [
                'store' => $offer->store,
                'offer' => $this->prescriptionOfferService->offerDetails($offer, $prescriptionRequest),
            ])->render(),
        ]);
    }

    public function assign(Request $request, mixed $id): RedirectResponse
    {
        $prescriptionRequest = $this->findOrFail($id);

        if ($error = $this->prescriptionRequestService->assign($prescriptionRequest, (int) $request->input('store_id'))) {
            Toastr::error($error);

            return back();
        }

        Toastr::success(translate('messages.Prescription request assigned to the store'));

        return back();
    }

    public function export(Request $request, string $type): BinaryFileResponse
    {
        $data = [
            'title' => translate('Prescription Requests'),
            'info' => $this->prescriptionRequestService->exportFilterInfo($request->only(self::FILTERS), withZone: ! $this->adminZoneId()),
            'data' => $this->prescriptionRequestService->getAdminExportRows($this->moduleId(), $this->adminZoneId(), $request->only(self::FILTERS)),
            'search' => $request->input('search'),
            'text_columns' => [translate('messages.Phone')],
        ];

        return Excel::download(new ListExport($data), $type === 'csv' ? 'PrescriptionRequests.csv' : 'PrescriptionRequests.xlsx');
    }

    private function findOrFail(mixed $id): PrescriptionRequest
    {
        $prescriptionRequest = $this->prescriptionRequestService->findForAdmin($this->moduleId(), $this->adminZoneId(), $id);

        abort_unless($prescriptionRequest, 404);

        return $prescriptionRequest;
    }

    private function adminZoneId(): ?int
    {
        return auth('admin')->user()?->zone_id ?: null;
    }

    private function moduleId(): int
    {
        abort_unless(Config::get('module.current_module_type') === 'pharmacy', 404, translate('messages.This page is only available in the pharmacy module'));

        return (int) Config::get('module.current_module_id');
    }
}
