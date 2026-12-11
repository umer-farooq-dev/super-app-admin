<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. Deliberately NOT the API's
 * `App\Http\Requests\Vendor\Item\AddonAddRequest`, which extends `BaseRequest` and takes
 * `translations` as a JSON string. See the refactor doc §5 D2 and §6c.
 */
class AddonStoreRequest extends FormRequest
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
            'name' => 'required|array',
            'name.*' => 'max:191',
            'name.0' => 'required',
            'price' => 'required|numeric|between:0,999999999999.99',
            'category_id' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('messages.Name is required'),
            'name.0.required' => translate('Default name is required'),
        ];
    }

    public function payload(): array
    {
        return [
            'name' => $this->defaultName(),
            'price' => $this->input('price'),
            'addon_category_id' => $this->input('category_id'),
            'store_id' => Helpers::get_store_id(),
            'tax_ids' => $this->input('tax_ids') ?? [],
            // This form always posts its whole tax checkbox set, so an empty one means "none".
            'replace_taxes' => true,
            'translations' => $this->translationRows(),
        ];
    }

    public function defaultName(): mixed
    {
        return $this->input('name.'.array_search('default', (array) $this->input('lang', [])));
    }

    /**
     * Mirrors `TranslationService::addOrUpdate`, which the old controller called: `default` is
     * skipped, a filled value is written as-is, and an EMPTY value whose locale is the app's
     * current locale falls back to the default name.
     */
    public function translationRows(): array
    {
        $appLocale = str_replace('_', '-', app()->getLocale());
        $default = $this->defaultName();
        $rows = [];

        foreach ((array) $this->input('lang', []) as $index => $locale) {
            if ($locale === 'default') {
                continue;
            }

            $value = $this->input('name.'.$index);

            if ($appLocale === $locale && ! $value) {
                $rows[] = ['locale' => $locale, 'key' => 'name', 'value' => $default];
            } elseif ($value) {
                $rows[] = ['locale' => $locale, 'key' => 'name', 'value' => $value];
            }
        }

        return $rows;
    }
}
