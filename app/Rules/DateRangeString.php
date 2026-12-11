<?php

namespace App\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Throwable;

class DateRangeString implements ValidationRule
{
    private const SEPARATOR = ' - ';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = explode(self::SEPARATOR, (string) $value);

        if (count($parts) !== 2) {
            $fail(translate('The :attribute must be two dates, like :example', [
                'example' => '2026-01-01 - 2026-12-31',
            ]));

            return;
        }

        [$start, $end] = array_map('trim', $parts);

        $startDate = $this->parse($start);
        $endDate = $this->parse($end);

        if ($startDate === null || $endDate === null) {
            $fail(translate('The :attribute must be two real dates, like :example', [
                'example' => '2026-01-01 - 2026-12-31',
            ]));

            return;
        }

        if ($endDate->lessThan($startDate)) {
            $fail(translate('The :attribute cannot end before it starts'));
        }
    }

    private function parse(string $date): ?Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $date);
        } catch (Throwable) {
            return null;
        }

        return $parsed && $parsed->format('Y-m-d') === $date ? $parsed : null;
    }
}
