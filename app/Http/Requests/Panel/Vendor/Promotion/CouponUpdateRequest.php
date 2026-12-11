<?php

namespace App\Http\Requests\Panel\Vendor\Promotion;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Same form as the add screen; only the unique rule differs, so it extends the store request
 * rather than repeating ~70 lines of payload shaping.
 */
class CouponUpdateRequest extends CouponStoreRequest
{
    /**
     * The coupon id travels in the URI, so the unique rule has to exclude the row itself.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'code' => 'required|max:100|unique:coupons,code,'.$this->route('id'),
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
}
