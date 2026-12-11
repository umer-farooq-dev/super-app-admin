<?php

namespace Tests\Unit;

use App\Models\PaymentRequest;
use App\Traits\System\ProcessorTrait;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A gateway success / fail redirect appends '?flag=...&&token=...' to the caller's own
 * `external_redirect_link`. A caller whose callback already carries a query string (e.g. the
 * rental trip details page's `?orderTabModule=rental`) used to get a second literal '?', which
 * merges everything after it into the first param's value — the app never sees `flag` / `token`
 * as their own params. `ProcessorTrait::paymentResponse()` now switches to '&' when the callback
 * already has a '?'.
 *
 * NOTE: the routes actually wired to the gateways (SSL Commerz, bKash, ...) use the identical
 * `Modules\Gateways\Traits\Processor::payment_response()`, not this trait — this one only runs as
 * a fallback when the Gateways addon is unpublished. `Modules/Gateways/` is excluded from git in
 * this repo (`.git/info/exclude`), so it was left unfixed on purpose; the same one-line separator
 * fix (see `ProcessorTrait::paymentResponse()`) still needs to be applied by hand to
 * `Modules/Gateways/Traits/Processor.php:175` for this to take effect on a live payment redirect.
 */
class PaymentRedirectSeparatorTest extends TestCase
{
    use DatabaseTransactions;

    private function processor(): object
    {
        return new class
        {
            use ProcessorTrait;
        };
    }

    private function paymentRequest(string $callback): PaymentRequest
    {
        return PaymentRequest::forceCreate([
            'payer_id' => 1, 'receiver_id' => 1, 'payment_amount' => 10,
            'success_hook' => 'trip_deposit_payment_success', 'failure_hook' => 'trip_deposit_payment_fail',
            'currency_code' => 'USD', 'payment_method' => 'ssl_commerz', 'payment_platform' => 'web',
            'additional_data' => json_encode([]), 'payer_information' => json_encode([]), 'receiver_information' => json_encode([]),
            'attribute_id' => 1, 'attribute' => 'trip_deposit', 'external_redirect_link' => $callback,
        ]);
    }

    public function test_a_callback_that_already_has_a_query_string_gets_an_ampersand(): void
    {
        $payment = $this->paymentRequest('https://your-site.com/rental/trip-status/100245?orderTabModule=rental');

        $target = $this->processor()->paymentResponse($payment, 'fail')->getTargetUrl();

        $this->assertSame(1, substr_count($target, '?'), $target);

        [, $query] = explode('?', $target, 2);
        parse_str($query, $params);
        $this->assertSame('rental', $params['orderTabModule'] ?? null);
        $this->assertSame('fail', $params['flag'] ?? null);
        $this->assertArrayHasKey('token', $params);
    }

    public function test_a_callback_with_no_query_string_still_gets_one(): void
    {
        $payment = $this->paymentRequest('https://your-site.com/rental/trip-status/100245');

        $target = $this->processor()->paymentResponse($payment, 'success')->getTargetUrl();

        $this->assertSame(1, substr_count($target, '?'), $target);
        $this->assertStringContainsString('?flag=success', $target);
    }
}
