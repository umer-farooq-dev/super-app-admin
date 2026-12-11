<?php

namespace Modules\Rental\Http\Requests\Admin\VehicleAi;

class TitleSuggestionsRequest extends VehicleAiRequest
{
    public function rules(): array
    {
        return ['keywords' => 'required|string|max:255'];
    }

    public function metersAgainst(): ?string
    {
        return 'vendor';
    }

    /** @return string[] */
    public function keywords(): array
    {
        return array_map('trim', explode(',', $this->input('keywords')));
    }
}
