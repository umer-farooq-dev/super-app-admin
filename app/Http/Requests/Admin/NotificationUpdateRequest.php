<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use App\Rules\ImageFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;

/**
 * @property int id
 * @property string title
 * @property string description
 * @property string|null image
 * @property bool status
 * @property Carbon|null created_at
 * @property Carbon|null updated_at
 * @property string|null tergat
 * @property int|null zone_id
 */
class NotificationUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'notification_title' => 'required|max:100',
            'description' => 'required|max:200',
            'tergat' => ['required', Rule::in(['customer', 'deliveryman', 'rider', 'store'])],
            'image' => ImageFile::rules('nullable'),
        ];
    }

}
