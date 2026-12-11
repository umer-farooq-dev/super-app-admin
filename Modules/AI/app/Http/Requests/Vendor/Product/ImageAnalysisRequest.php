<?php

namespace Modules\AI\app\Http\Requests\Vendor\Product;

use App\Http\Requests\BaseRequest;

class ImageAnalysisRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'image' => $this->imageRule('required'),
        ];
    }
}
