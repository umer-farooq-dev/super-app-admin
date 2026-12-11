<?php

namespace App\Http\Requests\Panel\Vendor\Promotion;

use App\Rules\ImageFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class BannerStoreRequest extends FormRequest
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
            'image' => ImageFile::rules('required'),
            'default_link' => 'max:255',
        ];
    }

    public function payload(mixed $store): array
    {
        return [
            'title' => $this->input('title'),
            'image' => $this->file('image'),
            'default_link' => $this->input('default_link'),
            'store_id' => $store->id,
            'zone_id' => $store->zone_id,
            'module_id' => $store->module_id,
            // The old controller created the banner without touching translations.
            'translations' => [],
        ];
    }
}
