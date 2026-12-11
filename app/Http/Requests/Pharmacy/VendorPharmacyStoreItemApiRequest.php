<?php

namespace App\Http\Requests\Pharmacy;

use App\Models\PharmacyStoreItem;

class VendorPharmacyStoreItemApiRequest extends VendorPharmacyStoreItemRequest
{
    protected function prepareForValidation(): void
    {
        $variants = [];

        foreach ($this->itemVariations() as $variation) {
            $key = str_replace('.', '_', $variation['type']);

            if ($this->filled('price_'.$key)) {
                $variants[$variation['type']] = ['enabled' => 1, 'price' => $this->input('price_'.$key), 'stock' => $this->input('stock_'.$key, 0)];
            }
        }

        $this->merge(['stock' => $this->input('current_stock', $this->input('stock')), 'variants' => $variants]);
    }

    protected function newItemId(): mixed
    {
        return $this->isMethod('post') ? $this->input('item_id') : null;
    }

    protected function storeItemId(): mixed
    {
        return PharmacyStoreItem::where('store_id', $this->fixedStoreId())->where('item_id', $this->input('id'))->value('id');
    }
}
