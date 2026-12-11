<?php

namespace App\Http\Requests\Pharmacy;

use App\CentralLogics\Helpers;
use App\Models\Item;
use App\Models\PharmacyStoreItem;
use App\Services\Item\PharmacyStoreItemService;
use Illuminate\Contracts\Validation\Validator;
use App\Traits\Api\ApiValidationEnvelopeTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Validation\Rule;

class PharmacyStoreItemRequest extends FormRequest
{
    use ApiValidationEnvelopeTrait;

    private ?Item $resolvedItem = null;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'store_id' => $this->newItemId() && ! $this->fixedStoreId() ? [
                'required',
                Rule::exists('stores', 'id')->where('module_id', Config::get('module.current_module_id'))
                    ->when($this->adminZoneId(), fn ($rule, $zoneId) => $rule->where('zone_id', $zoneId)),
                Rule::unique('pharmacy_store_items', 'store_id')->where('item_id', $this->newItemId()),
            ] : ['nullable'],
            'store_category_id' => [
                app(PharmacyStoreItemService::class)->requiresStoreCategory($this->targetStoreId()) ? 'required' : 'nullable',
                Rule::exists('store_categories', 'id')->where('store_id', $this->targetStoreId())->where('status', 1),
            ],
            'price' => $this->variations() ? 'nullable' : 'required|numeric|between:'.Helpers::getDecimalPlaces().',999999999999.999',
            'discount' => 'nullable|numeric|min:0',
            'discount_type' => 'nullable|in:percent,amount',
            'maximum_cart_quantity' => 'nullable|integer|min:1|max:99999999',
            'stock' => 'nullable|integer|min:0|max:99999999',
            'variants' => 'nullable|array',
            'variants.*.enabled' => 'nullable|boolean',
            'variants.*.price' => 'nullable|numeric|between:'.Helpers::getDecimalPlaces().',999999999999.999',
            'variants.*.stock' => 'nullable|integer|min:0|max:99999999',
        ];
    }

    public function messages(): array
    {
        return [
            'store_id.required' => translate('messages.Select a store'),
            'store_id.unique' => translate('messages.This store already sells this item'),
            'store_category_id.required' => translate('messages.Store category required'),
            'price.required' => translate('messages.Selling price is required'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->newItemId() && $this->fixedStoreId()
                && PharmacyStoreItem::where('item_id', $this->newItemId())->where('store_id', $this->fixedStoreId())->exists()) {
                $validator->errors()->add('store_id', translate('messages.This store already sells this item'));

                return;
            }

            $variations = $this->variations();

            foreach ($variations as $variation) {
                if (! is_numeric($variation['price'])) {
                    $validator->errors()->add('variants', translate('messages.Every enabled variation needs a selling price'));

                    return;
                }
            }

            if (self::discountTooHigh($variations, $this->input('price'), $this->input('discount'), $this->input('discount_type'))) {
                $validator->errors()->add('discount', translate('Discount must be less than the unit price'));
            }
        });
    }

    public static function discountTooHigh(array $variations, mixed $price, mixed $discount, ?string $type): bool
    {
        $price = $variations ? (float) min(array_column($variations, 'price')) : (float) $price;
        $amount = ($type ?? 'percent') === 'percent' ? ($price / 100) * (float) $discount : (float) $discount;

        return $amount > 0 && $price <= $amount;
    }

    public function variations(): array
    {
        $variants = (array) $this->input('variants', []);

        return collect($this->itemVariations())
            ->filter(fn (array $variation) => filter_var($variants[$variation['type']]['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN))
            ->map(fn (array $variation) => [
                'type' => $variation['type'],
                'price' => $variants[$variation['type']]['price'] ?? null,
                'stock' => (int) ($variants[$variation['type']]['stock'] ?? 0),
            ])
            ->values()
            ->all();
    }

    public function payload(): array
    {
        return [
            'store_id' => $this->fixedStoreId() ?? (int) $this->input('store_id'),
            'store_category_id' => $this->filled('store_category_id') ? (int) $this->input('store_category_id') : null,
            'price' => (float) $this->input('price'),
            'discount' => (float) ($this->input('discount') ?? 0),
            'discount_type' => $this->input('discount_type') ?: 'percent',
            'maximum_cart_quantity' => $this->filled('maximum_cart_quantity') ? (int) $this->input('maximum_cart_quantity') : null,
            'stock' => (int) $this->input('stock', 0),
            'variations' => array_map(fn ($variation) => array_merge($variation, ['price' => (float) $variation['price']]), $this->variations()),
        ];
    }

    private function adminZoneId(): ?int
    {
        $admin = auth('admin')->user();

        return $admin && $admin->role_id != 1 ? $admin->zone_id : null;
    }

    protected function fixedStoreId(): ?int
    {
        return null;
    }

    protected function newItemId(): mixed
    {
        return $this->route('itemId');
    }

    protected function storeItemId(): mixed
    {
        return $this->route('id');
    }

    private function targetStoreId(): int
    {
        return $this->fixedStoreId()
            ?? (int) ($this->newItemId() ? $this->input('store_id') : PharmacyStoreItem::whereKey($this->storeItemId())->value('store_id'));
    }

    protected function itemVariations(): array
    {
        $this->resolvedItem ??= Item::storelessQuery()->find(
            $this->newItemId() ?? PharmacyStoreItem::whereKey($this->storeItemId())->value('item_id')
        );

        return json_decode($this->resolvedItem?->variations ?? '[]', true) ?: [];
    }
}
