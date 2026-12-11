<?php

namespace App\Http\Requests\Vendor\Employee;

use App\Http\Requests\BaseRequest;
use App\Rules\ImageFile;
use App\Support\Vendor\StoreContext;
use Illuminate\Validation\Rule;

/**
 * Editing an employee from the vendor app (tracker 6.3). Same rules as adding one, except the
 * password is optional and the email and phone ignore this employee's own row.
 */
class EmployeeUpdateRequest extends BaseRequest
{
    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'f_name' => 'required|max:100',
            'l_name' => 'nullable|max:100',
            'role_id' => ['required', Rule::exists('employee_roles', 'id')->where('vendor_id', StoreContext::vendor()?->id)],
            'image' => ImageFile::rules('nullable'),
            'email' => $this->emailRule('required', 'vendor_employees,email,'.$id),
            'phone' => $this->phoneRule('required', 'vendor_employees,phone,'.$id),
            'password' => $this->passwordRule('nullable'),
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
            'password' => $this->input('password'),
            'vendor_id' => StoreContext::vendor()?->id,
        ] + ($this->hasFile('image') ? ['image' => $this->file('image')] : []);
    }
}
