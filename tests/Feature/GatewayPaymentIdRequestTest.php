<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every payment gateway entry route (doc section 152) shares GatewayPaymentIdRequest: a `payment_id` that is not a UUID is answered with the
 * gateways' own 400 envelope, never a panel or API error shape and never a crash. No payment record is used, so nothing reaches a gateway.
 */
class GatewayPaymentIdRequestTest extends TestCase
{
    private const ROUTES = [
        'bkash/make-payment', 'flutterwave-v3/pay', 'mercadopago/pay', 'paymob/pay', 'paypal/pay', 'paystack/pay',
        'paytabs/pay', 'paytm/pay', 'razor-pay/pay', 'senang-pay/pay', 'sslcommerz/pay', 'stripe/pay',
    ];

    #[DataProvider('routes')]
    public function test_a_missing_or_malformed_payment_id_is_answered_with_the_gateway_400_envelope(string $uri): void
    {
        foreach (['', '?payment_id=', '?payment_id=abc', '?payment_id[]=1', '?payment_id=00000000-0000-0000-0000-00000000000'] as $qs) {
            $response = $this->get('payment/'.$uri.$qs);

            $response->assertStatus(400);
            $response->assertJsonPath('response_code', 'gateways_default_400');
            $response->assertJsonPath('message', 'invalid or missing information');
            $response->assertJsonPath('errors.0.error_code', 'payment_id');
            $this->assertNull($response->json('content'));
        }
    }

    /** A well-formed id with no payment record behind it: the gateways' own "not found" envelope with status 200 (Paystack used to crash here: D-108). */
    #[DataProvider('routes')]
    public function test_an_unknown_payment_id_is_answered_with_the_gateway_204_envelope(string $uri): void
    {
        $response = $this->get('payment/'.$uri.'?payment_id=00000000-0000-4000-8000-000000000000');

        $response->assertStatus(200);
        $response->assertJsonPath('response_code', 'gateways_default_204');
        $response->assertJsonPath('message', 'information not found');
        $this->assertSame([], $response->json('errors'));
    }

    public static function routes(): array
    {
        return array_combine(self::ROUTES, array_map(fn ($u) => [$u], self::ROUTES));
    }
}
