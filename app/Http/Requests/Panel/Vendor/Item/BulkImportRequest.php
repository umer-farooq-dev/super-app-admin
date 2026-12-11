<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** The uploaded sheet. MAX_FILE_SIZE is in MB, the rule wants KB. */
class BulkImportRequest extends FormRequest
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
            'products_file' => 'required|max:'.(MAX_FILE_SIZE * 1024),
        ];
    }
}
