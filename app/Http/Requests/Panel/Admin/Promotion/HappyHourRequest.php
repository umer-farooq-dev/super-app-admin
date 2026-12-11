<?php

namespace App\Http\Requests\Panel\Admin\Promotion;

use App\Services\Promotion\HappyHourValidation;
use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The admin's "create a happy hour" form.
 *
 * Validation is the first thing `HappyHourController::add()` does, so this can be a plain FormRequest (doc section 133). The form is
 * shared with the edit screen and has checks that cannot be written as field rules (the schedule's per-entry checks, run in an
 * `after()` hook), so the request hands Laravel the very validator `HappyHourValidation::form()` builds instead of declaring rules a
 * second time. The failure reply is the legacy `{errors: [{code, message}]}` list at HTTP 403 that the screen's JavaScript reads.
 */
class HappyHourRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function validator(Factory $factory): Validator
    {
        return app(HappyHourValidation::class)->form($this);
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => app(ValidationErrorService::class)->format($validator)], 403)
        );
    }
}
