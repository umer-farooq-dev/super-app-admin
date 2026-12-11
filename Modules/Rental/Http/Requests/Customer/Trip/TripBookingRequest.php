<?php

namespace Modules\Rental\Http\Requests\Customer\Trip;

use App\Rules\EmailAddress;
use App\Rules\PhoneNumber;
use App\Support\JsonArray;
use Modules\Rental\Support\RentalTripTypes;

class TripBookingRequest extends TripContextRequest
{
    public function rules(): array
    {
        $presence = $this->tripUser() ? 'nullable' : 'required';

        return parent::rules() + [
            'trip_amount' => 'required|numeric',
            // The trip is priced and typed from the checkout draft; this only has to be a type the
            // client could have meant, including `distance_wise` from builds before the flow split.
            'trip_type' => array_merge(['required'], RentalTripTypes::requestTypeRule()),
            'driven_by' => RentalTripTypes::drivenByRule(),
            'provider_id' => 'required|numeric',
            // A trip with a security deposit is held until the deposit is paid; `wallet` pays it in
            // this call, so the trip is placed at once or not booked at all.
            'deposit_payment_method' => 'nullable|in:wallet,digital_payment',
            // The cart's `draft_version` as the client last showed it: booking refuses a draft
            // that changed since, rather than booking a car the customer never saw.
            'draft_version' => 'nullable|string|size:64',
            'contact_person_name' => $presence,
            'contact_person_number' => PhoneNumber::rules($presence),
            'contact_person_email' => EmailAddress::rules($presence),
            // Who receives the trip, when not the customer. Optional; an object or its JSON string.
            'receiver_info' => 'nullable|array',
            'receiver_info.name' => 'nullable|string|max:255',
            'receiver_info.phone' => PhoneNumber::rules('nullable'),
            'receiver_info.email' => EmailAddress::rules('nullable'),
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('receiver_info')) {
            // A string that is not JSON stays a string, so the `array` rule refuses it.
            $this->merge(['receiver_info' => JsonArray::decode($this->input('receiver_info'), $this->input('receiver_info'))]);
        }
    }

    /** {name, phone, email}, or null when none of the three was given. */
    public function receiverInfo(): ?array
    {
        $info = [
            'name' => $this->input('receiver_info.name'),
            'phone' => $this->input('receiver_info.phone'),
            'email' => $this->input('receiver_info.email'),
        ];

        return array_filter($info) ? $info : null;
    }

    public function bookingInput(): array
    {
        return [
            'provider_id' => $this->input('provider_id'),
            'trip_type' => $this->input('trip_type'),
            'schedule_at' => $this->input('schedule_at'),
            'scheduled' => $this->input('scheduled') ?? 0,
            'coupon_code' => $this->input('coupon_code'),
            'additional_note' => $this->input('additional_note'),
            'deposit_payment_method' => $this->input('deposit_payment_method'),
            'draft_version' => $this->input('draft_version'),
            'zone_ids' => $this->zoneIds($this),
        ];
    }

    public function contactInfo(): array
    {
        $user = $this->tripUser();

        return [
            'contact_person_name' => $this->input('contact_person_name')
                ?: ($user ? trim($user->f_name . ' ' . $user->l_name) : ''),
            'contact_person_number' => $this->input('contact_person_number') ?: ($user->phone ?? ''),
            'contact_person_email' => $this->input('contact_person_email') ?: ($user->email ?? ''),
        ];
    }
}
