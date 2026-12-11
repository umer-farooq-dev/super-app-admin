<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use App\Traits\Report\ExportRowStreamTrait;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\DepositRequestExport;
use Modules\Rental\Services\Trip\TripDepositService;

/**
 * Trips → Deposit Request: the security deposits customers claimed (Figma 28932:5084). Tabs All /
 * Approved / Deduct & Approve; approval happens on the trip details page.
 */
class DepositRequestController extends Controller
{
    use ExportRowStreamTrait;

    public function __construct(private readonly TripDepositService $deposits)
    {
    }

    public function index(Request $request): Renderable
    {
        $filters = $this->filters($request);
        $requests = $this->deposits->requestQuery($filters)->paginate(config('default_pagination'))->withQueryString();
        $counts = $this->deposits->requestCounts();
        $selectedProviders = empty($filters['provider_ids']) ? collect()
            : $this->deposits->providerOptions($filters['provider_ids']);

        return view('rental::admin.trip.deposit-requests', compact('requests', 'counts', 'filters', 'selectedProviders'));
    }

    public function export(Request $request): mixed
    {
        $filters = $this->filters($request);
        $query = $this->deposits->requestQuery($filters);

        $data = [
            'data' => $this->streamExportRows($query),
            'data_count' => (clone $query)->count(),
            'search' => $filters['search'],
            'tab' => $filters['tab'],
        ];

        return Excel::download(new DepositRequestExport($data), 'Deposit requests.'.($request->input('type') === 'csv' ? 'csv' : 'xlsx'));
    }

    private function filters(Request $request): array
    {
        $scalar = fn (string $key): mixed => is_scalar($value = $request->input($key)) ? $value : null;

        return [
            'tab' => in_array($request->input('tab'), ['approved', 'deducted'], true) ? $request->input('tab') : 'all',
            'search' => $scalar('search'),
            'method' => $scalar('method'),
            'status' => $scalar('status'),
            'provider_ids' => array_values(array_filter((array) $request->input('provider_ids', []), 'is_numeric')),
            'from_date' => $scalar('from_date'),
            'to_date' => $scalar('to_date'),
        ];
    }
}
