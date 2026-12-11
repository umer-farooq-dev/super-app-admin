<?php

namespace App\Http\Controllers\Api\V1\Vendor\Report;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Middleware\VendorApiPermission;
use App\Http\Requests\Vendor\Report\TaxReportRequest;
use App\Http\Resources\Vendor\Report\TaxOrderResource;
use App\Services\Order\OrderService;
use App\Traits\Api\ApiRequestContextTrait;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Modules\Rental\Http\Controllers\Api\V1\Vendor\Report\TaxReportController as RentalTaxReportController;
use Modules\Service\Http\Controllers\Api\V1\Vendor\Report\TaxReportController as ServiceTaxReportController;

class TaxReportController extends BaseApiController
{
    use ApiRequestContextTrait;

    private const DATE_FORMAT = 'm/d/Y';

    public function __construct(private readonly OrderService $orderService) {}

    /** The panel's VAT report, tab for tab, as the earning report does. */
    public function index(TaxReportRequest $request): JsonResponse
    {
        $scope = $this->reportScope($request);

        if (! $scope) {
            return $this->reportTabRefused();
        }

        if ($scope['tab'] === 'rental') {
            // Through the employee permission check its own route runs: app()->call() skips route middleware.
            return app(VendorApiPermission::class)->handle($request, fn () => app()->call([app(RentalTaxReportController::class), 'index']), 'report');
        }

        if ($scope['tab'] === 'service') {
            return app()->call([app(ServiceTaxReportController::class), 'index']);
        }

        $filters = $this->taxFilters($request) + ['store_id' => $scope['store_ids']];
        $orders = $this->orderService->getStoreTaxOrderList($filters, $this->pageParams($request));

        return $this->responseFormatter(config('response.default_200'), array_merge(
            $this->orderService->storeTaxSummary($filters),
            [
                'tax_summary' => $this->orderService->storeTaxBreakdown($filters),
                'data' => TaxOrderResource::collection($orders),
                'pagination' => $this->paginateFormatter($orders),
            ]
        ));
    }

    private function taxFilters(TaxReportRequest $request): array
    {
        return $request->filters() + [
            'start_date' => Carbon::createFromFormat(self::DATE_FORMAT, trim($request->input('from')))->startOfDay(),
            'end_date' => Carbon::createFromFormat(self::DATE_FORMAT, trim($request->input('to')))->endOfDay(),
        ];
    }
}
