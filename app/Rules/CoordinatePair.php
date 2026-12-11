<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CoordinatePair implements ValidationRule
{
    /**
     * The rule accepts a pair either as an array or as a JSON string, so every reader of one has
     * to accept both too. `json_decode()` on an array is a TypeError, which is how the natural
     * JSON shape the error message asks for used to end the request in a 500.
     */
    public static function parse(mixed $value): ?array
    {
        $pair = is_array($value) ? $value : json_decode((string) $value, true);

        return is_array($pair) ? $pair : null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pair = self::parse($value);

        if (! is_array($pair)
            || array_keys($pair) !== [0, 1]
            || ! is_numeric($pair[0])
            || ! is_numeric($pair[1])
            || abs((float) $pair[0]) > 90
            || abs((float) $pair[1]) > 180) {
            $fail(translate('The :attribute must be a latitude and longitude pair, like :example', [
                'example' => '[23.81,90.41]',
            ]));
        }
    }
}
