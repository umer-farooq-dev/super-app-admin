<?php

namespace App\Http\Requests\Vendor\Auth;

use App\Http\Requests\BaseRequest;
use App\Services\System\BusinessSettingService;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * App sign-up for a vendor ACCOUNT — the same fields as the web form (multi-store plan,
 * decision #1). Stores are added after the account is approved.
 *
 * Sign-up is two calls, as on the web: `register/send-otp` checks this form and texts a code,
 * `register` takes the same form plus that code and makes the account. The field list is shared
 * so the two cannot drift -- the step request is this one with `otp` dropped.
 */
class VendorRegistrationRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|max:191',
            'phone' => $this->phoneRule('required', 'vendors'),
            'zone_id' => 'required|exists:zones,id',
            'address' => 'required|max:1000',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'email' => $this->emailRule('required', 'vendors'),
            'password' => $this->passwordRule('required'),
            'image' => $this->imageRule('required', translate('messages.Profile image is required')),
            'otp' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('messages.Owner full name is required'),
            'email.unique' => translate('messages.This email is already registered'),
            'phone.unique' => translate('messages.This phone number is already registered'),
            'password.required' => translate('The password is required'),
            // The photo's message rides on the rule itself: see ImageFile::$requiredMessage.
            'otp.required' => translate('messages.OTP is required'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $open = app(BusinessSettingService::class)->value('toggle_store_registration', false);

        if ($open !== null && $open != '0') {
            return;
        }

        throw new HttpResponseException($this->responseFormatter(
            config('response.forbidden_403'),
            errors: [['code' => 'self-registration', 'message' => translate('messages.Store self registration disabled')]]
        ));
    }
}
