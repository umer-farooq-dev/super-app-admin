<?php

namespace App\Services\Auth;

use App\CentralLogics\Helpers;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class SocialLoginCheckService
{
    public const PASS = 'pass';

    public const FAIL = 'fail';

    public const NOT_SET = 'not_set';

    public const SKIPPED = 'skipped';

    private const GOOGLE_TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const FACEBOOK_TOKEN_URL = 'https://graph.facebook.com/oauth/access_token';

    private const APPLE_TOKEN_URL = 'https://appleid.apple.com/auth/token';

    private const APPLE_KEY_DIR = 'apple-login/';

    public function run(): array
    {
        $social = collect(Helpers::get_business_settings('social_login') ?? [])->keyBy('login_medium');
        $apple = (Helpers::get_business_settings('apple_login') ?? [])[0] ?? [];

        return [
            'google' => ['credentials' => $this->google($social->get('google', []))],
            'facebook' => ['credentials' => $this->facebook($social->get('facebook', []))],
            'apple' => $this->apple($apple),
        ];
    }

    private function google(array $config): array
    {
        if (empty($config['client_id']) || empty($config['client_secret'])) {
            return $this->result(self::NOT_SET);
        }

        $answer = $this->post(self::GOOGLE_TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => 'credential-check',
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => 'postmessage',
        ]);

        return $this->oauthResult($answer);
    }

    private function facebook(array $config): array
    {
        if (empty($config['client_id']) || empty($config['client_secret'])) {
            return $this->result(self::NOT_SET);
        }

        try {
            $answer = Http::timeout(10)->get(self::FACEBOOK_TOKEN_URL, [
                'client_id' => $config['client_id'],
                'client_secret' => $config['client_secret'],
                'grant_type' => 'client_credentials',
            ])->json();
        } catch (\Exception $exception) {
            return $this->result(self::FAIL, $exception->getMessage());
        }

        if (! empty($answer['access_token'])) {
            return $this->result(self::PASS);
        }

        return $this->result(self::FAIL, data_get($answer, 'error.message') ?? 'no_response');
    }

    private function apple(array $config): array
    {
        $key = $this->appleKey($config);
        $clients = [
            'web' => $config['client_id'] ?? null,
            'app' => $config['client_id_app'] ?? null,
        ];

        $pem = $key['pem'] ?? null;
        unset($key['pem']);

        return ['key' => $key] + array_map(fn ($clientId) => match (true) {
            empty($clientId) => $this->result(self::NOT_SET),
            $pem === null => $this->result(self::SKIPPED),
            default => $this->appleClient($config, $clientId, $pem),
        }, $clients);
    }

    private function appleKey(array $config): array
    {
        if (empty($config['service_file']) || empty($config['team_id']) || empty($config['key_id'])) {
            return $this->result(self::NOT_SET);
        }

        $path = storage_path('app/public/' . self::APPLE_KEY_DIR . $config['service_file']);

        if (! is_file($path)) {
            $onCloud = Helpers::getDisk() === 's3'
                && rescue(fn () => Storage::disk('s3')->exists(self::APPLE_KEY_DIR . $config['service_file']), false, false);

            return $this->result(self::FAIL, $onCloud ? 'key_on_cloud' : 'key_missing');
        }

        $pem = (string) file_get_contents($path);

        if (openssl_pkey_get_private($pem) === false) {
            return $this->result(self::FAIL, 'key_invalid');
        }

        return $this->result(self::PASS) + ['pem' => $pem];
    }

    private function appleClient(array $config, string $clientId, string $pem): array
    {
        try {
            $secret = JWT::encode([
                'iss' => $config['team_id'],
                'iat' => time(),
                'exp' => time() + 300,
                'aud' => 'https://appleid.apple.com',
                'sub' => $clientId,
            ], $pem, 'ES256', $config['key_id']);
        } catch (\Exception $exception) {
            return $this->result(self::FAIL, $exception->getMessage());
        }

        return $this->oauthResult($this->post(self::APPLE_TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => 'c' . bin2hex(random_bytes(16)) . '.0.' . bin2hex(random_bytes(2)) . '.' . bin2hex(random_bytes(20)),
            'client_id' => $clientId,
            'client_secret' => $secret,
        ]));
    }

    private function oauthResult(?array $answer): array
    {
        if ($answer === null) {
            return $this->result(self::FAIL, 'no_response');
        }

        if (in_array($answer['error'] ?? null, ['invalid_grant', 'redirect_uri_mismatch'], true)) {
            return $this->result(self::PASS);
        }

        return $this->result(self::FAIL, trim(($answer['error'] ?? '') . ': ' . ($answer['error_description'] ?? ''), ': ') ?: 'no_response');
    }

    private function post(string $url, array $form): ?array
    {
        try {
            return Http::asForm()->timeout(10)->post($url, $form)->json();
        } catch (\Exception $exception) {
            return null;
        }
    }

    private function result(string $state, ?string $detail = null): array
    {
        return ['state' => $state, 'detail' => $detail];
    }
}
