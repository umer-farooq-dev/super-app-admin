<?php

namespace Modules\AI\app\Http\Requests\Admin\Product;

use App\Rules\ImageFile;

/** Admin product form → read the product details off an uploaded photo. */
class AnalyzeImageRequest extends ProductAutoFillPanelRequest
{
    public function rules(): array
    {
        return [
            'image' => ImageFile::rules('required'),
        ];
    }
}
