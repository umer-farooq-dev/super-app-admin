<?php

namespace App\Services\System;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\AI\app\Core\Engines\OpenAIEngine;
use Throwable;

class OpenAICheckService
{
    private const API_URL = 'https://api.openai.com/v1';

    public function model(): string
    {
        return class_exists(OpenAIEngine::class) ? OpenAIEngine::MODEL : 'gpt-4o';
    }

    public function hasKey(): bool
    {
        return ! empty(config('openai.api_key'));
    }

    public function run(): array
    {
        $key = $this->call(fn (PendingRequest $http) => $http->get(self::API_URL . '/models'));

        if (! $key['ok']) {
            return [
                'key' => $this->result('fail', $key['error']),
                'model' => $this->result('skipped'),
                'credit' => $this->result('skipped'),
            ];
        }

        $model = $this->call(fn (PendingRequest $http) => $http->get(self::API_URL . '/models/' . $this->model()));

        if (! $model['ok']) {
            return [
                'key' => $this->result('pass'),
                'model' => $this->result('fail', $model['code'] === 'model_not_found' ? 'model_not_found' : $model['error']),
                'credit' => $this->result('skipped'),
            ];
        }

        $completion = $this->call(fn (PendingRequest $http) => $http->post(self::API_URL . '/chat/completions', [
            'model' => $this->model(),
            'messages' => [['role' => 'user', 'content' => 'Reply with OK.']],
            'max_tokens' => 1,
        ]));

        return [
            'key' => $this->result('pass'),
            'model' => $this->result('pass'),
            'credit' => $completion['ok']
                ? $this->result('pass')
                : $this->result('fail', in_array($completion['code'], ['insufficient_quota', 'rate_limit_exceeded'], true) ? $completion['code'] : $completion['error']),
        ];
    }

    private function call(callable $send): array
    {
        try {
            $response = $send($this->http());
        } catch (Throwable $exception) {
            return ['ok' => false, 'code' => null, 'error' => 'no_response'];
        }

        return [
            'ok' => $response->successful(),
            'code' => $response->json('error.code'),
            'error' => $response->successful() ? null : $this->errorOf($response),
        ];
    }

    private function http(): PendingRequest
    {
        return Http::withToken((string) config('openai.api_key'))
            ->when(config('openai.organization'), fn ($http, $organization) => $http->withHeaders(['OpenAI-Organization' => $organization]))
            ->timeout(20);
    }

    private function errorOf(Response $response): string
    {
        $message = (string) ($response->json('error.message') ?? ('HTTP ' . $response->status()));

        return preg_replace('/sk-[A-Za-z0-9_*\-]+/', 'sk-***', $message);
    }

    private function result(string $state, ?string $detail = null): array
    {
        return ['state' => $state, 'detail' => $detail];
    }
}
