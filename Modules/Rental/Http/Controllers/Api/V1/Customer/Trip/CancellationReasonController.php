<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Customer\Trip;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Resources\Common\System\ReasonResource;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Rental\Entities\TripCancelReason;
use Modules\Rental\Services\Trip\TripCancelReasonService;

/**
 * The active trip cancellation reasons the customer app offers when a customer cancels a trip — the admin's list from
 * Business Settings → Rental Booking Setup. Same envelope as the order cancellation reasons.
 */
class CancellationReasonController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly TripCancelReasonService $reasons
    ) {}

    public function index(Request $request): JsonResponse
    {
        return $this->pagedResponse(
            $this->reasons->activeFor(TripCancelReason::CUSTOMER, $this->pageParams($request)),
            ReasonResource::class
        );
    }
}
