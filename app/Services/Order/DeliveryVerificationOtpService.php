<?php

namespace App\Services\Order;

use App\Services\BaseService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\Sms;

/**
 * Texts the delivery-verification OTP to the customer when an order is picked up.
 *
 * Moved here verbatim from `Helpers::sendOrderDeliveryVerificationOtp()` (doc section 123), which now
 * delegates to it. Three call sites remain on the helper, all in `OrderService`; `Admin\OrderController`
 * calls this service directly.
 *
 * **Do not exercise the gate-open branch in a test or a probe.** `Sms::deliver()` sends through the
 * app's own `SmsGatewayTrait`, which makes raw `curl_*` calls (and a Twilio `CurlClient`), NOT Laravel's
 * `Http` facade, so `Http::fake()` intercepts nothing. Gateway config is read from the database at
 * boot and is **cached in a process-wide static**, so deactivating a gateway inside a test transaction
 * is not seen once anything has loaded it. On the dev database `2factor` was active in `live` mode when
 * this was written. The notification gate (`customer_delivery_verification_otp` / `sms_status`) was
 * closed, which is the only reason an unfaked call did nothing.
 *
 * Test the closed gate and the signature, and verify the body by byte-identity with the original.
 */
class DeliveryVerificationOtpService extends BaseService
{
    /** Returns the gateway's answer, or null when the gate is closed. */
    public function send($order)
    {
        if (NotificationGate::allows('customer', 'customer_delivery_verification_otp', 'sms_status')) {
            $address = json_decode($order->delivery_address, true);
            $phone = $order->is_guest ? data_get($address, 'contact_person_number') : $order?->customer?->phone;

            $response = Sms::deliver($phone, $order->otp);
        }

        return $response ?? null;
    }
}
