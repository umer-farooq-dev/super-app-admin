<?php

namespace App\Http\Requests\Panel\Admin\Vendor;

use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * One opening-hours slot added to a vendor's common schedule from the admin's vendor page.
 *
 * `VendorManagementController::addSlot()` looked the vendor up and answered a 404 for a missing one BEFORE it validated, so a
 * bad payload for a vendor that does not exist is a 404, not a list of errors. A FormRequest validates before the controller
 * body, so that lookup is repeated here in `authorize()`, which runs first, and the controller keeps its own (it needs the
 * vendor anyway). Same rules and the same failure reply (the legacy `{errors: [{code, message}]}` list at HTTP 200) as the inline
 * validation had (doc section 128).
 */
class AddSlotRequest extends FormRequest
{
    public function authorize(): bool
    {
        abort_unless(app(VendorRepositoryInterface::class)->getFirstWhere(params: ['id' => $this->route('id')]), 404);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'day' => 'required|integer|between:0,6',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['end_time.after' => translate('messages.End time must be after the start time')];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => app(ValidationErrorService::class)->format($validator)])
        );
    }
}
