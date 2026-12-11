<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Library\Payer;
use App\Services\Payment\PaymentLinkService;
use App\Traits\Payment\PaymentTrait;
use App\Library\Receiver;
use App\Library\Payment as PaymentInfo;
use App\Services\System\BusinessSettingService;
use App\Services\Order\OrderService;
use App\Services\Customer\UserService;
use App\Support\Storage\FileStorage;

class PaymentController extends Controller
{
    public function __construct(){
        if (is_dir('App\Traits') && trait_exists('App\Traits\Payment\PaymentTrait')) {
            $this->extendWithPaymentGatewayTrait();
        }
    }

    private function extendWithPaymentGatewayTrait()
    {
        $extendedControllerClass = $this->generateExtendedControllerClass();
        eval($extendedControllerClass);
    }

    private function generateExtendedControllerClass()
    {
        $baseControllerClass = get_class($this);
        $traitClassName = 'App\Traits\Payment\PaymentTrait';

        $extendedControllerClass = "
            class ExtendedController extends $baseControllerClass {
                use $traitClassName;
            }
        ";

        return $extendedControllerClass;
    }
    public function payment(Request $request)
    {
        session()->put('customer_id', $request['customer_id']);
        session()->put('payment_platform', $request['payment_platform']);
        session()->put('order_id', $request->order_id);

        $order = app(OrderService::class)->firstByIdAndUser($request->order_id, $request['customer_id']);
        if(!$order){
            return response()->json(['errors' => ['code' => 'order-payment', 'message' => 'Data not found']], 403);
        }

        // After the order check, not before it: this route needs no login, and writing first let
        // anyone point any order's post-payment redirect at a URL of their choosing. A paid order's
        // redirect is not rewritten at all.
        if ($request->has('callback') && $order->payment_status !== 'paid') {
            app(OrderService::class)->setCallback($order->id, $request['callback']);
        }
        if($order->is_guest){
            $customer_details = json_decode($order['delivery_address'],true);
        }else{
            $customer = app(UserService::class)->findWithoutHostScope($request['customer_id']);
        }

        if ($order->is_guest) {
            $address = json_decode($order['delivery_address'],true);
            $customer = collect([
                'first_name' => $address['contact_person_name'],
                'last_name' => '',
                'phone' => $address['contact_person_number'],
                'email' => $address['contact_person_email'],
            ]);

        } else {
            $customer = app(UserService::class)->findWithoutHostScope($request['customer_id']);
            if (!$customer) {
                return response()->json(['errors' => ['message' => translate('No data found')]], 403);
            }
            $customer = collect([
                'first_name' => $customer['f_name'],
                'last_name' => $customer['l_name'],
                'phone' => $customer['phone'],
                'email' => $customer['email'],
            ]);
        }


        if (session()->has('payment_method') == false) {
            session()->put('payment_method', 'ssl_commerz_payment');
        }

        $order_amount = $order->order_amount - $order->partially_paid_amount;

        if (!isset($customer)) {
            return response()->json(['errors' => ['message' => translate('No data found')]], 403);
        }

        if (!isset($order_amount)) {
            return response()->json(['errors' => ['message' => 'Amount not found']], 403);
        }

        if (!$request->has('payment_method')) {
            return response()->json(['errors' => ['message' => 'Payment not found']], 403);
        }

        $payer = new Payer($customer['first_name'].' '.$customer['last_name'], $customer['email'], $customer['phone'], '');

        $currency=app(BusinessSettingService::class)->value('currency', false);

        $store_logo= app(BusinessSettingService::class)->findLogoRow();
        $additional_data = [
            'business_name' => app(BusinessSettingService::class)->value('business_name', false),
            'business_logo' => FileStorage::fullUrl('business',$store_logo?->value,$store_logo?->storage[0]?->value ?? 'public' )
        ];

        $payment_info = new PaymentInfo(
            success_hook: 'order_place',
            failure_hook: 'order_failed',
            currency_code: $currency,
            payment_method: $request->payment_method,
            payment_platform: $request['payment_platform'],
            payer_id: $request['customer_id'],
            receiver_id: '100',
            additional_data: $additional_data,
            payment_amount: $order_amount,
            external_redirect_link: $request->has('callback')?$request['callback']:session('callback'),
            attribute: 'order',
            attribute_id: $order->id
        );

        $receiver_info = new Receiver('receiver_name','example.png');

        $redirect_link = PaymentLinkService::generateLink($payer, $payment_info, $receiver_info);

        return redirect($redirect_link);

    }

    public function success()
    {
        $order = app(OrderService::class)->firstByIdAndUser(session('order_id'), session('customer_id'));
        if (isset($order) && $order->callback != null) {
            return redirect($order->callback . '&status=success');
        }
        return response()->json(['message' => 'Payment succeeded'], 200);
    }

    public function fail()
    {
        $order = app(OrderService::class)->firstByIdAndUser(session('order_id'), session('customer_id'));
        if (isset($order) && $order->callback != null) {
            return redirect($order->callback . '&status=fail');
        }
        return response()->json(['message' => 'Payment failed'], 403);
    }
    public function cancel(Request $request)
    {
        $order = app(OrderService::class)->firstByIdAndUser(session('order_id'), session('customer_id'));
        if (isset($order) && $order->callback != null) {
            return redirect($order->callback . '&status=fail');
        }
        return response()->json(['message' => 'Payment failed'], 403);
    }

}
