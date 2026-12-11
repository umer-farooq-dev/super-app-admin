<?php

namespace App\Rules;

use App\Traits\System\ValidationPresenceTrait;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;

/**
 * A store's TIN.
 *
 * Deliberately a SHAPE rule, not a country's format: this platform is deployed in many countries
 * and a tax number is 12 digits in one, alphanumeric in another (India's PAN), prefixed with a
 * country code in a third (EU VAT). So it asks for something that could be a tax number -- letters,
 * digits, dashes or spaces, at least one digit among them. There is no default maximum because the
 * accepted length varies by country; a caller may still opt into one when its jurisdiction has a
 * known limit.
 *
 * It applies on EVERY path that writes `tin`, edit included, by the owner's decision -- so a store
 * whose stored TIN predates this rule has to be corrected the next time that form is saved. The
 * presence half is unchanged: required where a store is created, nullable where one is edited, and
 * `blank()` returns early so a store with no TIN at all is still saveable.
 */
class TaxIdentificationNumber implements ValidationRule
{
    use ValidationPresenceTrait;

    /**
     * Starts with a letter or digit, then letters, digits, dashes and spaces, with at least one
     * digit somewhere -- which is what rejects a word someone typed to get past the field.
     */
    public const PATTERN = '/^(?=.*\d)[A-Za-z0-9][A-Za-z0-9\- ]*$/';

    public const MIN_LENGTH = null;

    public const MAX_LENGTH = null;

    public function __construct(
        private ?int $min = self::MIN_LENGTH,
        private ?int $max = self::MAX_LENGTH
    ) {}

    public static function rules(
        string $presence = 'required',
        ?int $min = self::MIN_LENGTH,
        ?int $max = self::MAX_LENGTH
    ): array {
        return [...self::presenceRules($presence), new self($min, $max)];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        // Length stays apart from the charset so the vendor is told which part is wrong instead of
        // one opaque "invalid format" -- the same reason PhoneNumber splits its own.
        $rules = ['regex:'.self::PATTERN];

        if ($this->min !== null) {
            $rules[] = 'min:'.$this->min;
        }

        if ($this->max !== null) {
            $rules[] = 'max:'.$this->max;
        }

        $validator = Validator::make([$attribute => $value], [$attribute => $rules], [
            $attribute.'.regex' => translate('messages.Please enter a valid TIN. Letters, numbers, dashes and spaces only, including at least one number.'),
            $attribute.'.min' => translate('messages.The TIN is too short.').' '.translate('messages.Minimum characters').': '.$this->min,
            $attribute.'.max' => translate('messages.The TIN is too long.').' '.translate('messages.Character limit').': '.$this->max,
        ]);

        foreach ($validator->errors()->get($attribute) as $message) {
            $fail($message);
        }
    }
}
