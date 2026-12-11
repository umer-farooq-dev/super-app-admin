<?php

namespace App\Services\System;

use Carbon\Carbon;

/**
 * How a date or a time is written for a human, in their language.
 *
 * Two things decide the output and neither belongs in a controller: the request's locale, which
 * translates the month and the meridiem, and `config('timeformat')`, which the admin sets and
 * ConfigServiceProvider rewrites from `business_settings` at boot. A screen that formats a date by
 * hand gets the locale wrong, the pattern wrong, or both.
 *
 * `Helpers::{date_format,time_format,time_date_format}()` are thin delegates to this class, so the
 * ~537 call sites that still go through them — mostly blades — keep working and there is still only
 * one implementation.
 *
 * Carbon's parsing quirks are passed through on purpose rather than tidied up, because callers
 * already depend on them: null and '' both read as "now", and an impossible date overflows the way
 * Carbon overflows it ('2026-02-29' becomes 1 March). Changing that here would change what hundreds
 * of existing screens print.
 */
class DateTimeFormatService
{
    private const DATE = 'd M Y';

    public function date(mixed $value): string
    {
        return $this->translated($value, self::DATE);
    }

    public function time(mixed $value): string
    {
        return $this->translated($value, $this->pattern());
    }

    public function dateTime(mixed $value): string
    {
        return $this->translated($value, self::DATE.' '.$this->pattern());
    }

    private function pattern(): string
    {
        return config('timeformat') ?? 'H:i';
    }

    private function translated(mixed $value, string $format): string
    {
        return Carbon::parse($value)->locale(app()->getLocale())->translatedFormat($format);
    }
}
