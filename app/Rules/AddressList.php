<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class AddressList implements ValidationRule
{
    public function __construct(private readonly int $maximum = 2) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $addresses = is_array($value) ? $value : json_decode((string) $value, true);

        if (! is_array($addresses) || ! array_is_list($addresses)) {
            $fail(translate('The :attribute must be a list of addresses, like :example', [
                'example' => '["Banani","Gulshan 1"]',
            ]));

            return;
        }

        if (count($addresses) > $this->maximum) {
            $fail(translate('The :attribute takes at most :count address(es).', ['count' => $this->maximum]));

            return;
        }

        foreach ($addresses as $address) {
            if (! is_string($address)) {
                $fail(translate('Every entry in :attribute must be text, and may be empty.'));

                return;
            }
        }
    }
}
