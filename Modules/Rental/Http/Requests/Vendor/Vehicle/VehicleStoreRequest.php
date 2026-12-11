<?php

namespace Modules\Rental\Http\Requests\Vendor\Vehicle;

use App\Http\Requests\BaseRequest;
use App\Traits\Api\ApiRequestContextTrait;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Support\VehicleFormInput;
use Modules\Rental\Support\VehiclePricingInput;

/**
 * The vendor app's vehicle add / edit: the panel form's rules (VehicleFormInput, with the pricing
 * step and the SEO step), except that names come as `translations` rows and bag capacity stays
 * optional (≥ 1 when sent).
 */
class VehicleStoreRequest extends BaseRequest
{
    use ApiRequestContextTrait;

    private const TRANSLATION_KEYS = ['name', 'description'];

    private Vehicle|false|null $target = false;

    public function rules(): array
    {
        $vehicle = $this->targetVehicle();
        $keep = $vehicle ? ['brand_id' => (int) $vehicle->brand_id, 'category_id' => (int) $vehicle->category_id] : [];

        // The panel's name[] / lang[] / description[] fields; the app sends `translations` instead.
        $rules = array_filter(
            VehicleFormInput::rules($this, $vehicle?->id, false, $keep),
            fn ($key) => ! preg_match('/^(name|lang|description)(\.|$)/', $key),
            ARRAY_FILTER_USE_KEY
        );

        return array_merge($rules, [
            'translations' => 'required',
            // Builds before the flow split always sent a discount type; the new shape sends one per flow.
            'discount_type' => VehiclePricingInput::isLegacy($this) ? 'required|in:percent,amount' : 'nullable|in:percent,amount',
            // Required on the panel forms; optional in the app.
            'bag_capacity' => 'nullable|integer|min:1|max:'.VehicleFormInput::BAG_CAPACITY_MAX,
        ]);
    }

    public function messages(): array
    {
        return VehicleFormInput::messages() + [
            'category_id.required' => translate('messages.Category required'),
            'brand_id.required' => translate('messages.Brand required'),
            'discount_price.numeric' => translate('messages.Discount must be numeric'),
            'discount_type.required' => translate('messages.Discount type required'),
            'discount_type.in' => translate('messages.Discount type invalid'),
        ];
    }

    public function attributes(): array
    {
        return VehicleFormInput::attributes();
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $this->validateTranslations($validator);

            // Types the admin or the store switched off can't be priced; on update a fare saved
            // before that may come back unchanged.
            $store = $this->vendorStore($this);
            VehiclePricingInput::validate($validator, $this, $store instanceof \App\Models\Store ? $store : null, $this->targetVehicle());
        });
    }

    public function payload(): array
    {
        $translations = $this->cleanTranslations();
        $store = $this->vendorStore($this);

        return [
            'name' => $this->translated($translations, 'name'),
            'description' => $this->translated($translations, 'description'),
            'translations' => $translations,
            'zone_id' => $store?->zone_id ?? 0,
            'provider_id' => $store?->id,
            'brand_id' => $this->input('brand_id'),
            'category_id' => $this->input('category_id'),
            'model' => $this->input('model'),
            'type' => $this->input('type'),
            'engine_capacity' => $this->input('engine_capacity'),
            'engine_power' => $this->input('engine_power'),
            'seating_capacity' => $this->input('seating_capacity'),
            'air_condition' => $this->input('air_condition') ? 1 : 0,
            'multiple_vehicles' => $this->input('multiple_vehicles') ? 1 : 0,
            'fuel_type' => $this->input('fuel_type'),
            'transmission_type' => $this->input('transmission_type'),
            'pricing' => VehiclePricingInput::fromRequest($this, $store instanceof \App\Models\Store ? $store : null, $this->targetVehicle()),
            'tag' => $this->input('tag'),
            'identities' => $this->identities(),
            'thumbnail_file' => $this->hasFile('thumbnail') ? $this->file('thumbnail') : null,
            'image_files' => $this->hasFile('images') ? $this->file('images') : [],
            'document_files' => $this->hasFile('documents') ? $this->file('documents') : [],
        ];
    }

    /** On update: this store's vehicle being edited (null on create or when it isn't the store's). */
    protected function targetVehicle(): ?Vehicle
    {
        if ($this->target === false) {
            $store = $this->vendorStore($this);
            $this->target = $this->route('id') && $store
                ? Vehicle::where('provider_id', $store->id)->with('prices')->find($this->route('id'))
                : null;
        }

        return $this->target;
    }

    /**
     * Rows of {locale, key: name|description, value}. The first name row is the vehicle's own name
     * and must be filled (the panel's default-language name); every name and description keeps the
     * panel's length limits.
     */
    private function validateTranslations($validator): void
    {
        $rows = $this->translationRows($this);
        $name = null;

        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['locale'], $row['key']) || ! in_array($row['key'], self::TRANSLATION_KEYS, true)) {
                continue;
            }
            $value = is_string($row['value'] ?? null) ? trim($row['value']) : null;
            $max = $row['key'] === 'name' ? VehicleFormInput::NAME_MAX : VehicleFormInput::DESCRIPTION_MAX;

            if ($row['key'] === 'name' && $name === null) {
                $name = (string) $value;
            }
            if ($value !== null && mb_strlen($value) > $max) {
                $validator->errors()->add('translations', $row['key'] === 'name'
                    ? translate('messages.Vehicle name may not be longer than :max characters', ['max' => $max])
                    : translate('messages.Short description may not be longer than :max characters', ['max' => $max]));

                return;
            }
        }

        if ($name === null || $name === '') {
            $validator->errors()->add('translations', translate('messages.Vehicle name is required'));
        }
    }

    /** The rows the service saves: well-formed name / description rows only. */
    private function cleanTranslations(): array
    {
        return array_values(array_filter(
            $this->translationRows($this),
            fn ($row) => is_array($row) && isset($row['locale'], $row['key']) && in_array($row['key'], self::TRANSLATION_KEYS, true)
        ));
    }

    private function translated(array $rows, string $key): ?string
    {
        foreach ($rows as $row) {
            if ($row['key'] === $key) {
                return $row['value'] ?? null;
            }
        }

        return null;
    }

    private function identities(): array
    {
        $vins = (array) $this->input('vehicle.vin_number', []);
        $plates = (array) $this->input('vehicle.license_plate_number', []);

        $rows = [];
        foreach ($vins as $index => $vin) {
            $rows[] = ['vin_number' => $vin, 'license_plate_number' => $plates[$index] ?? null];
        }

        return $rows;
    }
}
