<?php

namespace Modules\Rental\Http\Requests\Admin\VehicleAi;

class ImageAnalysisRequest extends VehicleAiRequest
{
    public function rules(): array
    {
        return ['image' => $this->imageRule('required')];
    }

    public function metersAgainst(): ?string
    {
        return 'image';
    }
}
