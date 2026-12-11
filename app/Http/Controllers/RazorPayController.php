<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use App\Models\PaymentRequest;
use App\Traits\System\ProcessorTrait;
use Razorpay\Api\Api;
use App\Http\Requests\Common\Payment\GatewayPaymentIdRequest;

class RazorPayController extends Controller
{
    use ProcessorTrait;

    private PaymentRequest $payment;
    private User $user;

    public function __construct(PaymentRequest $payment, User $user)
    {
        $config = $this->paymentConfig('razor_pay', 'payment_config');

        if ($config && in_array($config->mode, ['live', 'test'])) {
            $values = json_decode($config->{$config->mode . '_values'});
            if ($values) {
                Config::set('razor_config', [
                    'api_key' => $values->api_key,
                    'api_secret' => $values->api_secret
                ]);
            }
        }

        $this->payment = $payment;
        $this->user = $user;
    }

    public function index(GatewayPaymentIdRequest $request): View|Factory|JsonResponse|Application
    {

        $data = $this->payment::where(['id' => $request['payment_id']])->where(['is_paid' => 0])->first();
        if (!isset($data)) {
            return response()->json($this->responseFormatter(GATEWAYS_DEFAULT_204), 200);
        }
        $payer = json_decode($data['payer_information']);

        if ($data['additional_data'] != null) {
            $business = json_decode($data['additional_data']);
            $business_name = $business->business_name ?? "my_business";
            $business_logo = $business->business_logo ?? url('/');
        } else {
            $business_name = "my_business";
            $business_logo = url('/');
        }

        return view('payment-views.razor-pay', compact('data', 'payer', 'business_logo', 'business_name'));
    }

    public function payment(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $input = $request->all();
        $api = new Api(config('razor_config.api_key'), config('razor_config.api_secret'));
        $payment = $api->payment->fetch($input['razorpay_payment_id']);

        if (count($input) && !empty($input['razorpay_payment_id'])) {
            $response = $api->payment->fetch($input['razorpay_payment_id'])->capture(array('amount' => $payment['amount'] - $payment['fee']));
            $this->payment::where(['id' => $request['payment_id']])->update([
                'payment_method' => 'razor_pay',
                'is_paid' => 1,
                'transaction_id' => $input['razorpay_payment_id'],
            ]);
            $data = $this->payment::where(['id' => $request['payment_id']])->first();
            if (isset($data) && function_exists($data->success_hook)) {
                call_user_func($data->success_hook, $data);
            }
            return $this->paymentResponse($data, 'success');
        }
        $payment_data = $this->payment::where(['id' => $request['payment_id']])->first();
        if (isset($payment_data) && function_exists($payment_data->failure_hook)) {
            call_user_func($payment_data->failure_hook, $payment_data);
        }
        return $this->paymentResponse($payment_data, 'fail');
    }

    public function callback(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $input = $request->all();
        $data_id= base64_decode($request?->payment_data);
        if (count($input) && !empty($input['razorpay_payment_id'])) {
            $data = $this->payment::where(['id' =>$data_id])->first();
            if (isset($data) && function_exists($data->success_hook)) {
                $data->payment_method=  'razor_pay';
                $data->is_paid=  1;
                $data->transaction_id= $input['razorpay_payment_id'] ;
                $data->save();
                call_user_func($data->success_hook, $data);
                return $this->paymentResponse($data, 'success');
            }
        }
        return redirect()->route('payment-fail');
    }

    public function cancel(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $payment_data = $this->payment::where(['id' => $request['payment_id']])->first();

        // A dismissed modal is not proof the customer did not pay. UPI customers leave this page
        // for their UPI app, and Razorpay captures as soon as they authorise -- so the browser can
        // land here with the money already taken. Reporting failure without asking is what left
        // orders cancelled after a successful payment.
        if ($payment_data && !$payment_data->is_paid && $request['razorpay_order_id']) {
            $transaction_id = $this->capturedPaymentFor($request['razorpay_order_id']);

            if ($transaction_id) {
                $payment_data->payment_method = 'razor_pay';
                $payment_data->is_paid = 1;
                $payment_data->transaction_id = $transaction_id;
                $payment_data->save();

                if (function_exists($payment_data->success_hook)) {
                    call_user_func($payment_data->success_hook, $payment_data);
                }

                return $this->paymentResponse($payment_data, 'success');
            }
        }

        return $this->paymentResponse($payment_data, 'fail');
    }

    private function capturedPaymentFor($razorpay_order_id): ?string
    {
        try {
            $api = new Api(config('razor_config.api_key'), config('razor_config.api_secret'));

            foreach ($api->order->fetch($razorpay_order_id)->payments()['items'] ?? [] as $payment) {
                if (($payment['status'] ?? null) === 'captured') {
                    return $payment['id'];
                }
            }
        } catch (\Throwable $exception) {
            Log::error('razorpay.cancel_check_failed', ['error' => $exception->getMessage()]);
        }

        return null;
    }


    public function createOrder(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $request->validate([
            'payment_request_id' => 'required|uuid',
            'payment_amount' => 'required|numeric',
            'currency_code' => 'required|string'
        ]);

        try {
            $paymentRequest = $this->payment::where(['id' => $request['payment_request_id']])
                ->where(['is_paid' => 0])
                ->first();

            if (!$paymentRequest) {
                return response()->json([
                    'status' => false,
                    'message' => 'Payment request not found or already paid.'
                ], 404);
            }

            $api = new Api(config('razor_config.api_key'), config('razor_config.api_secret'));

            $razorpayOrder = $api->order->create([
                'receipt' => 'payment_' . str_replace('-', '', $request['payment_request_id']),
                'amount' => (int)(round($request['payment_amount'], 2) * 100),
                'currency' => $request['currency_code'],
                'payment_capture' => 1,
                'notes' => [
                    'payment_request_id' => $request['payment_request_id']
                ]
            ]);

            return response()->json([
                'status' => true,
                'payment_request_id' => $request['payment_request_id'],
                'order_id' => $razorpayOrder['id'],
                'amount' => $razorpayOrder['amount'],
                'currency' => $razorpayOrder['currency']
            ]);
        } catch (\Exception $exception) {
            return response()->json([
                'status' => false,
                'message' => $exception->getMessage()
            ]);
        }
    }

    public function verifyPayment(Request $request): JsonResponse|Redirector|RedirectResponse|Application
    {
        $api = new Api(config('razor_config.api_key'), config('razor_config.api_secret'));

        $api->utility->verifyPaymentSignature([
            'razorpay_order_id' => $request['order_id'],
            'razorpay_payment_id' => $request['payment_id'],
            'razorpay_signature' => $request['signature']
        ]);

        $payment = $api->payment->fetch($request['payment_id']);

        if ($payment && isset($payment['status']) && $payment['status'] == 'captured') {
            $this->payment::where(['id' => $request['payment_request_id']])->update([
                'payment_method' => 'razor_pay',
                'is_paid' => 1,
                'transaction_id' => $request['payment_id'],
            ]);
            $data = $this->payment::where(['id' => $request['payment_request_id']])->first();
            if (isset($data) && function_exists($data->success_hook)) {
                call_user_func($data->success_hook, $data);
            }
            return $this->paymentResponse($data, 'success');
        }
        $paymentData = $this->payment::where(['id' => $request['payment_request_id']])->first();
        if (isset($paymentData) && function_exists($paymentData->failure_hook)) {
            call_user_func($paymentData->failure_hook, $paymentData);
        }
        return $this->paymentResponse($paymentData, 'fail');
    }
}
