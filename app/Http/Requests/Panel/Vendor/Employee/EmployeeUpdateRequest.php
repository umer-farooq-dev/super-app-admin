<?php

namespace App\Http\Requests\Panel\Vendor\Employee;

use App\CentralLogics\Helpers;
use App\Rules\EmailAddress;
use App\Rules\PhoneNumber;
use App\Rules\StrongPassword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class EmployeeUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * No image rule, matching the old controller: the edit form may be saved without replacing the
     * picture. `password` is nullable — blank means "leave it as it is".
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'f_name' => 'required',
            'l_name' => 'nullable|max:100',
            // The vendor's own roles only. No store is asked for: an employee reaches every store
            // of the vendor (decision #25).
            'role_id' => ['required', Rule::exists('employee_roles', 'id')->where('vendor_id', Helpers::get_vendor_id())],
            'email' => EmailAddress::rules('required', 'vendor_employees,email,'.$id),
            'phone' => PhoneNumber::rules('required', 'vendor_employees,phone,'.$id),
            'password' => StrongPassword::rules('nullable'),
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
            'role_id' => $this->input('role_id'),
            'password' => $this->filled('password') ? $this->input('password') : null,
            'vendor_id' => Helpers::get_vendor_id(),
        ] + ($this->hasFile('image') ? ['image' => $this->file('image')] : []);
    }
}
