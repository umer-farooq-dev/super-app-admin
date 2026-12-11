<?php

namespace App\Http\Requests\Vendor\Employee;

use App\Http\Requests\BaseRequest;
use App\Rules\ImageFile;
use App\Support\Vendor\StoreContext;
use Illuminate\Validation\Rule;

/**
 * Adding an employee from the vendor app (plan decision #25 / tracker 6.2).
 *
 * The same shape the panel's request uses, as an API request so a failure comes back in the
 * envelope instead of a redirect. `role_id` must be one of **this vendor's** roles, not any role
 * on the platform.
 *
 * No store is asked for: an employee reaches every store of the vendor (decision #25). A
 * `store_ids` field from an older build of the app is accepted and ignored.
 *
 * Unlike delivery men and servicemen there is **no zone rule**: an employee works in the panel,
 * not on the road, so stores in different zones sit together quite happily.
 */
class EmployeeStoreRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'f_name' => 'required|max:100',
            'l_name' => 'nullable|max:100',
            'role_id' => ['required', Rule::exists('employee_roles', 'id')->where('vendor_id', StoreContext::vendor()?->id)],
            'image' => ImageFile::rules('required'),
            'email' => $this->emailRule('required', 'vendor_employees'),
            'phone' => $this->phoneRule('required', 'vendor_employees'),
            'password' => $this->passwordRule('required'),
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
