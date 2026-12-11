<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The vendor's reply to one of their item reviews.
 *
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. Deliberately NOT the API's
 * `App\Http\Requests\Vendor\Item\ReviewReplyRequest`: that one extends `BaseRequest` (correct for
 * api/*) and caps `reply` at 255, while this screen has always allowed 65000. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2 and D3 — flat here means
 * panel, nested under a feature folder means API.
 */
class ReviewReplyRequest extends FormRequest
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
            'reply' => 'required|max:65000',
        ];
    }

    /** The review id travels in the URI, so it is merged in rather than validated as a field. */
    public function payload(mixed $reviewId): array
    {
        return [
            'id' => $reviewId,
            'reply' => (string) $this->input('reply'),
        ];
    }
}
