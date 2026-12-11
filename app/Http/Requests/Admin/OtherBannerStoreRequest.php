<?php

namespace App\Http\Requests\Admin;

use App\Rules\ImageFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Uploading one promotional banner.
 *
 * Only the image is validated; `key` carries no rule, which is the original -- the screens post a
 * fixed key per slot.
 */
class OtherBannerStoreRequest extends FormRequest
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
            'image' => ImageFile::rules('required'),
        ];
    }
}
