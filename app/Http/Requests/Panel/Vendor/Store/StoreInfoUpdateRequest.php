<?php

namespace App\Http\Requests\Panel\Vendor\Store;

use App\CentralLogics\Helpers;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The store's own name / address / contact / imagery form.
 *
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class StoreInfoUpdateRequest extends FormRequest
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
            'name' => 'required',
            'name.0' => 'required',
            'address' => 'nullable|max:1000',
            'contact' => PhoneNumber::rules('required', 'stores,phone,'.Helpers::get_store_id()),
        ];
    }

    public function messages(): array
    {
        return [
            'f_name.required' => translate('messages.First name is required'),
            'name.0.required' => translate('Default name is required'),
        ];
    }

    /**
     * The form posts parallel arrays: `lang[]` holds locale codes and `name[]`/`address[]` hold
     * the value at the same index. The entry whose locale is the literal `default` supplies the
     * store's own columns; the rest become translation rows.
     */
    public function payload(): array
    {
        $index = $this->defaultIndex();

        return [
            'name' => $this->input('name.'.$index),
            'address' => $this->input('address.'.$index),
            'phone' => $this->input('contact'),
            'logo_file' => $this->file('image'),
            'cover_photo_file' => $this->file('photo'),
            // The panel form carries no meta image; null leaves the stored one alone.
            'meta_image_file' => null,
        ];
    }

    /**
     * Mirrors the old controller's branches exactly: the `default` entry is never written as a
     * translation, a filled value is written as-is, and an EMPTY value whose locale happens to be
     * the app's current locale falls back to the store's own column rather than being skipped.
     */
    public function translationRows(mixed $defaultName, mixed $defaultAddress): array
    {
        $appLocale = str_replace('_', '-', app()->getLocale());
        $rows = [];

        foreach ((array) $this->input('lang', []) as $index => $locale) {
            if ($locale === 'default') {
                continue;
            }

            foreach (['name' => $defaultName, 'address' => $defaultAddress] as $key => $fallback) {
                $value = $this->input($key.'.'.$index);

                if ($appLocale === $locale && ! $value) {
                    $rows[] = ['locale' => $locale, 'key' => $key, 'value' => $fallback];
                } elseif ($value) {
                    $rows[] = ['locale' => $locale, 'key' => $key, 'value' => $value];
                }
            }
        }

        return $rows;
    }

    private function defaultIndex(): int|string
    {
        return array_search('default', (array) $this->input('lang', []));
    }
}
