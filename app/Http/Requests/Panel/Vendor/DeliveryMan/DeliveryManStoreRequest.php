<?php

namespace App\Http\Requests\Panel\Vendor\DeliveryMan;

use App\CentralLogics\Helpers;
use App\Rules\EmailAddress;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use App\Rules\StrongPassword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * The add-delivery-man form.
 *
 * **This one does not use the default FormRequest failure path**, and that is deliberate rather
 * than an oversight. `vendor-views/delivery-man/form.blade.php` posts through the panel's
 * `global-ajax-form` and reads the reply as `data.errors[i].message` — a LIST. The old controller validated inline and
 * answered `response()->json(['errors' => Helpers::error_processor($validator)])`, i.e. the legacy
 * drawer dialect at **HTTP 200**. A plain 422 with Laravel's field-keyed map would leave that loop
 * iterating nothing and the vendor would see no error at all, so `failedValidation()` reproduces
 * the old reply exactly. See the refactor doc §5 D2 for the three panel dialects.
 *
 * Deliberately NOT `App\Http\Requests\Vendor\DeliveryMan\DeliveryManStoreRequest`, which extends
 * `BaseRequest` and emits the API envelope.
 */
class DeliveryManStoreRequest extends FormRequest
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
        return [
            'f_name' => 'required|max:100',
            'l_name' => 'nullable|max:100',
            'identity_number' => 'required|max:30',
            'email' => EmailAddress::rules('required', 'delivery_men'),
            'phone' => PhoneNumber::rules('required', 'delivery_men'),
            'password' => StrongPassword::rules('required'),
            'zone_id' => ['required', Rule::exists('zones', 'id')->where('status', 1)],
            'image' => ImageFile::rules('required'),
        ];
    }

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
            'identity_image' => $this->file('identity_image') ?? [],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)])
        );
    }
}
