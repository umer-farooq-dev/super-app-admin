<?php

namespace App\Http\Controllers\Vendor\Report;

use App\Services\System\DateTimeFormatService;
use App\Services\System\CurrencyService;
use App\Exports\DisbursementVendorReportExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Report\DisbursementReportRequest;
use App\Services\Payment\DisbursementDetailService;
use App\Services\Payment\WithdrawalMethodService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The payouts the admin has sent this store, and what is still waiting.
 *
 * Split out of the old `Vendor/ReportController` alongside the expense report; see that file's
 * docblock and the refactor doc §6a D12 for why.
 */
class DisbursementReportController extends BaseController
{
    public function __construct(
        protected DisbursementDetailService $disbursementService,
        protected WithdrawalMethodService $withdrawalMethodService,
        protected CurrencyService $currencyService,
        protected DateTimeFormatService $dateTimeFormatService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        // See ExpenseReportController::index() — the interface forbids the type hint, the container
        // still validates (§5 D1).
        $filters = app(DisbursementReportRequest::class)->filters();

        $disbursements = $this->disbursementService->getStorePanelList($filters, [
            'per_page' => config('default_pagination'),
            'page' => $request?->input('page', 1),
        ]);
        $summary = $this->disbursementService->storePanelStatusSummary($filters);
        $namedFilter = $filters['filter'] ?: 'all_time';

        return view('vendor-views.report.disbursement-report', [
            'disbursements' => $disbursements,
            'payout_summary' => $summary,
            'withdrawal_methods' => $this->withdrawalMethodService->getActiveAll(),
            'filter' => $filters['filter'],
            'from' => $filters['from'],
            'to' => $filters['to'],
            'status' => $filters['status'],
            'payment_method_id' => $filters['payment_method_id'],
            'is_custom' => $namedFilter === 'custom',
            'is_filtered' => $filters['status'] !== 'all'
                || $filters['payment_method_id'] !== 'all'
                || $namedFilter !== 'all_time'
                || (bool) $filters['search'],
            'active_filter_count' => ($filters['status'] !== 'all' ? 1 : 0)
                + ($filters['payment_method_id'] !== 'all' ? 1 : 0)
                + ($namedFilter !== 'all_time' ? 1 : 0),
            'payout_total' => number_format((int) $summary->sum('payouts')),
            'payout_cards' => $this->payoutCards($summary),
            'display' => $this->disbursementDisplay($disbursements),
        ]);
    }

    /** `$type` comes from the URL, and anything other than `csv` means xlsx. */
    public function export(DisbursementReportRequest $request, string $type): BinaryFileResponse
    {
        $filters = $request->filters();
        $disbursements = $this->disbursementService->getStorePanelExportList($filters);

        $data = [
            'disbursements' => $disbursements,
            'search' => $filters['search'],
            'status' => $filters['status'],
            'filter' => $filters['filter'],
            'from' => $filters['from'],
            'to' => $filters['to'],
            'pending' => (float) $disbursements->where('status', 'pending')->sum('disbursement_amount'),
            'completed' => (float) $disbursements->where('status', 'completed')->sum('disbursement_amount'),
            'canceled' => (float) $disbursements->where('status', 'canceled')->sum('disbursement_amount'),
        ];

        return Excel::download(
            new DisbursementVendorReportExport($data),
            $type === 'csv' ? 'DisbursementReport.csv' : 'DisbursementReport.xlsx'
        );
    }

    /** The three status cards above the table, in the order the screen shows them. */
    private function payoutCards(mixed $summary): array
    {
        $cards = [
            ['label' => translate('messages.Awaiting release'), 'icon' => 'tio-time', 'tone' => 'amber', 'status' => 'pending'],
            ['label' => translate('messages.Received'), 'icon' => 'tio-checkmark-circle-outlined', 'tone' => 'green', 'status' => 'completed'],
            ['label' => translate('messages.Canceled'), 'icon' => 'tio-clear-circle-outlined', 'tone' => 'red', 'status' => 'canceled'],
        ];

        foreach ($cards as $index => $card) {
            $row = $summary[$card['status']] ?? null;
            $cards[$index]['amount'] = $this->currencyService->format((float) ($row?->amount ?? 0));
            $cards[$index]['payouts'] = translate('messages.Payouts').': '.number_format((int) ($row?->payouts ?? 0));
        }

        return $cards;
    }

    /**
     * Per-row values the table used to work out in the Blade, keyed by payout id.
     *
     * The account line is the only interesting one: the method's `method_fields` is JSON, and the
     * row shows the last four digits of an account number when there is one, the account name when
     * there is not, and nothing when neither is a usable scalar.
     */
    private function disbursementDisplay(iterable $rows): array
    {
        $display = [];

        foreach ($rows as $row) {
            $fields = json_decode($row->withdraw_method?->method_fields ?? '', true) ?: [];
            $number = $fields['account_number'] ?? null;
            $name = $fields['account_name'] ?? null;

            $display[$row->id] = [
                'date' => $this->dateTimeFormatService->date($row->created_at),
                'time' => $this->dateTimeFormatService->time($row->created_at),
                'amount' => $this->currencyService->format($row->disbursement_amount),
                'account' => is_scalar($number) && trim((string) $number) !== ''
                    ? '•••• '.substr((string) $number, -4)
                    : (is_scalar($name) ? $name : null),
                'processed_at' => $row->status !== 'pending' && $row->updated_at
                    ? $this->dateTimeFormatService->dateTime($row->updated_at)
                    : null,
            ];
        }

        return $display;
    }
}
