<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\AdminService;
use App\Services\Customer\UserService;
use App\Services\System\BusinessSettingService;
use App\Services\System\CurrencyService;
use App\Services\System\DateTimeFormatService;
use App\Services\Payment\WalletTransactionService;
use Illuminate\Http\Request;
use App\Exports\CustomerWalletTransactionExport;
use App\Http\Controllers\Controller;
use App\Library\AjaxResponse;
use Brian2694\Toastr\Facades\Toastr;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Requests\Panel\Admin\Wallet\AddFundRequest;
use App\Events\Wallet\WalletFundAddedByAdmin;
use Illuminate\Support\Facades\Log;


class CustomerWalletController extends Controller
{
    public function add_fund_view()
    {
        if (app(BusinessSettingService::class)->value('wallet_status', false) != 1) {
            Toastr::error(trans('messages.Customer wallet disable warning admin'));
            return back();
        }
        return view('admin-views.customer.wallet.add_fund');
    }

    public function add_fund(AddFundRequest $request)
    {
        $wallet_transaction = app(WalletTransactionService::class)->recordWalletTransaction($request->customer_id, $request->amount, 'add_fund_by_admin',$request->reference);

        if($wallet_transaction)
        {
            try{
                WalletFundAddedByAdmin::dispatch($wallet_transaction->user, $wallet_transaction);
            }catch(\Exception $ex)
            {
                Log::error('admin.customer_wallet_controller.add_fund_failed', [
                    'error' => $ex->getMessage(),
                    'file' => $ex->getFile().':'.$ex->getLine(),
                ]);
            }

            return AjaxResponse::success(translate('Fund added') . '. ' . translate('Wallet balance') . ': ' . app(CurrencyService::class)->format($wallet_transaction->balance));
        }

        return AjaxResponse::fail(translate('messages.Failed to create transaction'));
    }

    public function report(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $filter = $request->query('filter', 'all_time');
        $key = [];
        if ($request->search) {
            $key = explode(' ', $request['search'] ?? '');
        }
        $data = app(WalletTransactionService::class)->reportTotals($request, $from, $to, $filter, $key);

        $transactions = app(WalletTransactionService::class)->reportTransactions($request, $from, $to, $filter, $key);

        return view('admin-views.customer.wallet.report', compact('data','transactions','filter'));
    }

    public function export(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $filter = $request->query('filter', 'all_time');
        $key = [];
        if ($request->search) {
            $key = explode(' ', $request['search'] ?? '');
        }

        $data = app(WalletTransactionService::class)->exportTotals($request, $from, $to, $filter, $key);

        $transactions = app(WalletTransactionService::class)->exportTransactions($request, $from, $to, $filter, $key);

        $data = [
            'transactions'=>$transactions,
            'data'=>$data,
            'from'=>$request->from??null,
            'to'=>$request->to??null,
            'transaction_type'=>$request->transaction_type??null,
            'customer'=>$request->customer_id?app(UserService::class)->findFullName($request->customer_id):$request['search']?? null,

        ];

        if ($request->type == 'excel') {
            return Excel::download(new CustomerWalletTransactionExport($data), 'CustomerWalletTransactions.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new CustomerWalletTransactionExport($data), 'CustomerWalletTransactions.csv');
        }
    }

    public function set_date(Request $request)
    {
        session()->put('from_date', date('Y-m-d', strtotime($request['from'])));
        session()->put('to_date', date('Y-m-d', strtotime($request['to'])));
        return back();
    }


    public function getUserWallet(Request $request){

        $user = $request->customer_id ? app(UserService::class)->findWithStorage($request->customer_id) : null;

        if(!$user){
            return response()->json(['found' => false], 200);
        }

        return response()->json([
            'found' => true,
            'name' => $user->full_name,
            'phone' => $user->phone,
            'email' => $user->email,
            'image' => $user->image_full_url,
            'balance' => (float) $user->wallet_balance,
            'balance_formatted' => app(CurrencyService::class)->format($user->wallet_balance),
            'order_count' => (int) $user->order_count,
            'loyalty_point' => (int) $user->loyalty_point,
            'member_since' => app(DateTimeFormatService::class)->date($user->created_at),
            'wallet_available' => !storefront_wallet_disabled_for_user($user->id),
            'profile_url' => app(AdminService::class)->modulePermission('customer_management')
                ? route('admin.users.customer.view', [$user->id])
                : null,
        ], 200);
    }



}
