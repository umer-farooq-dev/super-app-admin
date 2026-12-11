<?php

namespace App\Services\Auth;

use App\CentralLogics\Helpers;
use Gregwar\Captcha\CaptchaBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use RuntimeException;
use Throwable;

class RecaptchaService
{
    public const PASSED = 'passed';

    public const FAILED = 'failed';

    public const UNAVAILABLE = 'unavailable';

    private const CONFIGURATION_ERRORS = [
        'missing-input-secret',
        'invalid-input-secret',
        'invalid-keys',
        'bad-request',
        'browser-error',
    ];

    private const SITEVERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    private const VERDICT_CACHE_KEY = 'recaptcha_verdict_for_site_key';

    private const VERIFIED_CACHE_KEY = 'recaptcha_verified_site_key';

    private const VERDICT_TTL_SECONDS = 43200;

    public function settings(): ?array
    {
        $settings = Helpers::get_business_settings('recaptcha');

        return is_array($settings) ? $settings : null;
    }

    public function isEnabled(): bool
    {
        $settings = $this->settings();
        if (!$settings || (int) ($settings['status'] ?? 0) !== 1) {
            return false;
        }

        $siteKey = (string) ($settings['site_key'] ?? '');
        if ($siteKey === '' || (string) ($settings['secret_key'] ?? '') === '') {
            return false;
        }

        return Cache::get(self::VERDICT_CACHE_KEY) !== $siteKey;
    }

    public function viewData(?CaptchaBuilder $builder = null, string $inputClass = 'form-control'): array
    {
        if (!$builder) {
            $builder = new CaptchaBuilder;
            $builder->build();
            Session::put('six_captcha', $builder->getPhrase());
        }

        $enabled = $this->isEnabled();

        return [
            'google_enabled' => $enabled,
            'site_key' => $enabled ? (string) ($this->settings()['site_key'] ?? '') : null,
            'image' => $builder->inline(),
            'prefill' => isCaptchaAutofillMode() ? (string) Session::get('six_captcha') : '',

            'input_class' => trim($inputClass . ' captcha-field__input'),
            'preflight' => $enabled && $this->needsPreflight(),
        ];
    }

    public function verify(?string $token, ?string $ip = null): string
    {
        $secret = (string) ($this->settings()['secret_key'] ?? '');
        if ($secret === '') {
            return self::UNAVAILABLE;
        }

        if (!$token) {
            return self::FAILED;
        }

        try {
            $response = Http::asForm()->timeout(8)->post(self::SITEVERIFY_URL, [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $ip ?? '',
            ]);
        } catch (Throwable $e) {
            report($e);

            return self::UNAVAILABLE;
        }

        if (!$response->successful()) {
            return self::UNAVAILABLE;
        }

        if ($response->json('success') === true) {
            return self::PASSED;
        }

        $codes = $response->json('error-codes');
        $codes = is_array($codes) ? $codes : [];

        if (array_intersect($codes, self::CONFIGURATION_ERRORS)) {
            report(new RuntimeException('reCAPTCHA is misconfigured: ' . implode(', ', $codes)));

            return self::UNAVAILABLE;
        }

        return self::FAILED;
    }

    public function diagnose(?string $token, ?string $ip = null): ?array
    {
        try {
            $answer = Http::asForm()->timeout(8)->post(self::SITEVERIFY_URL, [
                'secret' => (string) ($this->settings()['secret_key'] ?? ''),
                'response' => (string) $token,
                'remoteip' => $ip ?? '',
            ])->json();
        } catch (Throwable $e) {
            return null;
        }

        if (! is_array($answer)) {
            return null;
        }

        return [
            'success' => ($answer['success'] ?? false) === true,
            'codes' => is_array($answer['error-codes'] ?? null) ? $answer['error-codes'] : [],
            'hostname' => $answer['hostname'] ?? null,
            'score' => $answer['score'] ?? null,
            'action' => $answer['action'] ?? null,
        ];
    }

    public function guard(Request $request): ?string
    {
        if ($this->isEnabled() && !$request->input('set_default_captcha')) {
            $verdict = $this->verify($request->input('g-recaptcha-response'), $request->ip());

            if ($verdict === self::UNAVAILABLE) {
                $this->fallBackToBuiltIn();

                return translate('reCAPTCHA is not set up correctly for this site. Please use the captcha below.');
            }

            return $verdict === self::FAILED ? translate('ReCaptcha Failed') : null;
        }

        $expected = (string) Session::get('six_captcha');
        $given = (string) $request->input('custome_recaptcha');

        if ($expected === '' || strtolower($expected) !== strtolower($given)) {
            return translate('reCAPTCHA failed');
        }

        return null;
    }

    public function fallBackToBuiltIn(): void
    {
        $siteKey = (string) ($this->settings()['site_key'] ?? '');
        if ($siteKey !== '') {
            Cache::put(self::VERDICT_CACHE_KEY, $siteKey, self::VERDICT_TTL_SECONDS);
        }
    }

    public function clearVerdict(): void
    {
        Cache::forget(self::VERDICT_CACHE_KEY);
        Cache::forget(self::VERIFIED_CACHE_KEY);
    }

    public function needsPreflight(): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        return Cache::get(self::VERIFIED_CACHE_KEY) !== (string) ($this->settings()['site_key'] ?? '');
    }

    public function markVerified(): void
    {
        $siteKey = (string) ($this->settings()['site_key'] ?? '');
        if ($siteKey !== '') {
            Cache::put(self::VERIFIED_CACHE_KEY, $siteKey, self::VERDICT_TTL_SECONDS);
        }
    }
}
