<?php

namespace Modules\AI\app\Core\Engines;

use Modules\AI\app\Core\Contracts\AIEngineInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\AI\app\Exceptions\AIServiceException;


class OpenAIEngine implements AIEngineInterface
{
    public const MODEL = 'gpt-4o';

    public function boot(): void
    {
    }

    public function core($prompt, $imageUrl = null): string
    {
        if (empty(config('openai.api_key'))) {
            throw new AIServiceException(translate('The AI service is not configured. Please add a valid OpenAI API key.'));
        }

        $content = [['type' => 'text', 'text' => $prompt]];

        if (!empty($imageUrl)) {
            $content[] = [
                'type' => 'image_url',
                'image_url' => ['url' => $imageUrl],
            ];
        }

        try {
            $response = Http::withToken(config('openai.api_key'))
                ->when(config('openai.organization'), fn ($http, $organization) => $http->withHeaders(['OpenAI-Organization' => $organization]))
                ->timeout((int) config('openai.request_timeout', 60))
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => self::MODEL,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => $content,
                        ],
                    ],
                    'temperature' => 0.3,
                ]);
        } catch (ConnectionException) {
            throw new AIServiceException(translate('Could not reach the AI service. Please check your connection and try again.'));
        }

        if ($response->failed()) {
            throw new AIServiceException(translate('The AI service could not process your request') . ': ' . $this->errorMessage($response));
        }

        $message = $response->json('choices.0.message.content');

        if (! is_string($message) || $message === '') {
            throw new AIServiceException(translate('The AI service returned an empty response. Please try again later.'));
        }

        return $message;
    }

    private function errorMessage(Response $response): string
    {
        $message = $response->json('error.message') ?? $response->reason();

        return preg_replace('/sk-[A-Za-z0-9_*\-]+/', 'sk-***', (string) $message);
    }


}


