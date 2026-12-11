<?php

namespace Modules\Rental\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Rental\Support\RentalCustomerDocuments;
use Modules\Rental\Services\Trip\TripDepositService;
use Modules\Rental\Support\RentalTripTypes;

/**
 * The platform's rental flow switches. Both flows may not be off at once — the same rule as
 * Service's instant / schedule booking — and a flow that is on needs at least one trip type.
 */
class RentalBookingSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'driver.status' => 'required|boolean',
            'driver.types' => 'nullable|array',
            'driver.types.*' => [Rule::in(RentalTripTypes::DRIVER_TYPES)],
            'self.status' => 'required|boolean',
            'self.types' => 'nullable|array',
            'self.types.*' => [Rule::in(RentalTripTypes::SELF_TYPES)],
            'documents.driving_license' => 'sometimes|boolean',
            'documents.identity.status' => 'sometimes|boolean',
            'documents.identity.types' => 'nullable|array',
            'documents.identity.types.*' => [Rule::in(RentalCustomerDocuments::IDENTITY_TYPES)],
            'deposit_processing_days' => 'nullable|integer|min:1',
            'deposit_processing_unit' => 'nullable|in:'.implode(',', TripDepositService::PROCESSING_UNITS),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->boolean('driver.status') && ! $this->boolean('self.status')) {
                $validator->errors()->add('driver.status', translate('messages.At least one rental option must be enabled'));
            }

            // Self-driven deposits are paid online: switching it on needs digital payment on.
            if ($this->boolean('self.status') && ! RentalTripTypes::platform()[RentalTripTypes::SELF]['status']
                && ! RentalTripTypes::digitalPaymentEnabled()) {
                $validator->errors()->add('self.status', translate('messages.Enable Digital Payment and at least one payment gateway to activate Self-Driven rentals'));
            }

            foreach (RentalTripTypes::FLOWS as $flow) {
                if ($this->boolean("{$flow}.status") && empty($this->input("{$flow}.types"))) {
                    $validator->errors()->add("{$flow}.types", translate('messages.Choose at least one trip type for each rental option you turn on'));
                }
            }

            // Days up to 365, hours up to 8760 (a year). With no unit posted, the stored one applies.
            if ($this->filled('deposit_processing_days') && ! $validator->errors()->hasAny(['deposit_processing_days', 'deposit_processing_unit'])) {
                $unit = $this->input('deposit_processing_unit') ?: (app(TripDepositService::class)->processingTime()['unit'] ?? 'day');
                if ((int) $this->input('deposit_processing_days') > ($unit === 'hour' ? 8760 : 365)) {
                    $validator->errors()->add('deposit_processing_days', translate('messages.The deposit processing time is too long'));
                }
            }

            // A unit posted alone re-reads the stored number in that unit: it must fit the unit's cap.
            if ($this->filled('deposit_processing_unit') && ! $this->has('deposit_processing_days') && ! $validator->errors()->has('deposit_processing_unit')) {
                $stored = app(TripDepositService::class)->processingTime()['value'] ?? null;
                if ($stored !== null && $stored > ($this->input('deposit_processing_unit') === 'hour' ? 8760 : 365)) {
                    $validator->errors()->add('deposit_processing_unit', translate('messages.The deposit processing time is too long'));
                }
            }

            if ($this->boolean('documents.identity.status') && empty($this->input('documents.identity.types'))) {
                $validator->errors()->add('documents.identity.types', translate('messages.Choose at least one identity document'));
            }
        });
    }

    /** Values for the business settings this tab owns, keyed by setting. */
    public function settings(): array
    {
        $settings = [];
        foreach (RentalTripTypes::FLOWS as $flow) {
            $settings[RentalTripTypes::settingKey($flow)] = [
                'status' => (int) $this->boolean("{$flow}.status"),
                'types' => array_values(array_intersect(RentalTripTypes::typesFor($flow), (array) $this->input("{$flow}.types", []))),
            ];
        }

        // Shown to the customer only ("it may take up to N days"); posted empty it is cleared.
        if ($this->has('deposit_processing_days')) {
            $settings[TripDepositService::PROCESSING_DAYS_KEY] = $this->filled('deposit_processing_days')
                ? (int) $this->input('deposit_processing_days') : null;
        }
        // An old form posts no unit: the stored one stays.
        if ($this->filled('deposit_processing_unit')) {
            $settings[TripDepositService::PROCESSING_UNIT_KEY] = $this->input('deposit_processing_unit');
        }

        // Older forms (and tests) post the flows only; leave the documents setting as it was then.
        if (! $this->has('documents')) {
            return $settings;
        }

        $settings[RentalCustomerDocuments::SETTING_KEY] = [
            'driving_license' => (int) $this->boolean('documents.driving_license'),
            'identity' => [
                'status' => (int) $this->boolean('documents.identity.status'),
                'types' => array_values(array_intersect(RentalCustomerDocuments::IDENTITY_TYPES, (array) $this->input('documents.identity.types', []))),
            ],
        ];

        return $settings;
    }
}
