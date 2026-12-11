<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Vendor\Report;

use App\Http\Controllers\Api\BaseApiController;
use App\Traits\Api\ApiRequestContextTrait;
use App\Traits\Report\ReportGeneratorTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Rental\Http\Resources\Vendor\Report\EarningReportResource;
use Modules\Rental\Services\Report\ProviderEarningStatisticsService;
use Modules\Rental\Services\Report\ProviderReportService;

class EarningReportController extends BaseApiController
{
    use ApiRequestContextTrait, ReportGeneratorTrait;

    public function __construct(
        private readonly ProviderReportService $providerReportService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        if (! $this->reportProviderIds($request, 'rental')) {
            return $this->reportTabRefused();
        }

        $report = $this->providerReportService->earningReport(
            $this->reportFilters($request),
            $this->pageParams($request)
        );

        return $this->responseFormatter(config('response.default_200'), new EarningReportResource($report));
    }

    /** Dashboard earnings: today / week / month and a monthly chart split by rental option; with `month`, that month day by day too. */
    public function statistics(Request $request): JsonResponse
    {
        $request->validate(['year' => 'nullable|integer|min:2000|max:2100', 'month' => 'nullable|integer|between:1,12']);

        return $this->responseFormatter(
            config('response.default_200'),
            app(ProviderEarningStatisticsService::class)->forProvider(
                $this->vendorStoreId($request),
                (int) $request->query('year', now()->year),
                $request->filled('month') ? (int) $request->query('month') : null
            )
        );
    }

    private function reportFilters(Request $request): array
    {
        [$filter, $from, $to] = $this->resolveDateFilter($request);

        return [
            // The storeId header's provider, else -- the Business level -- every one of the vendor's.
            'provider_id' => $this->reportProviderIds($request, 'rental'),
            'filter' => $filter,
            'from' => $from,
            'to' => $to,
            'module_id' => $request->query('module_id', 'all'),
            'type' => $request->query('type', 'earning'),
            'search' => $request->query('search'),
        ];
    }
}
