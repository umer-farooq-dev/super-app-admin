<?php

namespace App\Http\Requests\Panel\Vendor\Promotion;

use App\Rules\WordValidation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pausing or resuming the store's own advertisement.
 *
 * Panel request — plain FormRequest, so a failure redirects back with the error bag, which is what
 * this screen reads (§5 D2). `id` and `status` were previously unvalidated: `id` went straight into
 * the lookup and `status` into the transition check.
 *
 * `cancellation_note` keeps its `required_if:status,denied` rule even though a store cannot set
 * `denied` — the rule is harmless and removing it would be a behaviour change dressed as a tidy-up.
 */
class AdvertisementStatusRequest extends FormRequest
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
            'id' => 'required|integer',
            'status' => 'required|string|max:30',
            'pause_note' => ['required_if:status,paused', new WordValidation],
            'cancellation_note' => ['required_if:status,denied', new WordValidation],
        ];
    }
}
