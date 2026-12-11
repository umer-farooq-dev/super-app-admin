<?php

namespace App\Http\Controllers\Api\V1\Customer\Item;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Customer\Item\PharmacyRestockStoreRequest;
use App\Services\Item\PharmacyRestockRequestService;
use App\Services\System\BusinessSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PharmacyRestockController extends BaseApiController
{
    public function __construct(
        private readonly PharmacyRestockRequestService $restockRequestService,
        private readonly BusinessSettingService $businessSettingService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), $this->restockRequestService->listFor($request->user()->id));
    }

    public function store(PharmacyRestockStoreRequest $request): JsonResponse
    {
        $module = config('module.current_module_data');

        if (! $this->businessSettingService->value('pharmacy_restock_notification_status', false)) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Re stock notification is turned off'), 'pharmacy_restock_notification_status');
        }

        if (($module['module_type'] ?? null) !== 'pharmacy') {
            return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.Re stock notification is only for the pharmacy module'), 'moduleId');
        }

        $userId = $request->user()->id;
        $storeId = (int) $request->input('store_id');
        $itemId = (int) $request->input('item_id');
        $listing = $this->restockRequestService->findListing($storeId, $itemId, (int) $module['id']);

        if (! $listing) {
            return $this->errorResponse(config('response.default_404'), translate('messages.This store does not sell this item'), 'item_id');
        }

        if ($listing->stock > 0) {
            return $this->errorResponse(config('response.unprocessable_entity_422'), translate('messages.This item is already in stock'), 'item_id');
        }

        if ($this->restockRequestService->exists($userId, $storeId, $itemId)) {
            return $this->errorResponse(config('response.already_exists_409'), translate('messages.You will already be notified when this item is back in stock'), 'item_id');
        }

        $this->restockRequestService->create($userId, $storeId, $itemId);

        return $this->responseFormatter(config('response.default_store_201'), [
            'message' => translate('messages.You will be notified when this item is back in stock'),
        ]);
    }
}
