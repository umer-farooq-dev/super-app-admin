<?php

namespace App\Http\Requests\Admin;

use App\Rules\ImageFile;
use App\Services\Marketing\SmartBannerService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * One smart banner — serves both `store` and `update`.
 *
 * The rules are **dynamic** in two ways, both the original's:
 *
 *  - which `redirect_type` values are allowed depends on the module's type: a parcel or ride-share
 *    module offers only `module_home`, a rental or service module adds `store_page` but no
 *    category. `SmartBannerService::allowedRedirectsForModule()` owns that table.
 *  - `image` is required on create and optional on edit **only when the banner already has one**.
 *
 * The failure reply is this screen's own dialect — `{"status":false,"errors":{…}}` at **422**,
 * a field-keyed bag rather than the API envelope or the legacy list (section 5 D2 now has a third
 * panel shape, recorded in section 55.1).
 *
 * `module_id = 'all'` is rewritten to null before the rules run, which then fails
 * `exists:modules,id` — the original did exactly that, so "all modules" has never been saveable.
 */
class SmartBannerFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->module_id === 'all') {
            $this->merge(['module_id' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $service = app(SmartBannerService::class);
        $module = $service->findModule($this->module_id);
        $existing = $this->route('id') ? $service->findOrFail($this->route('id')) : null;

        return [
            'module_id' => 'required|exists:modules,id',
            'active_days' => 'required|in:everyday,custom_date',
            'date_range' => 'required_if:active_days,custom_date',
            'time_range' => 'nullable|string',
            'position' => 'required|in:'.implode(',', SmartBannerService::ALLOWED_POSITIONS),
            'redirect_type' => 'required|in:'.implode(',', $service->allowedRedirectsForModule($module)),
            'redirect_target_id' => 'nullable|required_if:redirect_type,store_page|integer',
            'title' => 'required|array',
            'title.0' => 'required|string|max:50',
            'subtitle' => 'nullable|array',
            'image' => ($existing && $existing->image) ? ImageFile::rules('nullable') : ImageFile::rules('required'),
        ];
    }

    public function messages(): array
    {
        $service = app(SmartBannerService::class);

        return [
            'module_id.required' => translate('messages.Please select a module'),
            'redirect_target_id.required_if' => $service->isProviderModule($service->findModule($this->module_id))
                ? translate('messages.Please select a provider')
                : translate('messages.Please select a store'),
            'title.0.required' => translate('messages.Default title required'),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'status' => false,
            'errors' => $validator->errors(),
        ], 422));
    }
}
