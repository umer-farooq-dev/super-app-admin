<?php

namespace Modules\VoicePack\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\VoicePack\Entities\VoicePack;

class VoicePackApiController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $language = $request->query('lang');
        $scope = $request->query('scope');

        $prompts = VoicePack::query()
            ->where('status', true)
            ->when($language, fn ($q) => $q->where('language', $language))
            ->when($scope, fn ($q) => $q->where('scope', $scope))
            ->orderBy('scope')
            ->orderBy('prompt_key')
            ->get()
            ->map(fn (VoicePack $item) => [
                'id' => $item->id,
                'prompt_key' => $item->prompt_key,
                'scope' => $item->scope,
                'language' => $item->language,
                'title' => $item->title,
                'audio_full_url' => $item->audio_full_url,
                'duration_sec' => $item->duration_sec,
                'version' => $item->version,
            ])
            ->values();

        return $this->responseFormatter(config('response.default_200'), [
            'language' => $language ?? 'all',
            'pack_version' => (int) ($prompts->max('version') ?? 0),
            'count' => $prompts->count(),
            'prompts' => $prompts,
        ]);
    }
}
