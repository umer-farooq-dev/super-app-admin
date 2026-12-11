<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The three title/subtitle pairs on the video section.
 *
 * Only index `0` of each array is required -- the default locale. The other locales are optional,
 * which is why there is no `.*` rule here.
 */
class VideoContentStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'content1_title.0' => 'required',
            'content1_subtitle.0' => 'required',
            'content2_title.0' => 'required',
            'content2_subtitle.0' => 'required',
            'content3_title.0' => 'required',
            'content3_subtitle.0' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'content1_title.0.required' => translate('messages.Content').' 1: '.translate('messages.Default title is required'),
            'content1_subtitle.0.required' => translate('messages.Content').' 1: '.translate('messages.Default subtitle is required'),
            'content2_title.0.required' => translate('messages.Content').' 2: '.translate('messages.Default title is required'),
            'content2_subtitle.0.required' => translate('messages.Content').' 2: '.translate('messages.Default subtitle is required'),
            'content3_title.0.required' => translate('messages.Content').' 3: '.translate('messages.Default title is required'),
            'content3_subtitle.0.required' => translate('messages.Content').' 3: '.translate('messages.Default subtitle is required'),
        ];
    }
}
