<?php

namespace App\Services\Payment;

use App\CentralLogics\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\Setting;
use App\Services\BaseService;
use App\Services\System\BusinessSettingService;
use App\Traits\Payment\PaymentGatewayTrait;
use App\Models\OfflinePaymentMethod;

class SettingService extends BaseService
{
    use PaymentGatewayTrait;

    /** The five SMS gateways the admin screen knows about, in its own order. */
    public const SMS_GATEWAYS = ['twilio', 'nexmo', '2factor', 'msg91', 'alphanet_sms'];

    /** The admin screen's rows: the configured gateway first, then the rest. */
    /**
     * The gateways the admin payment screen lists and counts. The panel repeated this list
     * verbatim in two places -- a gateway added to one and not the other would have been counted
     * but not shown, or shown but not counted.
     */
    private const DIGITAL_GATEWAYS = [
        'ssl_commerz', 'paypal', 'stripe', 'razor_pay', 'senang_pay', 'paytabs', 'paystack',
        'paymob_accept', 'paytm', 'flutterwave', 'liqpay', 'bkash', 'mercadopago',
    ];

    /** The payment_config rows for those gateways, as a builder the caller can filter further. */
    public function digitalGatewayQuery(): mixed
    {
        return Setting::whereIn('settings_type', ['payment_config'])
            ->whereIn('key_name', self::DIGITAL_GATEWAYS);
    }

    public function activeDigitalGatewayCount(): int
    {
        return $this->digitalGatewayQuery()->where('is_active', 1)->count();
    }

    /** One gateway's saved config, or null if it has never been configured. */
    public function paymentConfigFor(string $gateway): ?Setting
    {
        return Setting::where('key_name', $gateway)->where('settings_type', 'payment_config')->first();
    }

    /** The row a gateway save is about to write, created in memory if it does not exist. */
    public function paymentConfigRowForWrite(string $gateway): Setting
    {
        return Setting::firstOrNew(['key_name' => $gateway, 'settings_type' => 'payment_config']);
    }

    public function adminSmsGatewayRows(): mixed
    {
        return Setting::where('settings_type', 'sms_config')
            ->whereIn('key_name', self::SMS_GATEWAYS)
            ->orderByDesc('is_active')
            ->get() ?? [];
    }

    /** The one gateway whose stored credentials say `status == 1`, or null. */
    public function activeSmsGateway(): mixed
    {
        return Setting::where('settings_type', 'sms_config')
            ->whereIn('key_name', self::SMS_GATEWAYS)
            ->get()
            ->first(fn ($row) => (int) ($row->live_values['status'] ?? 0) === 1);
    }

    /**
     * Where the Gateways addon's own SMS setup page lives, if it is installed.
     *
     * Walks `config('addon_admin_routes')` for the entry named `sms_setup`. Answers `''` when the
     * addon is absent, which is what the blade checks for.
     */
    public function smsSetupAddonUrl(): string
    {
        foreach (config('addon_admin_routes') ?? [] as $group) {
            foreach ($group as $route) {
                if (($route['name'] ?? null) === 'sms_setup') {
                    return $route['url'] ?? '';
                }
            }
        }

        return '';
    }

    /**
     * The per-gateway credential payload the admin form posts.
     *
     * Each gateway takes a different set of fields, and the sets are the originals -- `nexmo` reads
     * a `token` the others do not, `msg91` has no `otp_template`, `2factor` defaults its template
     * to `'Your OTP is: #OTP#'`. Answers **null** for a gateway it does not know, which is how the
     * caller refuses rather than writing a credential row with no credentials (doc section 54.1).
     */
    public function smsCredentialPayload(string $gateway, array $input): ?array
    {
        return match ($gateway) {
            'twilio' => [
                'status' => $input['status'] ?? null,
                'sid' => $input['sid'] ?? null,
                'messaging_service_sid' => $input['messaging_service_sid'] ?? null,
                'token' => $input['token'] ?? null,
                'from' => $input['from'] ?? null,
                'otp_template' => $input['otp_template'] ?? null,
            ],
            'nexmo' => [
                'status' => $input['status'] ?? null,
                'api_key' => $input['api_key'] ?? null,
                'api_secret' => $input['api_secret'] ?? null,
                'token' => $input['token'] ?? null,
                'from' => $input['from'] ?? null,
                'otp_template' => $input['otp_template'] ?? null,
            ],
            '2factor' => [
                'status' => $input['status'] ?? null,
                'api_key' => $input['api_key'] ?? null,
                'otp_template' => $input['otp_template'] ?? 'Your OTP is: #OTP#',
            ],
            'msg91' => [
                'status' => $input['status'] ?? null,
                'template_id' => $input['template_id'] ?? null,
                'auth_key' => $input['auth_key'] ?? null,
            ],
            'alphanet_sms' => [
                'status' => $input['status'] ?? null,
                'api_key' => $input['api_key'] ?? null,
                'sender_id' => $input['sender_id'] ?? null,
                'otp_template' => $input['otp_template'] ?? null,
            ],
            default => null,
        };
    }

    /**
     * Save one gateway's credentials, and switch the others off when this one is being switched on.
     *
     * `$live` is `isset($input['status'])` in the original -- **the key being present, not its
     * value** -- so posting `status = 0` has always written `mode = live` and `is_active = 1`. That
     * is preserved here and recorded as **D-8**; it is a behaviour bug, not a refactor question.
     */
    public function saveSmsGateway(string $gateway, array $credentials, array $input): void
    {
        $live = isset($input['status']);

        $payload = json_encode(array_merge(
            ['gateway' => $gateway, 'mode' => $live ? 'live' : 'test'],
            $credentials
        ));

        DB::table('addon_settings')->updateOrInsert(
            ['key_name' => $gateway, 'settings_type' => 'sms_config'],
            [
                'key_name' => $gateway,
                'live_values' => $payload,
                'test_values' => $payload,
                'settings_type' => 'sms_config',
                'mode' => $live ? 'live' : 'test',
                'is_active' => $live ? 1 : 0,
            ]
        );

        if (($input['status'] ?? null) != 1) {
            return;
        }

        foreach (self::SMS_GATEWAYS as $other) {
            if ($other === $gateway) {
                continue;
            }

            $row = Setting::where(['key_name' => $other, 'settings_type' => 'sms_config'])->first();

            if (! $row) {
                continue;
            }

            $values = $row->live_values;
            $values['status'] = 0;

            Setting::where(['key_name' => $other, 'settings_type' => 'sms_config'])->update([
                'live_values' => $values,
                'test_values' => $values,
                'is_active' => 0,
            ]);
        }
    }

    public function hasActiveSmsGateway(): bool
    {
        return collect($this->smsGatewayConfigs())->contains(fn ($config) => ($config['status'] ?? 0) == 1);
    }

    public function smsGatewayConfigs(): array
    {
        return Setting::where('settings_type', 'sms_config')
            ->pluck('live_values', 'key_name')
            ->all();
    }

    /**
     * The gateway list the vendor wallet screens show.
     *
     * Deliberately NOT `getActiveGateways()` below, which the storefront and the API use: that one
     * returns nothing at all when digital payment is switched off, keeps gateways whose stored
     * credentials are inactive, and adds a `gateway_image_full_url`. The wallet screens have always
     * listed only gateways whose credentials say `status == 1` and have never checked the digital
     * payment switch. Changing either would change which buttons a vendor sees, so the two stay
     * separate.
     */
    public function getConfiguredGateways(): array
    {
        if (! Schema::hasTable('addon_settings')) {
            return [];
        }

        $publishedStatus = 0;
        $paymentPublishedStatus = config('get_payment_publish_status');

        if (isset($paymentPublishedStatus[0]['is_published'])) {
            $publishedStatus = $paymentPublishedStatus[0]['is_published'];
        }

        $methods = DB::table('addon_settings')
            ->where('is_active', 1)
            ->where('settings_type', 'payment_config')
            ->when($publishedStatus == 0, fn ($query) => $query->whereIn('key_name', [
                'ssl_commerz', 'paypal', 'stripe', 'razor_pay', 'senang_pay', 'paytabs', 'paystack',
                'paymob_accept', 'paytm', 'flutterwave', 'liqpay', 'bkash', 'mercadopago',
            ]))
            ->get();

        $credentials = (env('APP_ENV') == 'live' ? 'live' : 'test').'_values';
        $gateways = [];

        foreach ($methods as $method) {
            $credentialsData = json_decode($method->$credentials);
            $additionalData = json_decode($method->additional_data);

            if ($credentialsData->status == 1) {
                $gateways[] = [
                    'gateway' => $method->key_name,
                    'gateway_title' => $additionalData?->gateway_title,
                    'gateway_image' => $additionalData?->gateway_image,
                ];
            }
        }

        return $gateways;
    }

    public function getActiveGateways(): array
    {

        if (! Schema::hasTable('addon_settings')) {
            return [];
        }

        $digital_payment = Helpers::get_business_settings('digital_payment');
        if ($digital_payment && $digital_payment['status'] == 0) {
            return [];
        }

        $published_status = 0;
        $payment_published_status = config('get_payment_publish_status');
        if (isset($payment_published_status[0]['is_published'])) {
            $published_status = $payment_published_status[0]['is_published'];
        }

        if ($published_status == 1) {
            $methods = DB::table('addon_settings')->where('is_active', 1)->where('settings_type', 'payment_config')->get();
            $env = env('APP_ENV') == 'live' ? 'live' : 'test';
            $credentials = $env.'_values';

        } else {
            $methods = DB::table('addon_settings')->where('is_active', 1)->whereIn('settings_type', ['payment_config'])->whereIn('key_name', ['ssl_commerz', 'paypal', 'stripe', 'razor_pay', 'senang_pay', 'paytabs', 'paystack', 'paymob_accept', 'paytm', 'flutterwave', 'liqpay', 'bkash', 'mercadopago'])->get();
            $env = env('APP_ENV') == 'live' ? 'live' : 'test';
            $credentials = $env.'_values';

        }

        $data = [];
        foreach ($methods as $method) {
            $credentialsData = json_decode($method->$credentials);
            $additional_data = json_decode($method->additional_data);
            $data[] = [
                'gateway' => $method->key_name,
                'gateway_title' => $additional_data?->gateway_title,
                'gateway_image' => $additional_data?->gateway_image,
                'gateway_image_full_url' => Helpers::get_full_url('payment_modules/gateway_image', $additional_data?->gateway_image, $additional_data?->storage ?? 'public'),
            ];
        }

        return $data;

    }

    /**
     * Whether every active gateway can take this currency, or the first one that cannot.
     *
     * The body is `Helpers::checkCurrency()` moved here verbatim (doc section 118), which now
     * delegates to it. Two `self::` hops were rewritten to their real owners and nothing else
     * changed: `get_business_settings()` to `BusinessSettingService::value()`, and
     * `getActivePaymentGateways()` to this class's own `getActiveGateways()` -- which is what the
     * helper delegated to anyway.
     *
     * `getPaymentGatewaySupportedCurrencies()` stays a `self::` call: it lives on
     * `PaymentGatewayTrait`, a ~600-line static table of gateway/currency pairs, now mixed into
     * this class exactly as it was into `Helpers`.
     *
     * The return type is deliberately mixed, as it was: `true` when the currency is fine, and the
     * offending **gateway name** when it is not, so callers can name it in the message.
     */
    public function checkCurrency($data, $type = null)
    {

        $digital_payment = app(BusinessSettingService::class)->value('digital_payment');

        if ($digital_payment && $digital_payment['status'] == 1) {
            if ($type === null) {
                if (is_array($this->getActiveGateways())) {
                    foreach ($this->getActiveGateways() as $payment_gateway) {

                        if (! empty(self::getPaymentGatewaySupportedCurrencies($payment_gateway['gateway'])) && ! array_key_exists($data, self::getPaymentGatewaySupportedCurrencies($payment_gateway['gateway']))) {
                            return $payment_gateway['gateway'];
                        }
                    }
                }
            } elseif ($type == 'payment_gateway') {
                $currency = app(BusinessSettingService::class)->value('currency');
                if (! empty(self::getPaymentGatewaySupportedCurrencies($data)) && ! array_key_exists($currency, self::getPaymentGatewaySupportedCurrencies($data))) {
                    return $data;
                }
            }
        }

        return true;
    }

    /** How many offline payment methods are switched on. */
    public function activeOfflineMethodCount()
    {
        return \App\Models\OfflinePaymentMethod::where('status', 1)->count();
    }
}
