<?php

namespace App\Http\Requests\Admin\Store;

use App\Rules\EmailAddress;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use App\Rules\TaxIdentificationNumber;
use App\Services\Zone\ZoneService;

/**
 * Admin → Edit Store.
 *
 * Only the store is edited here. The vendor's name, sign-in email/phone and password are the
 * vendor's own and change on the vendor's page — editing one store used to rewrite the login of
 * every store the vendor owns.
 */
class AdminStoreUpdateRequest extends AdminStorePanelRequest
{
    /** The store being edited, from the route binding. */
    public function store(): mixed
    {
        return $this->route('store');
    }

    public function rules(): array
    {
        return [
            'name.0' => 'required',
            'name.*' => 'max:191',
            'address.0' => 'required',
            'address.*' => 'max:1000',
            'email' => EmailAddress::rules('required'),
            'phone' => PhoneNumber::rules('required', 'stores,phone,'.$this->store()->id),
            'zone_id' => 'required',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'minimum_delivery_time' => 'required',
            'maximum_delivery_time' => 'required',
            'delivery_time_type' => 'required',
            'logo' => ImageFile::rules('nullable'),
            'cover_photo' => ImageFile::rules('nullable'),
            // This screen wrote $store->tin with no rule of any kind. Same shape rule as both add
            // forms; still nullable, so a store that never had a TIN stays saveable.
            'tin' => TaxIdentificationNumber::rules('nullable'),
        ];
    }

    public function messages(): array
    {
        return [
            'name.0.required' => translate('Default name is required'),
            'address.0.required' => translate('Default address is required'),
        ];
    }

    /**
     * The two checks a rule array cannot express, in the order the screen reported them: the pin
     * must sit inside the chosen zone, and a delivery time in minutes cannot start below ten.
     * Only the first was ever shown.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->zone_id && ! app(ZoneService::class)->containsCoordinates($this->zone_id, $this->latitude, $this->longitude)) {
                $validator->errors()->add('latitude', translate('messages.Please select a location within the selected zone.'));

                return;
            }

            if ($this->delivery_time_type == 'min' && (int) $this->input('minimum_delivery_time') < 10) {
                $validator->errors()->add(
                    'minimum_delivery_time',
                    translate('messages.Minimum delivery time') . ': ' . \Carbon\CarbonInterval::minutes(10)->forHumans()
                );
            }
        });
    }
}
