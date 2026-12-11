<?php

namespace App\Http\Controllers\Vendor\Wallet;

use App\Services\System\CurrencyService;
use App\Exports\DisbursementHistoryExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Wallet\CollectCashPaymentRequest;
use App\Http\Requests\Panel\Vendor\Wallet\WithdrawRequestRequest;
use App\Library\Payer;
use App\Library\Payment as PaymentInfo;
use App\Library\Receiver;
use App\Services\Order\OrderTransactionService;
use App\Services\Payment\AccountTransactionService;
use App\Services\Payment\DisbursementDetailService;
use App\Services\Payment\PaymentLinkService;
use App\Services\Payment\SettingService;
use App\Services\Payment\WithdrawalMethodService;
use App\Services\Payment\WithdrawRequestService;
use App\Services\Store\StoreService;
use App\Services\Store\StoreWalletService;
use App\Services\System\BusinessSettingService;
use App\Services\Vendor\VendorCashLimitService;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The vendor's money — one wallet for all their stores (multi-store plan, decision #17): withdraw
 * requests, collected-cash settlement and payout history.
 *
 * Every query moved to the service that owns its model. The three wallet screens share a header of
 * withdrawal methods and payment gateways, which is `screenChrome()` here rather than the old
 * `getWithdrawMethods()` that each action called separately.
 */
class WalletController extends BaseController
{
    public function __construct(
        protected WithdrawRequestService $withdrawRequestService,
        protected WithdrawalMethodService $withdrawalMethodService,
        protected StoreWalletService $storeWalletService,
        protected AccountTransactionService $accountTransactionService,
        protected DisbursementDetailService $disbursementService,
        protected SettingService $paymentSettingService,
        protected BusinessSettingService $businessSettingService,
        protected StoreService $storeService,
        protected CurrencyService $currencyService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        return view('vendor-views.wallet.index', [
            'withdraw_req' => $this->withdrawRequestService->getVendorWalletHistory(
                StoreContext::vendorId(),
                ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
            ),
            'store_share' => $this->storeShare(),
        ] + $this->screenChrome());
    }

    public function withdrawRequest(WithdrawRequestRequest $request): RedirectResponse
    {
        $result = $this->withdrawRequestService->createForVendor(
            StoreContext::vendor(),
            [
                'withdrawal_method_id' => $request['withdraw_method'],
                'amount' => $request['amount'],
                'fields' => $request->all(),
            ]
        );

        // The service says why it refused -- "Insufficient balance", "No data found" -- so pass that
        // on rather than replacing every outcome with one untranslated string the vendor cannot act
        // on. Same shape as the other panel writers (BogoOfferController, HappyHourController).
        if (($result['status_code'] ?? 0) !== 200) {
            Toastr::error($result['message'] ?? translate('messages.Something went wrong'));

            return back();
        }

        Toastr::success($result['message'] ?? translate('messages.Withdraw request placed successfully'));

        return back();
    }

    public function closeRequest(mixed $id): RedirectResponse
    {
        abort_unless($this->withdrawRequestService->closeForVendor($id, StoreContext::vendorId()), 404);

        Toastr::success('request closed!');

        return back();
    }

    public function methodList(Request $request): JsonResponse
    {
        return response()->json([
            'content' => $this->withdrawalMethodService->findActive($request->method_id),
        ], 200);
    }

    public function makeWalletAdjustment(): RedirectResponse
    {
        $outcome = $this->storeWalletService->adjust(StoreContext::vendorId());

        if ($outcome === 'already') {
            Toastr::info(translate('Already adjusted'));

            return back();
        }

        // Cash in hand changed, so the limit is checked again across every store (decision #19).
        app(VendorCashLimitService::class)->enforce(StoreContext::vendorId());

        Toastr::success(translate('Store wallet adjustment successfull'));

        return back();
    }

    /**
     * Hands the vendor off to a gateway to pay collected cash back to the admin.
     *
     * Cash in hand is the vendor's, one wallet for all their stores (multi-store plan, decision
     * #17), so the vendor pays it — from a store page or the Business level alike. No store id is
     * read from the request.
     */
    public function makePayment(CollectCashPaymentRequest $request): RedirectResponse
    {
        $vendor = StoreContext::vendor();

        abort_if($vendor === null, 404);

        $logo = $this->businessSettingService->findByKey('logo');

        $paymentInfo = new PaymentInfo(
            success_hook: 'collect_cash_success',
            failure_hook: 'collect_cash_fail',
            currency_code: $this->currencyService->code(),
            payment_method: $request->payment_gateway,
            payment_platform: 'web',
            payer_id: $vendor->id,
            receiver_id: '100',
            additional_data: [
                'business_name' => $this->businessSettingService->value('business_name', false),
                'business_logo' => $this->businessSettingService->logoUrl($logo),
            ],
            payment_amount: $request->amount,
            external_redirect_link: route('vendor.wallet.index'),
            attribute: 'store_collect_cash_payments',
            attribute_id: $vendor->id,
        );

        return redirect(PaymentLinkService::generateLink(
            new Payer(trim($vendor->f_name.' '.$vendor->l_name), $vendor->email, $vendor->phone, ''),
            $paymentInfo,
            new Receiver('Admin', 'example.png'),
        ));
    }

    public function walletPaymentList(Request $request): View
    {
        return view('vendor-views.wallet.payment_list', [
            'account_transaction' => $this->accountTransactionService->getVendorCollectedList(
                ['vendor_id' => StoreContext::vendorId()] + $this->searchFilter($request),
                ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            ),
        ] + $this->screenChrome());
    }

    public function getDisbursementList(Request $request): View
    {
        return view('vendor-views.wallet.disbursement', [
            'disbursements' => $this->disbursementService->getStoreHistoryList(
                ['vendor_id' => StoreContext::vendorId()] + $this->searchFilter($request),
                ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            ),
        ] + $this->screenChrome());
    }

    public function getDisbursementExport(Request $request): BinaryFileResponse|RedirectResponse|null
    {
        $data = [
            'disbursements' => $this->disbursementService->getStoreHistoryRows(
                ['vendor_id' => StoreContext::vendorId()] + $this->searchFilter($request)
            ),
            'search' => $request->search ?? null,
            'store' => StoreContext::store()?->name ?? trim(StoreContext::vendor()?->f_name.' '.StoreContext::vendor()?->l_name),
            'type' => 'store',
            // The export view reads $data['is_provider'] and this caller never supplied it, so the
            // vendor's payout export answered 500 every time. A store is not a provider.
            'is_provider' => false,
        ];

        return match ($request->type) {
            'excel' => Excel::download(new DisbursementHistoryExport($data), 'Disbursementlist.xlsx'),
            'csv' => Excel::download(new DisbursementHistoryExport($data), 'Disbursementlist.csv'),
            default => null,
        };
    }

    /**
     * `search` is only passed on when the key is present, because the three screens' queries each
     * branch on `isset($request['search'])` rather than on its value.
     */
    private function searchFilter(Request $request): array
    {
        return isset($request['search']) ? ['search' => $request['search']] : [];
    }

    /**
     * The wallet above is the vendor's, for all their stores; with more than one store, the
     * selected store's own share is shown beside it (multi-store plan, decision #18).
     */
    private function storeShare(): ?array
    {
        $store = StoreContext::store();

        if (! $store || count(StoreContext::accessibleStoreIds()) <= 1) {
            return null;
        }

        return ['store' => $store, 'summary' => app(OrderTransactionService::class)->storeWalletSummary($store->id)];
    }

    /** The withdrawal methods and payment gateways every wallet screen's header offers. */
    private function screenChrome(): array
    {
        return [
            'withdrawal_methods' => $this->withdrawalMethodService->getActiveAll(),
            'data' => $this->paymentSettingService->getConfiguredGateways(),
            'min_amount_to_pay_store' => (float) ($this->businessSettingService->value('min_amount_to_pay_store', false) ?? 0),
        ];
    }
}
