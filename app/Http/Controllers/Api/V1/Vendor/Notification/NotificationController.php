<?php

namespace App\Http\Controllers\Api\V1\Vendor\Notification;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Resources\Common\System\NotificationResource;
use App\Services\System\NotificationService;
use App\Support\Vendor\StoreContext;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(private readonly NotificationService $notificationService) {}

    public function index(Request $request): JsonResponse
    {
        // With a storeId header the feed is that store's rows only; without one it is the
        // Business overview -- every store the actor can reach, plus the vendor-wide rows that
        // belong to no single store. `store_ids` rather than the owner alone so an employee
        // assigned to a subset is not shown a store they cannot open.
        $atStore = $request->hasHeader(StoreContext::HEADER);

        return $this->pagedResponse(
            $this->notificationService->getVendorFeed([
                'vendor_id' => $this->vendorId($request),
                'zone_id' => $this->vendorStore($request)?->zone_id,
                'store_id' => $atStore ? $this->vendorStoreId($request) : null,
                'store_ids' => $atStore ? [] : StoreContext::accessibleStoreIds(),
            ], $this->pageParams($request)),
            NotificationResource::class
        );
    }
}
