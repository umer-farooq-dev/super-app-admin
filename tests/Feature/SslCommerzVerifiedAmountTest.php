<?php

namespace Tests\Feature;

use ReflectionMethod;
use Tests\TestCase;

/**
 * SSLCommerz settles in BDT. Its validation reply carries the BDT charge as `amount` and the
 * order's own currency and amount as `currency_type` / `currency_amount`. Reported 2026-10-18:
 * a 500 USD store plan paid as 41592.50 BDT was refused as an amount mismatch, so the payment
 * succeeded and the plan was never applied.
 *
 * The Gateways module is an add-on installed outside this repository; skipped without it.
 */
class SslCommerzVerifiedAmountTest extends TestCase
{
    private const CONTROLLER = 'Modules\\Gateways\\Http\\Controllers\\SslCommerzPaymentController';

    /** The validation reply SSLCommerz returned for the reported payment. */
    private const CONVERTED = [
        'status' => 'VALIDATED', 'amount' => '41592.50', 'currency' => 'BDT',
        'currency_type' => 'USD', 'currency_amount' => '500.00', 'currency_rate' => '83.1850',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(self::CONTROLLER) || ! method_exists(self::CONTROLLER, 'verifiedAmount')) {
            $this->markTestSkipped('the Gateways add-on is not installed');
        }
    }

    public function test_a_converted_payment_is_read_in_the_requests_currency(): void
    {
        $this->assertSame(500.0, $this->verified(self::CONVERTED, 'USD'));
    }

    public function test_a_bdt_payment_is_read_as_charged(): void
    {
        $this->assertSame(1200.0, $this->verified(['amount' => '1200.00', 'currency' => 'BDT', 'currency_type' => 'BDT', 'currency_amount' => '1200.00'], 'BDT'));
    }

    public function test_a_payment_in_neither_currency_is_left_unverified(): void
    {
        $this->assertNull($this->verified(self::CONVERTED, 'EUR'));
        $this->assertNull($this->verified(null, 'USD'));
    }

    private function verified(?array $validation, string $currency): ?float
    {
        $method = new ReflectionMethod(self::CONTROLLER, 'verifiedAmount');

        return $method->invoke(app(self::CONTROLLER), $validation, $currency);
    }
}
