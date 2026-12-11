<?php

namespace App\Http\Requests\Admin\Vendor;

use App\Rules\EmailAddress;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use App\Rules\StrongPassword;
use Illuminate\Foundation\Http\FormRequest;

/** The Add New Vendor form: the owner's account and operating location, no store. */
class VendorAddRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|max:191',
            'phone' => PhoneNumber::rules('required', 'vendors'),
            'zone_id' => 'required|exists:zones,id',
            'address' => 'required|max:1000',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'email' => EmailAddress::rules('required', 'vendors'),
            'password' => StrongPassword::rules('required'),
            'confirm_password' => 'required|same:password',
            'image' => ImageFile::rules(
                'required',
                requiredMessage: translate('messages.Profile image is required')
            ),
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('messages.Owner full name is required'),
            'email.unique' => translate('messages.This email is already registered'),
            'phone.unique' => translate('messages.This phone number is already registered'),
            'latitude.required' => translate('messages.Pick the location on the map'),
            'confirm_password.same' => translate('messages.Password does not match the confirm password'),
        ];
    }
}
