<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use App\Support\Cache\ApiCache;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\AI\app\Exceptions\AIServiceException;
use Modules\AI\app\Services\Products\Action\AiUsageService;
use Modules\Rental\Http\Requests\Admin\VehicleAi\ImageAnalysisRequest;
use Modules\Rental\Http\Requests\Admin\VehicleAi\TextSectionRequest;
use Modules\Rental\Http\Requests\Admin\VehicleAi\TitleSuggestionsRequest;
use Modules\Rental\Http\Requests\Admin\VehicleAi\VehicleAiRequest;
use Modules\Rental\Services\AI\VehicleAiService;

/**
 * The vehicle form's AI assistant, for both panels: one controller, with the admin's buttons
 * unmetered and the provider's spending its store's quota.
 *
 * `AiUsageService` (Modules/AI) holds the quota: it is the same two business settings and the same
 * two `store_configs` counters the product assistant meters, and this screen had its own copy of
 * the arithmetic. Its section message is keyed without the `messages.` prefix, which `translate()`
 * strips anyway, so the sentence the provider sees is unchanged.
 */
class VehicleAiController extends Controller
{
    private VehicleAiService $ai;

    public function __construct(private readonly AiUsageService $usage)
    {
        $this->ai = new VehicleAiService();

        if (function_exists('getEnvMode') && getEnvMode() == 'demo') {
            $ip = request()->header('x-forwarded-for');
            $cacheKey = 'restricted_ip_' . $ip;
            $hits = (int) ApiCache::get('demo_throttle', $cacheKey, 0);
            if ($hits >= 10) {
                abort(403, translate('Demo mode allows limited uses of this feature, then it is disabled.') . ' ' . translate('Usage limit') . ': 10');
            }
            ApiCache::put('demo_throttle', $cacheKey, $hits + 1);
        }
    }

    public function generateTitleSuggestions(TitleSuggestionsRequest $request): JsonResponse
    {
        if ($blocked = $this->quotaBlock($request)) {
            return $blocked;
        }

        try {
            $titles = $this->ai->titleSuggestions($request->keywords(), $request->langCode());
            if (empty($titles)) {
                return $this->emptyResultResponse();
            }

            $this->recordUse($request);

            return response()->json(['data' => ['titles' => $titles]]);
        } catch (\Throwable $e) {
            return $this->failureResponse($e);
        }
    }

    public function analyzeImage(ImageAnalysisRequest $request): JsonResponse
    {
        if ($blocked = $this->quotaBlock($request)) {
            return $blocked;
        }

        try {
            $file = $request->file('image');
            $mime = $file->getMimeType() ?: 'image/jpeg';
            $dataUri = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file->getRealPath()));

            $data = $this->ai->imageAnalysis($dataUri, $request->langCode());
            if (empty($data)) {
                return $this->emptyResultResponse();
            }

            $this->recordUse($request);

            return response()->json(['data' => $data]);
        } catch (\Throwable $e) {
            return $this->failureResponse($e);
        }
    }

    public function titleAutoFill(TextSectionRequest $request): JsonResponse
    {
        return $this->runTextSection($request, function ($name, $desc, $lang) {
            $title = $this->ai->title($name, $lang);

            return $title !== null ? ['title' => $title] : null;
        });
    }

    public function generateDescription(TextSectionRequest $request): JsonResponse
    {
        return $this->runTextSection($request, function ($name, $desc, $lang) {
            $description = $this->ai->description($name, $lang);

            return $description !== null ? ['description' => $description] : null;
        });
    }

    public function vehicleInfoAutoFill(TextSectionRequest $request): JsonResponse
    {
        return $this->runTextSection($request, fn ($name, $desc, $lang) => $this->ai->vehicleInfo($name, $desc, $lang));
    }

    public function pricingAutoFill(TextSectionRequest $request): JsonResponse
    {
        return $this->runTextSection($request, fn ($name, $desc, $lang) => $this->ai->pricing($name, $desc, $lang));
    }

    public function tagsAutoFill(TextSectionRequest $request): JsonResponse
    {
        return $this->runTextSection($request, function ($name, $desc, $lang) {
            $tags = $this->ai->tags($name, $desc, $lang);

            return ! empty($tags) ? ['tags' => $tags] : null;
        });
    }

    public function seoAutoFill(TextSectionRequest $request): JsonResponse
    {
        return $this->runTextSection($request, fn ($name, $desc, $lang) => $this->ai->seo($name, $desc, $lang));
    }

    private function runTextSection(TextSectionRequest $request, callable $generate): JsonResponse
    {
        if ($blocked = $this->quotaBlock($request)) {
            return $blocked;
        }

        try {
            $data = $generate($request->vehicleName(), $request->vehicleDescription(), $request->langCode());
            if (empty($data)) {
                return $this->emptyResultResponse();
            }

            $this->recordUse($request);

            return response()->json(['data' => $data]);
        } catch (\Throwable $e) {
            return $this->failureResponse($e);
        }
    }

    /**
     * 403 when this store has spent its quota for the kind of generation asked for.
     *
     * No store (an admin request, or a vendor at the Business level with none selected) means no
     * quota to spend: `limitMessage()` returns null for a null id, as the inline check did.
     */
    private function quotaBlock(VehicleAiRequest $request): ?JsonResponse
    {
        if (! $request->quotaApplies()) {
            return null;
        }

        $message = $this->usage->limitMessage(StoreContext::id(), $request->metersAgainst());

        return $message ? response()->json(['message' => $message], 403) : null;
    }

    /** Counted only once the generator actually produced something. */
    private function recordUse(VehicleAiRequest $request): void
    {
        if (! $request->quotaApplies()) {
            return;
        }

        $this->usage->recordUsage(StoreContext::id(), $request->metersAgainst(), 1, 1);
    }

    private function emptyResultResponse(): JsonResponse
    {
        return response()->json(['message' => translate('messages.AI failed to generate a result please try again')], 422);
    }

    /**
     * An `AIServiceException` already carries a sentence meant for the user (no API key, the
     * service unreachable, the provider's own error with the key masked), so it is passed on:
     * replacing it with the generic line left a vendor with no way to tell a missing key from a
     * bad image. Anything else stays generic, since its message may be internal.
     */
    private function failureResponse(\Throwable $e): JsonResponse
    {
        info('Vehicle AI generation failed: ' . $e->getMessage());

        $message = $e instanceof AIServiceException
            ? $e->getMessage()
            : translate('messages.AI failed to generate a result please try again');

        return response()->json(['message' => $message], 422);
    }
}
