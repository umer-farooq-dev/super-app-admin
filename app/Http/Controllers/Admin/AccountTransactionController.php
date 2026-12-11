<?php

namespace App\Http\Controllers\Admin;

use App\Services\System\ValidationErrorService;
use App\Services\Vendor\VendorCashLimitService;
use App\Services\Payment\AccountTransactionService;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Exports\CollectCashTransactionExport;
use App\Models\AccountTransaction;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\Payment\AccountTransactionValidation;
use App\Events\Account\DeliveryManCashCollected;

class AccountTransactionController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];
        $account_transaction = app(AccountTransactionService::class)->collectedPage($request, $key);

        return view('admin-views.account.index', [
            'account_transaction' => $account_transaction,
            'summary' => $this->collectedSummary(),
        ]);
    }

    /**
     * Cash collected per source, for the summary strip. One grouped query
     * rather than a count() per tile, and it describes the whole ledger — the
     * search box is what the count badge on the table tracks.
     */
    private function collectedSummary()
    {
        return app(AccountTransactionService::class)->collectedSummaryByFromType();
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
    }

    /** Return the wallet figures displayed by the Collect Cash amount field. */
    public function accountData(string $accountType, string|int $id): JsonResponse
    {
        $account = match ($accountType) {
            'vendor' => app(AccountTransactionService::class)->vendorWithWallet($id),
            'deliveryman' => app(AccountTransactionService::class)->deliveryManWithWallet($id),
            'rider' => app(AccountTransactionService::class)->riderWithWallet($id),
            default => null,
        };

        abort_unless($account, 404);

        return response()->json(app(AccountTransactionService::class)->accountData($account));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validator = app(AccountTransactionValidation::class)->collectCash($request);

        if (($request['vendor_id'] || $request['store_id']) && $request['deliveryman_id'] && $request['rider_id']) {
            $validator->getMessageBag()->add('from type', 'Can not select both deliveryman and vendor');
            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
        }

        // Nothing resolved means no balance to compare against. Declared up front because the
        // branches below do not cover every request, and reading an unset $current_balance threw
        // a 500 instead of answering with the validation error.
        $data = null;
        $current_balance = 0;

        // Cash in hand is the vendor's, not any one store's: the wallet debited below and the id
        // written to the row were always the vendor's -- the form reached them through a store it
        // picked, which with several stores per vendor asked the wrong question. A rental or
        // service provider is one of that vendor's stores, so their cash is collected under the
        // vendor who owns them.
        if($request['type']=='store')
        {
            $data = $request['vendor_id']
                ? app(AccountTransactionService::class)->findVendor($request['vendor_id'])
                : app(AccountTransactionService::class)->vendorOfStore($request['store_id']);
            $current_balance = $data?->wallet?->collected_cash ?? 0;
        }
        else if($request['type']=='deliveryman' && $request['deliveryman_id'])
        {
            $data = app(AccountTransactionService::class)->findDeliveryMan($request['deliveryman_id']);

            $current_balance = $data?->wallet?->collected_cash ?? 0;
        }
        else if($request['type']=='rider' && $request['rider_id'])
        {
            $data = app(AccountTransactionService::class)->findRider($request['rider_id']);

            $current_balance = $data?->wallet?->collected_cash ?? 0;
        }

        if ($validator->fails()) {
            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
        }

        if (! $data) {
            $validator->getMessageBag()->add('amount', translate('messages.No data found'));

            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
        }

        if ($current_balance < $request['amount']) {
            $validator->getMessageBag()->add('amount', translate('messages.Insufficient balance'));
            return response()->json(['errors' => app(ValidationErrorService::class)->format($validator)]);
        }

        $account_transaction = new AccountTransaction();
        $account_transaction->from_type = $request['type'];
        $account_transaction->from_id = $data->id;
        $account_transaction->method = $request['method'];
        $account_transaction->ref = $request['ref'];
        $account_transaction->amount = $request['amount'];
        $account_transaction->current_balance = $current_balance;

        try
        {
            app(AccountTransactionService::class)->recordCollection($account_transaction, $data, $request);
        }
        catch(\Exception $e)
        {
            return $e;
        }

        if ($request['type'] == 'deliveryman' && $request['deliveryman_id']) {
            rescue(fn () => DeliveryManCashCollected::dispatch($account_transaction, $data));
        }
        if ($request['type'] == 'store') {
            app(VendorCashLimitService::class)->enforce($data->id);
        }
        return response()->json(200);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $account_transaction=app(AccountTransactionService::class)->findWithPayeesOrFail($id);
        return view('admin-views.account.view', compact('account_transaction'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        app(AccountTransactionService::class)->deleteById($id);
        Toastr::success(translate('messages.account_transaction_removed'));
        return back();
    }

    public function export_account_transaction(Request $request){
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];
        $account_transaction = app(AccountTransactionService::class)->collectedForExport($request, $key);

        $data = [
            'account_transactions'=>$account_transaction,
            'search'=>$request->search??null,

        ];

        if ($request->type == 'excel') {
            return Excel::download(new CollectCashTransactionExport($data), 'CollectCashTransactions.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new CollectCashTransactionExport($data), 'CollectCashTransactions.csv');
        }
    }

    public function search_account_transaction(Request $request){
        $key = explode(' ', $request['search'] ?? '');
        $account_transaction = app(AccountTransactionService::class)->collectedForSearch($key);

        return response()->json([
            'view'=>view('admin-views.account.partials._table', compact('account_transaction'))->render(),
            'total'=>$account_transaction->count()
        ]);
    }
}
