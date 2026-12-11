<?php

namespace Modules\Rental\Http\Requests\Admin\VehicleAi;

/** The six text generators: title, description, vehicle info, pricing, tags and SEO. */
class TextSectionRequest extends VehicleAiRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
        ];
    }

    public function metersAgainst(): ?string
    {
        return 'vendor';
    }

    public function vehicleName(): string
    {
        return (string) $this->input('name');
    }

    public function vehicleDescription(): string
    {
        return (string) $this->input('description', '');
    }
}
