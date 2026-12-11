<?php

namespace Modules\Rental\Http\Requests\Admin\VehicleAi;

use App\CentralLogics\Helpers;
use App\Http\Requests\BaseRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\AI\app\Core\AiModule;

/**
 * Shared shape of the vehicle AI endpoints, which one controller serves to both panels.
 *
 * `authorize()` carries the "is OpenAI configured" gate because the screens answer 403 for it
 * *before* they look at the input: a FormRequest validates after authorisation, so putting the
 * check here keeps that order. The same check used to open all eight actions.
 */
abstract class VehicleAiRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return AiModule::isOpenAiConfigured();
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(
            response()->json(['message' => translate('messages.AI assistant is not configured')], 403)
        );
    }

    /**
     * Whose AI quota this generation spends, and only for the panel that has one.
     *
     * The admin's buttons post `requestType=admin` and are not metered; the provider's post
     * `vendor` for a text section and `image` for the photo analyser. A text request may not spend
     * the image quota, nor the reverse, so the type has to match the action -- which is why this
     * is declared per request class rather than read straight off the input.
     */
    abstract public function metersAgainst(): ?string;

    public function quotaApplies(): bool
    {
        return $this->input('requestType') === $this->metersAgainst();
    }

    public function langCode(): string
    {
        return $this->input('langCode') ?: (Helpers::system_default_language() ?: 'en');
    }
}
