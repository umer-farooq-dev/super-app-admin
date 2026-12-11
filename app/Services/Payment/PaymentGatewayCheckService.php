<?php

namespace App\Services\Payment;

use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class PaymentGatewayCheckService
{
    public const GATEWAYS = ['ssl_commerz', 'paypal', 'stripe', 'razor_pay', 'senang_pay', 'paytabs', 'paystack', 'paymob_accept', 'paytm', 'flutterwave', 'liqpay', 'bkash', 'mercadopago'];

    private const REQUIRED = [
        'ssl_commerz' => ['store_id', 'store_password'],
        'paypal' => ['client_id', 'client_secret'],
        'stripe' => ['api_key', 'published_key'],
        'razor_pay' => ['api_key', 'api_secret'],
        'senang_pay' => ['merchant_id', 'secret_key'],
        'paytabs' => ['profile_id', 'server_key', 'base_url'],
        'paystack' => ['public_key', 'secret_key'],
        'paymob_accept' => ['api_key'],
        'paytm' => ['merchant_id', 'merchant_key'],
        'flutterwave' => ['secret_key', 'public_key'],
        'liqpay' => ['public_key', 'private_key'],
        'bkash' => ['app_key', 'app_secret', 'username', 'password'],
        'mercadopago' => ['access_token', 'public_key'],
    ];

    private const TEST_KEY_PREFIXES = [
        'stripe' => ['api_key', 'sk_test_', 'sk_live_'],
        'razor_pay' => ['api_key', 'rzp_test_', 'rzp_live_'],
        'paystack' => ['secret_key', 'sk_test_', 'sk_live_'],
        'flutterwave' => ['secret_key', 'FLWSECK_TEST', 'FLWSECK-'],
        'mercadopago' => ['access_token', 'TEST-', 'APP_USR-'],
    ];

    public function gateways(): array
    {
        return Setting::where('settings_type', 'payment_config')
            ->whereIn('key_name', self::GATEWAYS)
            ->get()
            ->sortBy(fn (Setting $setting) => array_search($setting->key_name, self::GATEWAYS))
            ->map(function (Setting $setting) {
                $mode = $setting->mode === 'live' ? 'live' : 'test';
                $values = (array) ($setting->{$mode . '_values'} ?? []);

                return [
                    'gateway' => $setting->key_name,
                    'mode' => $mode,
                    'active' => (int) ($values['status'] ?? 0) === 1,
                    'values' => $values,
                ];
            })
            ->values()
            ->all();
    }

    public function run(): array
    {
        return array_map(fn (array $gateway) => [
            'gateway' => $gateway['gateway'],
            'mode' => $gateway['mode'],
            'active' => $gateway['active'],
        ] + $this->check($gateway['gateway'], $gateway['mode'], (array) $gateway['values']), $this->gateways());
    }

    private function check(string $gateway, string $mode, array $values): array
    {
        foreach (self::REQUIRED[$gateway] as $field) {
            if (blank($values[$field] ?? null)) {
                return $this->result('not_set');
            }
        }

        if (in_array($gateway, ['senang_pay', 'paytm'], true)) {
            return $this->result('manual');
        }

        try {
            $result = $this->{'check' . str_replace('_', '', ucwords($gateway, '_'))}($values, $mode);
        } catch (Throwable $exception) {
            return $this->result('fail', mb_strimwidth($exception->getMessage(), 0, 300, '…'));
        }

        if ($result['state'] === 'pass' && $this->modeMismatch($gateway, $mode, $values)) {
            return $this->result('fail', $mode === 'live' ? 'test_key_in_live' : 'live_key_in_test');
        }

        return $result;
    }

    private function checkSslCommerz(array $values, string $mode): array
    {
        $host = $mode === 'live' ? 'https://securepay.sslcommerz.com' : 'https://sandbox.sslcommerz.com';
        $answer = $this->http()->get($host . '/validator/api/merchantTransIDvalidationAPI.php', [
            'tran_id' => 'credential-check',
            'store_id' => $values['store_id'],
            'store_passwd' => $values['store_password'],
            'format' => 'json',
        ])->json();

        return match ($answer['APIConnect'] ?? null) {
            'DONE' => $this->result('pass'),
            'INACTIVE' => $this->result('fail', 'store_inactive'),
            null => $this->result('fail', 'no_response'),
            default => $this->result('fail', 'rejected'),
        };
    }

    private function checkPaypal(array $values, string $mode): array
    {
        $host = $mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $response = $this->http()->asForm()
            ->withBasicAuth($values['client_id'], $values['client_secret'])
            ->post($host . '/v1/oauth2/token', ['grant_type' => 'client_credentials']);

        return $response->json('access_token')
            ? $this->result('pass')
            : $this->result('fail', $response->json('error_description') ?? $this->statusOf($response));
    }

    private function checkStripe(array $values): array
    {
        $response = $this->http()->withBasicAuth($values['api_key'], '')->get('https://api.stripe.com/v1/balance');

        if ($response->json('object') !== 'balance') {
            return $this->result('fail', $response->json('error.message') ?? $this->statusOf($response));
        }

        return str_starts_with((string) $values['published_key'], 'pk_')
            ? $this->result('pass')
            : $this->result('fail', 'stripe_published_key');
    }

    private function checkRazorPay(array $values): array
    {
        $response = $this->http()->withBasicAuth($values['api_key'], $values['api_secret'])
            ->get('https://api.razorpay.com/v1/orders', ['count' => 1]);

        return $response->json('entity') === 'collection'
            ? $this->result('pass')
            : $this->result('fail', $response->json('error.description') ?? $this->statusOf($response));
    }

    private function checkPaytabs(array $values): array
    {
        $response = $this->http()->withHeaders(['authorization' => $values['server_key']])
            ->post(rtrim($values['base_url'], '/') . '/payment/query', [
                'profile_id' => (int) $values['profile_id'],
                'tran_ref' => 'TST0000000000000',
            ]);

        if ($response->json() === null) {
            return $this->result('fail', $this->statusOf($response));
        }

        return (int) $response->json('code') === 1 || in_array($response->status(), [401, 403], true)
            ? $this->result('fail', $response->json('message') ?? $this->statusOf($response))
            : $this->result('pass');
    }

    private function checkPaystack(array $values): array
    {
        $response = $this->http()->withToken($values['secret_key'])->get('https://api.paystack.co/balance');

        return $response->json('status') === true
            ? $this->result('pass')
            : $this->result('fail', $response->json('message') ?? $this->statusOf($response));
    }

    private function checkPaymobAccept(array $values): array
    {
        $response = $this->http()->post('https://accept.paymob.com/api/auth/tokens', ['api_key' => $values['api_key']]);

        return $response->json('token')
            ? $this->result('pass')
            : $this->result('fail', $response->json('detail') ?? $this->statusOf($response));
    }

    private function checkFlutterwave(array $values): array
    {
        $response = $this->http()->withToken($values['secret_key'])->get('https://api.flutterwave.com/v3/balances');

        return $response->json('status') === 'success'
            ? $this->result('pass')
            : $this->result('fail', $response->json('message') ?? $this->statusOf($response));
    }

    private function checkLiqpay(array $values): array
    {
        $data = base64_encode(json_encode([
            'version' => 3,
            'public_key' => $values['public_key'],
            'action' => 'status',
            'order_id' => 'credential-check',
        ]));
        $signature = base64_encode(sha1($values['private_key'] . $data . $values['private_key'], true));

        $answer = $this->http()->asForm()->post('https://www.liqpay.ua/api/request', [
            'data' => $data,
            'signature' => $signature,
        ])->json();

        return match ($answer['err_code'] ?? $answer['code'] ?? null) {
            'payment_not_found', 'order_not_found' => $this->result('pass'),
            null => ($answer['result'] ?? null) === 'ok' ? $this->result('pass') : $this->result('fail', 'no_response'),
            default => $this->result('fail', (string) ($answer['err_code'] ?? $answer['code'])),
        };
    }

    private function checkBkash(array $values, string $mode): array
    {
        $host = $mode === 'live' ? 'https://tokenized.pay.bka.sh/v1.2.0-beta' : 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';
        $response = $this->http()
            ->withHeaders(['username' => $values['username'], 'password' => $values['password']])
            ->post($host . '/tokenized/checkout/token/grant', [
                'app_key' => $values['app_key'],
                'app_secret' => $values['app_secret'],
            ]);

        $answer = json_decode((string) preg_replace('/[\x00-\x1F]+/', ' ', $response->body()), true) ?? [];

        return ! empty($answer['id_token'])
            ? $this->result('pass')
            : $this->result('fail', $answer['statusMessage'] ?? $answer['msg'] ?? $this->statusOf($response));
    }

    private function checkMercadopago(array $values): array
    {
        $response = $this->http()->withToken($values['access_token'])->get('https://api.mercadopago.com/users/me');

        return $response->successful() && $response->json('id')
            ? $this->result('pass')
            : $this->result('fail', $response->json('message') ?? $this->statusOf($response));
    }

    private function modeMismatch(string $gateway, string $mode, array $values): bool
    {
        if (! isset(self::TEST_KEY_PREFIXES[$gateway])) {
            return false;
        }

        [$field, $testPrefix, $livePrefix] = self::TEST_KEY_PREFIXES[$gateway];
        $key = (string) ($values[$field] ?? '');

        return $mode === 'live' ? str_starts_with($key, $testPrefix) : str_starts_with($key, $livePrefix);
    }

    private function http(): PendingRequest
    {
        return Http::timeout(15)->acceptJson();
    }

    private function statusOf(Response $response): string
    {
        return $response->status() ? 'HTTP ' . $response->status() : 'no_response';
    }

    private function result(string $state, ?string $detail = null): array
    {
        return ['state' => $state, 'detail' => $detail];
    }
}
