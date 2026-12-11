<?php

namespace App\Http\Requests\Vendor\Profile;

use App\Http\Requests\BaseRequest;
use App\Rules\PhoneNumber;

class ProfileUpdateRequest extends BaseRequest
{
    public function rules(): array
    {
        $employee = $this->input('vendor_employee');
        $table = $employee ? 'vendor_employees' : 'vendors';
        $id = $employee?->id ?? $this->input('vendor')?->id;

        return [
            'f_name' => 'required',
            'l_name' => 'required',
            'phone' => PhoneNumber::rules('required', $table.',phone,'.$id),
            'password' => $this->passwordRule('nullable'),
        ];
    }

    public function messages(): array
    {
        return [
            'f_name.required' => translate('messages.First name is required'),
            'l_name.required' => translate('messages.Last name is required'),
        ];
    }

    public function payload(): array
    {
        return [
            'f_name' => $this->input('f_name'),
            'l_name' => $this->input('l_name'),
            'phone' => $this->input('phone'),
            'password' => $this->input('password'),
        ] + ($this->hasFile('image') ? ['image' => $this->file('image')] : []);
    }
}
