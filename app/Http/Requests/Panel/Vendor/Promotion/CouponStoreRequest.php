<?php

namespace App\Http\Requests\Panel\Vendor\Promotion;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. Deliberately NOT the API's
 * `App\Http\Requests\Vendor\Promotion\CouponStoreRequest`: that one extends `BaseRequest` and
 * takes `translations` as a ready-made array, while this form posts parallel `lang[]` / `title[]`
 * arrays. See the refactor doc §5 D2 and §6c.
 */
class CouponStoreRequest extends FormRequest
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
            'code' => 'required|unique:coupons|max:100',
            'title' => 'required|max:191',
            'title.0' => 'required',
            'start_date' => 'required',
            'expire_date' => 'required',
            'discount' => 'required_if:coupon_type,default',
            'min_purchase' => 'required|numeric|min:1',
            'coupon_type' => 'required|in:free_delivery,default',
            'max_discount' => 'exclude_unless:discount_type,percent|required|numeric|min:0.01',
        ];
    }

    public function messages(): array
    {
        return [
            'title.0.required' => translate('Default title is required'),
            'max_discount.required' => translate('Max discount is required for percentage discount type'),
            'max_discount.min' => translate('Max discount must be greater than zero for percentage discount type'),
        ];
    }

    public function payload(): array
    {
        return [
            'title' => $this->defaultTitle(),
            'code' => $this->input('code'),
            'limit' => $this->input('limit'),
            'coupon_type' => $this->input('coupon_type'),
            'start_date' => $this->input('start_date'),
            'expire_date' => $this->input('expire_date'),
            'min_purchase' => $this->input('min_purchase') ?? 0,
            'max_discount' => $this->input('max_discount') ?? 0,
            'discount' => $this->input('discount'),
            'discount_type' => $this->input('discount_type'),
            'customer_ids' => $this->input('customer_ids') ?? ['all'],
            'translations' => $this->translationRows(),
        ];
    }

    /** The value at the `default` index sets the column, not a translation row. */
    public function defaultTitle(): mixed
    {
        return $this->input('title.'.array_search('default', (array) $this->input('lang', [])));
    }

    /**
     * Mirrors `TranslationService::addOrUpdate`, which the old controller called: the `default`
     * entry is skipped, a filled value is written as-is, and an EMPTY value whose locale happens
     * to be the app's current locale falls back to the default title.
     */
    public function translationRows(): array
    {
        $appLocale = str_replace('_', '-', app()->getLocale());
        $default = $this->defaultTitle();
        $rows = [];

        foreach ((array) $this->input('lang', []) as $index => $locale) {
            if ($locale === 'default') {
                continue;
            }

            $value = $this->input('title.'.$index);

            if ($appLocale === $locale && ! $value) {
                $rows[] = ['locale' => $locale, 'key' => 'title', 'value' => $default];
            } elseif ($value) {
                $rows[] = ['locale' => $locale, 'key' => 'title', 'value' => $value];
            }
        }

        return $rows;
    }
}
