<?php

namespace Modules\Rental\Http\Requests\Customer\Cart;

class CartUserDataRequest extends CartListRequest
{
    public function rules(): array
    {
        return parent::rules() + $this->tripRules();
    }

    public function messages(): array
    {
        return $this->tripMessages();
    }
}
