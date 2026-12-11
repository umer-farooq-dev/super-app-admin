<?php

namespace App\Http\Requests\Panel\Vendor\Promotion;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class BannerUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * No `image` rule, matching the old controller: the edit form may be submitted without
     * replacing the picture, and the service keeps the existing one when none arrives.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'title' => 'required',
            'default_link' => 'max:255',
        ];
    }

    public function payload(mixed $storeId): array
    {
        return [
            'title' => $this->input('title'),
            'image' => $this->file('image'),
            'default_link' => $this->input('default_link'),
            'store_id' => $storeId,
            'translations' => [],
        ];
    }
}
