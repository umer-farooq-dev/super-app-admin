<?php

namespace Modules\Rental\Http\Requests\Customer\Cart;

class CartStoreRequest extends CartListRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'vehicle_id' => 'required',
            'reel_id' => 'nullable|integer',
        ] + $this->tripRules();
    }

    public function messages(): array
    {
        return $this->tripMessages();
    }

    public function quantity(): int
    {
        return (int) ($this->input('quantity') ?? 1);
    }

    public function reelId(): ?int
    {
        return $this->filled('reel_id') ? (int) $this->input('reel_id') : null;
    }
}
