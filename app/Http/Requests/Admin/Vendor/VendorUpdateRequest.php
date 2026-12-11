<?php

namespace App\Http\Requests\Admin\Vendor;

use App\Rules\EmailAddress;
use App\Rules\PhoneNumber;
use App\Rules\StrongPassword;
use Illuminate\Foundation\Http\FormRequest;

/** Editing a vendor account. The password is optional — blank keeps the current one. */
class VendorUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'name' => 'required|max:191',
            'phone' => PhoneNumber::rules('required', 'vendors,phone,'.$id),
            'zone_id' => 'required|exists:zones,id',
            'address' => 'required|max:1000',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'email' => EmailAddress::rules('required', 'vendors,email,'.$id),
            'password' => StrongPassword::rules('nullable'),
            'confirm_password' => 'nullable|required_with:password|same:password',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('messages.Owner full name is required'),
            'email.unique' => translate('messages.This email is already registered'),
            'phone.unique' => translate('messages.This phone number is already registered'),
            'confirm_password.same' => translate('messages.Password does not match the confirm password'),
        ];
    }
}
