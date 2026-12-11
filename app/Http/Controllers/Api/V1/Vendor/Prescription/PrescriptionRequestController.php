<?php

namespace App\Http\Controllers\Api\V1\Vendor\Prescription;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Prescription\PrescriptionOfferRequest;
use App\Models\PrescriptionRequest;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Prescription\PrescriptionRequestService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrescriptionRequestController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly PrescriptionRequestService $prescriptionRequestService,
        private readonly PrescriptionOfferService $prescriptionOfferService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->notPharmacy($request)) {
            return $denied;
        }

        $store = $this->vendorStore($request);
        $requests = $this->prescriptionRequestService->getStoreList($store, $request->only(['search', 'status', 'order_type', 'from', 'to']), $this->pageParams($request));

        return $this->responseFormatter(config('response.default_200'), [
            'data' => $requests->getCollection()->map(fn (PrescriptionRequest $prescriptionRequest) => $this->prescriptionRequestService->storeRow($prescriptionRequest, $store))->all(),
            'pagination' => $this->paginateFormatter($requests),
        ]);
    }

    public function show(Request $request, mixed $id): JsonResponse
    {
        if ($denied = $this->notPharmacy($request)) {
            return $denied;
        }

        $store = $this->vendorStore($request);

        if (! $prescriptionRequest = $this->prescriptionRequestService->findForStore($store, $id)) {
            return $this->notFound();
        }

        return $this->responseFormatter(config('response.default_200'), $this->prescriptionRequestService->storeDetail($prescriptionRequest, $store));
    }

    public function medicines(Request $request, mixed $id): JsonResponse
    {
        if ($denied = $this->notPharmacy($request)) {
            return $denied;
        }

        $store = $this->vendorStore($request);

        if (! $this->prescriptionRequestService->findForStore($store, $id)) {
            return $this->notFound();
        }

        return $this->responseFormatter(config('response.default_200'), $this->prescriptionOfferService->searchMedicines(
            $store, $request->input('search'), is_numeric($request->input('for_item_id')) ? (int) $request->input('for_item_id') : null,
        ));
    }

    public function submitOffer(PrescriptionOfferRequest $request, mixed $id): JsonResponse
    {
        if ($denied = $this->notPharmacy($request)) {
            return $denied;
        }

        $store = $this->vendorStore($request);

        if (! $prescriptionRequest = $this->prescriptionRequestService->findForStore($store, $id)) {
            return $this->notFound();
        }

        if ($reason = $this->prescriptionRequestService->offerBlockedReason($prescriptionRequest, $store)) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), $reason, 'prescription_request');
        }

        if (! $this->prescriptionOfferService->submit($prescriptionRequest, $store, $request->available(), $request->unavailable())) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), $this->prescriptionRequestService->offerBlockedReason($this->prescriptionRequestService->findForStore($store, $id) ?? $prescriptionRequest, $store) ?? translate('messages.This request can no longer take an offer'), 'prescription_request');
        }

        return $this->responseFormatter(array_merge(config('response.default_store_201'), [
            'message' => translate('messages.Offer sent to the customer'),
        ]));
    }

    private function notPharmacy(Request $request): ?JsonResponse
    {
        return $this->vendorStore($request)?->module_type === 'pharmacy'
            ? null
            : $this->errorResponse(config('response.forbidden_403'), translate('messages.Prescription requests are only for pharmacy stores'), 'pharmacy-only');
    }

    private function notFound(): JsonResponse
    {
        return $this->errorResponse(config('response.default_404'), translate('messages.Prescription request not found'), 'prescription_request');
    }
}
