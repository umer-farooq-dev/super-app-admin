<?php

namespace App\Http\Requests\Admin;

use App\Rules\ImageFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One "why choose us" card.
 *
 * `title` and `short_description` are required as **arrays** (one entry per locale), and the
 * default-locale entry being blank is **not** a rule: the controller checks it separately and
 * answers a Toastr rather than a field error. Preserved -- see doc section 53.
 */
class WhyChooseStoreRequest extends FormRequest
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
            'title' => 'required',
            'short_description' => 'required',
            'image' => ImageFile::rules('required'),
        ];
    }
}
