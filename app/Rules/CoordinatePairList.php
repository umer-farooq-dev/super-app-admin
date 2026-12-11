<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CoordinatePairList implements ValidationRule
{
    public function __construct(private readonly int $maximum = 2) {}

    /** Same both-shapes contract as CoordinatePair::parse(), for a list. */
    public static function parse(mixed $value): ?array
    {
        if ($value === null || $value === '' || $value === '[]' || $value === []) {
            return [];
        }

        $pairs = is_array($value) ? $value : json_decode((string) $value, true);

        return is_array($pairs) ? $pairs : null;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '' || $value === '[]') {
            return;
        }

        $pairs = self::parse($value);

        if (! is_array($pairs) || ! array_is_list($pairs)) {
            $fail(translate('The :attribute must be a list of latitude and longitude pairs, like :example', [
                'example' => '[[23.81,90.41]]',
            ]));

            return;
        }

        if (count($pairs) > $this->maximum) {
            $fail(translate('The :attribute takes at most :count stop(s).', ['count' => $this->maximum]));

            return;
        }

        foreach ($pairs as $index => $pair) {
            if (! is_array($pair)
                || array_keys($pair) !== [0, 1]
                || ! is_numeric($pair[0])
                || ! is_numeric($pair[1])
                || abs((float) $pair[0]) > 90
                || abs((float) $pair[1]) > 180) {
                $fail(translate('Stop :position of :attribute must be a latitude and longitude pair, like :example', [
                    'position' => $index + 1,
                    'example' => '[23.81,90.41]',
                ]));

                return;
            }
        }
    }
}
