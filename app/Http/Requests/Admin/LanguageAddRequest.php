<?php

namespace App\Http\Requests\Admin;

use App\Services\System\LanguageService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding a locale (doc section 70).
 *
 * This endpoint had **no validation at all**, and `code` is concatenated straight into a
 * filesystem path:
 *
 *   - a blank `code` made `base_path('resources/lang/'.'')` already exist, so no directory was
 *     created, and the English file was then copied to `resources/lang/messages.php` -- outside
 *     every locale folder -- while the screen reported "Language Added!" and `system_language`
 *     gained a row with an empty code;
 *   - a `code` containing `../` wrote that copy wherever it pointed.
 *
 * Measured, both of them. The pattern is the same one `LanguageService::filePath()` already
 * refuses anything outside, so a code that fails here could never have been opened again anyway.
 *
 * `direction` was stored verbatim, including when it was absent (null), which the screens then
 * read back as `?? 'ltr'`. It is now required to be one of the two the UI offers.
 *
 * @property string code
 * @property string direction
 */
class LanguageAddRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:'.LanguageService::CODE_PATTERN],
            'direction' => ['required', 'in:ltr,rtl'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => translate('messages.Language code is required'),
            'code.regex' => translate('messages.Language code must be 2 to 10 letters, digits, dashes or underscores'),
            'direction.required' => translate('messages.Please select a text direction'),
            'direction.in' => translate('messages.Text direction must be ltr or rtl'),
        ];
    }
}
