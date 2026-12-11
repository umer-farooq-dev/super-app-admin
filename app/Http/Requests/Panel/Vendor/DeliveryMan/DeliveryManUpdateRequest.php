<?php

namespace App\Http\Requests\Panel\Vendor\DeliveryMan;

use App\Rules\EmailAddress;
use App\Rules\PhoneNumber;
use App\Rules\StrongPassword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The edit form. Same fields as the add form minus the required image, so it extends it and
 * inherits both the payload shaping and the legacy error dialect.
 */
class DeliveryManUpdateRequest extends DeliveryManStoreRequest
{
    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'f_name' => 'required|max:100',
            'l_name' => 'nullable|max:100',
            'identity_number' => 'required|max:30',
            'email' => EmailAddress::rules('required', 'delivery_men,email,'.$id),
            'phone' => PhoneNumber::rules('required', 'delivery_men,phone,'.$id),
            'password' => StrongPassword::rules('nullable'),
            'zone_id' => ['required', Rule::exists('zones', 'id')->where('status', 1)],
        ];
    }

    /**
     * `identity_image` stays null when the vendor did not re-upload, so the service keeps what is
     * already stored. `vehicle_id` is **not** in this payload on purpose: the panel's form has no
     * vehicle field, and `DeliveryManService::update()` writes `$data['vehicle_id'] ?? null`, so
     * including it would wipe an assignment made elsewhere. The controller passes the current value.
     */
    public function payload(): array
    {
        return [
            'f_name' => $this->input('f_name'),
            'l_name' => $this->input('l_name'),
            'email' => $this->input('email'),
            'phone' => $this->input('phone'),
            'identity_number' => $this->input('identity_number'),
            'identity_type' => $this->input('identity_type'),
            'password' => $this->input('password'),
            'zone_id' => $this->input('zone_id'),
            'image' => $this->file('image'),
            'identity_image' => $this->file('identity_image'),
            // Always present from the panel, so the service keeps the stored images and removes
            // only these, rather than replacing the whole set.
            'delete_identity_image' => (array) $this->input('delete_identity_image', []),
        ];
    }
}
