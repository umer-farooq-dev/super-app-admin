<?php

namespace App\Http\Requests\Pharmacy;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Services\Item\PharmacyStoreItemService;
use App\Support\Vendor\StoreContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VendorPharmacyItemRequest extends PharmacyItemRequest
{
    public function rules(): array
    {
        $storeId = (int) Helpers::get_store_id();
        $itemId = $this->route('id') ?? $this->input('id');

        return array_merge(parent::rules(), [
            'price' => 'required|numeric|between:'.Helpers::getDecimalPlaces().',999999999999.999',
            'store_category_id' => [
                app(PharmacyStoreItemService::class)->requiresStoreCategory($storeId) ? 'required' : 'nullable',
                Rule::exists('store_categories', 'id')->where('store_id', $storeId)->where('status', 1),
            ],
            'discount' => 'nullable|numeric|min:0',
            'discount_type' => 'nullable|in:percent,amount',
            'maximum_cart_quantity' => 'nullable|integer|min:1|max:99999999',
            'current_stock' => 'nullable|integer|min:0|max:99999999',
            'alternative_ids.*' => [
                'integer',
                'distinct',
                Rule::notIn([$this->route('id') ?? $this->input('id')]),
                Rule::exists('pharmacy_store_items', 'item_id')->where('store_id', $storeId)->where(fn ($query) => $query
                    ->where(fn ($active) => $active->where('status', 1)->whereIn('item_id', Item::withoutGlobalScopes()->where('status', 1)->select('id')))
                    ->when($itemId, fn ($saved) => $saved->orWhereIn('item_id', DB::table('item_alternatives')->where('item_id', $itemId)->select('alternative_item_id')))),
            ],
        ]);
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'store_category_id.required' => translate('messages.Store category required'),
            'alternative_ids.*.exists' => translate('messages.You can only add active alternatives your store sells'),
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $validator) {
            if (PharmacyStoreItemRequest::discountTooHigh($this->variations(), $this->input('price'), $this->input('discount'), $this->input('discount_type'))) {
                $validator->errors()->add('discount', translate('Discount must be less than the unit price'));
            }
        });
    }

    public function storePayload(): array
    {
        $variations = array_map(fn ($variation) => array_merge($variation, ['price' => (float) $variation['price'], 'stock' => (int) $variation['stock']]), $this->variations());

        return [
            'store_category_id' => $this->filled('store_category_id') ? (int) $this->input('store_category_id') : null,
            'price' => (float) $this->input('price'),
            'discount' => (float) ($this->input('discount') ?? 0),
            'discount_type' => $this->input('discount_type') ?: 'percent',
            'maximum_cart_quantity' => $this->filled('maximum_cart_quantity') ? (int) $this->input('maximum_cart_quantity') : null,
            'stock' => (int) $this->input('current_stock', 0),
            'variations' => $variations,
        ];
    }

    protected function moduleId(): int
    {
        return (int) StoreContext::store()?->module_id;
    }

    protected function withVariantStock(): bool
    {
        return true;
    }
}
