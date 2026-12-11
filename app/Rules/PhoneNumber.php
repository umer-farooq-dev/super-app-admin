<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use App\Traits\System\ValidationPresenceTrait;

class PhoneNumber implements ValidationRule
{
    use ValidationPresenceTrait;

    /**
     * The characters a phone number may be written with. Deliberately generous -- a number gets
     * pasted as "+880 (171) 234-5678" as often as it is typed bare -- so it says nothing about
     * how much of it is actually a number. That is what the digit count below is for.
     */
    public const PATTERN = '/^([0-9\s\-\+\(\)]*)$/';

    /** Both bounds count DIGITS, not the characters the number was written with. */
    public const MIN_LENGTH = 10;

    public const MAX_LENGTH = 20;

    public function __construct(
        private ?int $min = self::MIN_LENGTH,
        private ?int $max = self::MAX_LENGTH
    ) {}

    public static function rules(
        string $presence = 'required',
        mixed $unique = null,
        ?int $min = self::MIN_LENGTH,
        ?int $max = self::MAX_LENGTH
    ): array {
        $rules = [...self::presenceRules($presence), new self($min, $max)];

        if ($unique !== null) {
            $rules[] = is_string($unique) ? 'unique:'.$unique : $unique;
        }

        return $rules;
    }

    /**
     * The bounds used to count the characters of the whole string, separators included, which let
     * a value with no number in it through: ten hyphens are ten characters, so "----------" cleared
     * `min:10` and was stored as somebody's phone number. The pattern could not catch it either,
     * since it allows those separators on purpose. Count the digits instead -- the formatting is
     * the caller's business, the number is ours.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $value = (string) $value;

        if (! preg_match(self::PATTERN, $value)) {
            $fail(translate('messages.Please enter a valid phone number.'));

            return;
        }

        $digits = strlen(preg_replace('/\D+/', '', $value));

        // Separately from the bounds, because a caller may pass min: null and a string of
        // punctuation is still not a phone number.
        if ($digits === 0) {
            $fail(translate('messages.Please enter a valid phone number.'));

            return;
        }

        if ($this->min !== null && $digits < $this->min) {
            $fail(translate('messages.The phone number is too short.').' '.translate('Minimum digits').': '.$this->min);

            return;
        }

        if ($this->max !== null && $digits > $this->max) {
            $fail(translate('messages.The phone number is too long.').' '.translate('Digit limit').': '.$this->max);
        }
    }
}
