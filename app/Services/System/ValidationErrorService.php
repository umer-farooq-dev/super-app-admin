<?php

namespace App\Services\System;

use App\Services\BaseService;

/**
 * The `{code, message}` list the panel's ajax screens put under an `errors` key.
 *
 * The body is `Helpers::error_processor()` moved here verbatim (doc section 118), which now
 * delegates to it. 53 files across the project still call the helper, so moving the body rather
 * than the call sites was the smaller change -- the same approach as section 117.
 *
 * Three near-identical formatters exist in this project and they are **not** interchangeable:
 *
 * - this one: `['code' => $field, 'message' => translate($first)]`
 * - `ProcessorTrait::errorProcessor()`: `['error_code' => …]`, and its own `translate()` writes
 *   unknown keys into `resources/lang/en/lang.php`
 * - `ApiEnvelope::errorList()`: the same `code`/`message` keys as this one but **no translation**,
 *   just a string cast
 *
 * `ApiEnvelope::errorList()` is the close call, and it does produce byte-identical output for an
 * ordinary English validation message -- which is why it was checked rather than assumed. It
 * diverges wherever `translate()` does more than pass the string through, and two cases were
 * measured:
 *
 *     message "Name can’t be blank"  ->  this service: "Name can't be blank"   envelope: "Name can’t be blank"
 *     message "  Padded message  "   ->  this service: "Padded message"        envelope: "  Padded message  "
 *
 * `translate()` folds typographic quotes to ASCII and trims, is keyed on the current locale, and
 * persists unknown keys to `resources/lang/<locale>/messages.php`. So the two agree on the common
 * case and disagree on quotes, padding, any non-English locale, and in side effects. That is why
 * the loop was moved here with its `translate()` intact instead of being pointed at the envelope.
 */
class ValidationErrorService extends BaseService
{
    /**
     * `$validator` is deliberately untyped, as the helper's parameter was.
     *
     * The body needs only an `errors()` that returns a message bag, and 53 call sites across the
     * project reach this through the helper. Narrowing the signature to
     * `Illuminate\Contracts\Validation\Validator` would turn any caller passing something looser
     * into a TypeError, which is a behaviour change this refactor is not allowed to make.
     *
     * @return array<int, array{code: string, message: string}>
     */
    public function format($validator): array
    {
        return $this->formatMessages($validator->errors()->getMessages());
    }

    /**
     * The same list, from messages grouped by field (`['field' => ['first message', ...]]`) instead of a validator.
     *
     * For a controller that adds an error of its own after validation passed (a business rule, a caught exception) and so has no
     * validator to hand: it passes `[$field => [$message]]`. Same loop as `format()`, which now calls it (doc section 128).
     *
     * @param  array<string, array<int, string>>  $messages
     * @return array<int, array{code: string, message: string}>
     */
    public function formatMessages(array $messages): array
    {
        $err_keeper = [];
        foreach ($messages as $index => $error) {
            array_push($err_keeper, ['code' => $index, 'message' => translate($error[0])]);
        }

        return $err_keeper;
    }
}
