<?php

namespace App\Http\Requests\Vendor\Auth;

/**
 * Step one of the app sign-up: the whole form, checked before a code is sent.
 *
 * The form is validated here as well as on `register` so the app can tell someone their email is
 * taken or their photo too large BEFORE an SMS goes out — being charged for a message and only
 * then learning the form was wrong is the worst order to do this in.
 *
 * The rules are the registration's own minus the code, because at this point there is no code
 * yet. Inheriting rather than repeating them is what keeps the two steps asking for the same
 * form; `toggle_store_registration` is checked by the parent too.
 */
class VendorRegistrationOtpRequest extends VendorRegistrationRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['otp']);

        return $rules;
    }
}
