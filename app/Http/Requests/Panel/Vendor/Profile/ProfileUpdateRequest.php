<?php

namespace App\Http\Requests\Panel\Vendor\Profile;

use App\Rules\EmailAddress;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The vendor panel's own profile form — served to the store owner and to a store employee, so the
 * uniqueness rules have to target whichever table the signed-in account lives in.
 *
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. Deliberately NOT the API's
 * `App\Http\Requests\Vendor\Profile\ProfileUpdateRequest`, which extends `BaseRequest`, validates
 * no email, and requires `l_name`. See the refactor doc §5 D2 and D3.
 */
class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $account = $this->account();
        $table = $this->isOwner() ? 'vendors' : 'vendor_employees';

        return [
            'f_name' => 'required|max:100',
            'l_name' => 'nullable|max:100',
            'email' => EmailAddress::rules('required', $table.',email,'.$account?->id),
            'phone' => PhoneNumber::rules('required', $table.',phone,'.$account?->id),
            'image' => ImageFile::rules('nullable'),
        ];
    }

    public function messages(): array
    {
        return [
            'f_name.required' => translate('messages.First name is required'),
        ];
    }

    public function payload(): array
    {
        return [
            'f_name' => $this->input('f_name'),
            'l_name' => $this->input('l_name'),
            'phone' => $this->input('phone'),
            'email' => $this->input('email'),
        ] + ($this->hasFile('image') ? ['image' => $this->file('image')] : []);
    }

    public function isOwner(): bool
    {
        return auth('vendor')->check();
    }

    public function account(): mixed
    {
        return $this->isOwner() ? auth('vendor')->user() : auth('vendor_employee')->user();
    }
}
