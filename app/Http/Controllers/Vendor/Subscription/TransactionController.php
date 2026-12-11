<?php

namespace App\Http\Controllers\Vendor\Subscription;

use App\Support\Vendor\StoreContext;
use App\Exports\SubscriptionTransactionsExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Subscription\SubscriptionTransactionRequest;
use App\Services\Payment\SubscriptionBillingAndRefundHistoryService;
use App\Services\Payment\SubscriptionTransactionService;
use App\Services\System\BusinessSettingService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\System\PdfService;

/**
 * What the store has paid for its subscription, and what it has been refunded.
 *
 * Split out of the old `Vendor/SubscriptionController`; see `SubscriptionController` in this folder.
 * The ~30-line filter that was copied between the list and the export now lives once on
 * `SubscriptionTransactionService`.
 */
class TransactionController extends BaseController
{
    public function __construct(
        protected SubscriptionTransactionService $subscriptionTransactionService,
        protected SubscriptionBillingAndRefundHistoryService $billingHistoryService,
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        // `ControllerInterface` fixes this signature, so the form request is resolved from the
        // container, which validates it just the same (§5 D1).
        $filters = app(SubscriptionTransactionRequest::class)->filters();

        // Same row the auth guard already hydrated — re-querying it built a second Store instance
        // and re-ran its translate and storage scopes. Load onto that instance.
        $store = StoreContext::store();
        $store?->loadMissing(['store_sub_update_application.package']);

        return view('vendor-views.subscription.subscriber.transaction', [
            'store' => $store,
            'transactions' => $this->subscriptionTransactionService->getStorePanelList($filters, [
                'per_page' => config('default_pagination'),
                'page' => $request?->input('page', 1),
            ]),
            'id' => $request?->route('id'),
            'filter' => $filters['filter'],
            'subscription_deadline_warning_days' => $this->businessSettingService
                ->value('subscription_deadline_warning_days', false) ?? 7,
        ]);
    }

    public function subscriberTransactionExport(SubscriptionTransactionRequest $request): BinaryFileResponse
    {
        $filters = $request->filters();
        $store = StoreContext::store();

        $data = [
            'data' => $this->subscriptionTransactionService->getStorePanelExportList($filters),
            'plan_type' => $filters['plan_type'] ?? 'all',
            'filter' => $filters['filter'] ?? 'all',
            'search' => $filters['search'],
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'store' => $store->name,
        ];

        return Excel::download(
            new SubscriptionTransactionsExport($data),
            $request->input('export_type') === 'excel'
                ? 'SubscriptionTransactionsExport.xlsx'
                : 'SubscriptionTransactionsExport.csv'
        );
    }

    /** Streams a PDF through mPDF and then sends the vendor back where they came from. */
    public function invoice(mixed $id): Response
    {
        $transaction = $this->subscriptionTransactionService->findForInvoice($id);

        // Only the selected store's own invoices (multi-store plan) — the id is from the URL.
        abort_unless($transaction, 404);
        StoreContext::abortUnlessCurrent($transaction->store_id);

        $view = ViewFacade::make('subscription-invoice', [
            'transaction' => $transaction,
            'BusinessData' => $this->businessSettingService->valuesFor(
                ['admin_commission', 'business_name', 'address', 'phone', 'logo', 'email_address']
            ),
            'logo' => $this->businessSettingService->findByKey('logo'),
        ]);

        app(PdfService::class)->download($view, 'Subscription', $id);

        // mPDF's 'D' output writes the file and returns rather than exiting, so a redirect here
        // appended its HTML to the PDF the browser had already started saving (D-99).
        return response()->noContent();
    }

    public function subscriberWalletTransactions(Request $request): View
    {
        $store = StoreContext::store();

        return view('vendor-views.subscription.subscriber.wallet-transaction', [
            'store' => $store,
            'transactions' => $this->billingHistoryService->getStoreRefundList($store->id, [
                'per_page' => config('default_pagination'),
                'page' => $request->input('page', 1),
            ]),
        ]);
    }
}
