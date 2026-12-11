<?php

namespace App\Http\Controllers\Api\V1\Customer\Prescription;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Customer\Prescription\PrescriptionRequestStoreRequest;
use App\Models\DeliveryRule;
use App\Models\PrescriptionRequest;
use App\Services\Prescription\PrescriptionOfferService;
use App\Services\Prescription\PrescriptionRequestService;
use App\Services\System\BusinessSettingService;
use App\Services\Zone\DeliveryRuleService;
use App\Services\Zone\ZoneService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PrescriptionRequestController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly PrescriptionRequestService $prescriptionRequestService,
        private readonly PrescriptionOfferService $prescriptionOfferService,
        private readonly ZoneService $zoneService,
        private readonly DeliveryRuleService $deliveryRuleService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $requests = $this->prescriptionRequestService->getCustomerList($request->user()->id, $this->pageParams($request));

        return $this->responseFormatter(config('response.default_200'), [
            'data' => $requests->getCollection()->map(fn (PrescriptionRequest $prescriptionRequest) => $this->requestRow($prescriptionRequest, $this->distances($request)))->all(),
            'pagination' => $this->paginateFormatter($requests),
        ]);
    }

    public function store(PrescriptionRequestStoreRequest $request): JsonResponse
    {
        $module = config('module.current_module_data');

        if (! app(BusinessSettingService::class)->value('prescription_order_status', false)) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Prescription requests are turned off'), 'prescription_order_status');
        }

        if (($module['module_type'] ?? null) !== 'pharmacy') {
            return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.Prescription requests are only for the pharmacy module'), 'moduleId');
        }

        $payload = $request->payload();
        $headerZoneIds = $this->zoneIds($request);
        $zoneId = $payload['order_type'] === 'delivery'
            ? $this->zoneService->findSmallestContainingInZones(null, $payload['latitude'], $payload['longitude'], 'pharmacy')?->id
            : (collect($headerZoneIds)->first(fn ($headerZoneId) => is_numeric($headerZoneId) && $this->prescriptionRequestService->hasEligibleStores((int) $module['id'], (int) $headerZoneId, 'take_away')) ?? ($headerZoneIds[0] ?? null));

        if (! $zoneId) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), $payload['order_type'] === 'delivery'
                ? translate('messages.Your delivery address is outside the pharmacy service area')
                : translate('messages.zoneId header is required for a take away request'), $payload['order_type'] === 'delivery' ? 'latitude' : 'zoneId');
        }

        if ($payload['order_type'] === 'delivery') {
            $coverage = $this->deliveryRuleService->coverageForZone((int) $zoneId, (int) $module['id']);
            $key = match ($coverage['type']) {
                DeliveryRule::METHOD_AREA => 'area_id',
                DeliveryRule::METHOD_ZIP => 'zip_code_id',
                default => null,
            };
            $picked = $key ? collect($coverage['coverage'])->firstWhere('id', (int) ($payload['address'][$key] ?? 0)) : null;

            if ($key && ! $picked && filled($payload['address'][$key] ?? null)) {
                return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.Select your area or zip code'), $key);
            }

            $payload['address'] = array_merge($payload['address'], [
                'area_id' => $key === 'area_id' ? ($picked['id'] ?? null) : null,
                'zip_code_id' => $key === 'zip_code_id' ? ($picked['id'] ?? null) : null,
                'area_name' => $picked['name'] ?? null,
            ]);
        }

        if (! $this->prescriptionRequestService->hasEligibleStores((int) $module['id'], (int) $zoneId, $payload['order_type'])) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.No pharmacy in your area accepts prescription requests right now'), 'zoneId');
        }

        $prescriptionRequest = $this->prescriptionRequestService->create($request->user()->id, (int) $module['id'], (int) $zoneId, $payload);

        return $this->responseFormatter(array_merge(config('response.default_store_201'), [
            'message' => translate('messages.Prescription request sent to the pharmacies near you'),
        ]), $this->requestRow($prescriptionRequest->load(['offers.store.storage', 'offers.store.store_sub', 'offers.store.discount', 'offers.lines'])));
    }

    public function offer(Request $request, mixed $id, mixed $offer_id): JsonResponse
    {
        $prescriptionRequest = $this->prescriptionRequestService->findForCustomer($request->user()->id, $id);
        $offer = $prescriptionRequest?->offers->firstWhere('id', (int) $offer_id);

        if (! $offer) {
            return $this->notFound();
        }

        $distance = is_numeric($request->query('distance')) ? max(0.0, (float) $request->query('distance')) : null;

        return $this->responseFormatter(config('response.default_200'), array_merge($this->prescriptionOfferService->offerDetails($offer, $prescriptionRequest, $distance), [
            'order_type' => $prescriptionRequest->order_type,
            'images' => $prescriptionRequest->imageUrls(),
            'instructions' => $prescriptionRequest->instructions,
            'address' => $prescriptionRequest->address ?: (object) [],
            'latitude' => $prescriptionRequest->latitude,
            'longitude' => $prescriptionRequest->longitude,
        ]));
    }

    public function cancel(Request $request, mixed $id): JsonResponse
    {
        if (! $prescriptionRequest = $this->prescriptionRequestService->findForCustomer($request->user()->id, $id)) {
            return $this->notFound();
        }

        if ($prescriptionRequest->status === PrescriptionRequest::STATUS_CANCELLED) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.This prescription request is already cancelled'), 'prescription_request');
        }

        $this->prescriptionRequestService->cancel($prescriptionRequest);

        return $this->responseFormatter(array_merge(config('response.default_update_200'), [
            'message' => translate('messages.Prescription request cancelled'),
        ]));
    }

    private function requestRow(PrescriptionRequest $prescriptionRequest, array $distances = []): array
    {
        return [
            'id' => $prescriptionRequest->id,
            'status' => $prescriptionRequest->status,
            'order_type' => $prescriptionRequest->order_type,
            'images' => $prescriptionRequest->imageUrls(),
            'instructions' => $prescriptionRequest->instructions,
            'address' => $prescriptionRequest->address,
            'latitude' => $prescriptionRequest->latitude,
            'longitude' => $prescriptionRequest->longitude,
            'created_at' => $prescriptionRequest->created_at?->toDateTimeString(),
            'offers' => $prescriptionRequest->offers
                ->map(fn ($offer) => $this->prescriptionOfferService->offerSummary($offer, $prescriptionRequest, $distances[$offer->store_id] ?? null))
                ->values()
                ->all(),
        ];
    }

    private function distances(Request $request): array
    {
        $distances = $request->query('distances');
        $distances = is_string($distances) ? json_decode($distances, true) : $distances;

        return collect(is_array($distances) ? $distances : [])
            ->filter(fn ($distance) => is_numeric($distance))
            ->mapWithKeys(fn ($distance, $storeId) => [(int) $storeId => max(0.0, (float) $distance)])
            ->all();
    }

    private function notFound(): JsonResponse
    {
        return $this->errorResponse(config('response.default_404'), translate('messages.Prescription request not found'), 'prescription_request');
    }
}
