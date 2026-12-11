<?php

namespace App\Http\Controllers\Api\V1\Vendor\Report;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Report\DateRangeRequest;
use App\Http\Resources\Vendor\Report\ExpenseResource;
use App\Services\Order\ExpenseService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;

class ExpenseReportController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(private readonly ExpenseService $expenseService) {}

    /** One query for every tab, as in the panel: the expense rows of the tab's stores. */
    public function index(DateRangeRequest $request): JsonResponse
    {
        $scope = $this->reportScope($request);

        if (! $scope) {
            return $this->reportTabRefused();
        }

        $expenses = $this->expenseService->getStoreList(
            filters: $request->filters() + ['store_id' => $scope['store_ids']],
            paginate: $this->pageParams($request),
        );

        return $this->responseFormatter(config('response.default_200'), [
            'data' => ExpenseResource::collection($expenses),
            'pagination' => $this->paginateFormatter($expenses),
        ]);
    }
}
