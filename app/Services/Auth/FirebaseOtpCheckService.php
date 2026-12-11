<?php

namespace App\Services\Auth;

use App\Services\System\BusinessSettingService;
use Illuminate\Support\Facades\Http;

class FirebaseOtpCheckService
{
    private const PROJECT_URL = 'https://identitytoolkit.googleapis.com/v1/projects';

    private const VERIFY_URL = 'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPhoneNumber';

    private const VERIFY_REACHED = ['INVALID_SESSION_INFO', 'SESSION_EXPIRED', 'INVALID_CODE'];

    public function apiKey(): string
    {
        return (string) (app(BusinessSettingService::class)->value('firebase_web_api_key', false) ?? '');
    }

    public function run(): array
    {
        $key = $this->apiKey();
        $project = $this->call('get', self::PROJECT_URL . '?key=' . urlencode($key));

        if ($project === null || isset($project['error'])) {
            return [
                'key' => $this->result('fail', $this->errorOf($project)),
                'domains' => $this->result('skipped'),
                'verify' => $this->result('skipped'),
            ];
        }

        $verify = $this->call('post', self::VERIFY_URL . '?key=' . urlencode($key), [
            'sessionInfo' => 'credential-check',
            'code' => '000000',
        ]);
        $verifyError = (string) data_get($verify, 'error.message');
        $domains = $project['authorizedDomains'] ?? [];

        return [
            'key' => $this->result('pass', null, $project['projectId'] ?? null),
            'domains' => $domains ? $this->result('pass', null, implode(', ', $domains)) : $this->result('fail', 'no_domains'),
            'verify' => match (true) {
                $verify === null => $this->result('fail', 'no_response'),
                in_array(strtok($verifyError, ' :'), self::VERIFY_REACHED, true) => $this->result('pass'),
                str_starts_with($verifyError, 'OPERATION_NOT_ALLOWED') => $this->result('fail', 'phone_disabled'),
                default => $this->result('fail', $verifyError ?: 'no_response'),
            },
        ];
    }

    private function call(string $method, string $url, array $body = []): ?array
    {
        try {
            $response = $method === 'get'
                ? Http::timeout(10)->get($url)
                : Http::timeout(10)->post($url, $body);
        } catch (\Exception $exception) {
            return null;
        }

        return is_array($response->json()) ? $response->json() : null;
    }

    private function errorOf(?array $answer): string
    {
        return $answer === null ? 'no_response' : (string) (data_get($answer, 'error.message') ?: 'no_response');
    }

    private function result(string $state, ?string $detail = null, ?string $info = null): array
    {
        return ['state' => $state, 'detail' => $detail, 'info' => $info];
    }
}
