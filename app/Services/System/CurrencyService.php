<?php

namespace App\Services\System;

use App\Models\Currency;
use App\Services\BaseService;
use App\Support\Cache\ApiCache;
use Illuminate\Support\Facades\Config;

class CurrencyService extends BaseService
{
    public function code(): mixed
    {
        if (! config('currency')) {
            $currency = app(BusinessSettingService::class)->value('currency');
            Config::set('currency', $currency);
        } else {
            $currency = config('currency');
        }

        return $currency;
    }

    public function format(mixed $value): string
    {
        if (! config('currency_symbol_position')) {
            $position = app(BusinessSettingService::class)->value('currency_symbol_position');
            Config::set('currency_symbol_position', $position);
        } else {
            $position = config('currency_symbol_position');
        }

        $amount = number_format((float) $value, config('round_up_to_digit'));
        $symbol = $this->symbol();

        return $position == 'right' ? $amount.' '.$symbol : $symbol.' '.$amount;
    }

    public function symbol(): mixed
    {
        if (config('currency_symbol')) {
            return config('currency_symbol');
        }

        $symbol = Currency::where(['currency_code' => $this->code()])->first()?->currency_symbol;
        Config::set('currency_symbol', $symbol);

        return $symbol;
    }

    public function findConfiguredSymbol(): mixed
    {
        return ApiCache::remember('business_settings', 'currency_symbol', function () {
            return Currency::where(['currency_code' => $this->code()])->first()->currency_symbol;
        });
    }

    /**
     * Every amount in a map, formatted, keys kept.
     *
     * The admin store and rental provider overview screens each built this with an `array_map` over
     * `Helpers::format_currency` in the controller, which is a one-line delegate to `format()`
     * below (doc section 107).
     *
     * @param  array<string, mixed>  $amounts
     * @return array<string, string>
     */
    public function formatMap(array $amounts): array
    {
        return array_map(fn ($amount) => $this->format($amount), $amounts);
    }

    /**
     * A large money figure shortened to K/M/B/T, with the currency symbol on its configured side.
     *
     * `Helpers::number_format_short()` moved here verbatim (doc section 120), which now delegates
     * to it. Two `self::` hops were rewritten to their real owners and nothing else changed.
     *
     * The thresholds are deliberately 900 rather than 1000: 950 shows as "0.95K" and not "950",
     * which is how the dashboard tiles have always read.
     *
     * The symbol position is memoised in the session, as it was. That is a read-through cache on a
     * business setting, so a position changed in settings only reaches a given admin on their next
     * session -- preserved rather than fixed, because this move is not allowed to change behaviour.
     */
    public function formatShort($n)
    {
        if ($n < 900) {
            $n = $n;
            $suffix = '';
        } elseif ($n < 900000) {
            $n = $n / 1000;
            $suffix = 'K';
        } elseif ($n < 900000000) {
            $n = $n / 1000000;
            $suffix = 'M';
        } elseif ($n < 900000000000) {
            $n = $n / 1000000000;
            $suffix = 'B';
        } else {
            $n = $n / 1000000000000;
            $suffix = 'T';
        }

        if (! session()->has('currency_symbol_position')) {
            $currency_symbol_position = app(BusinessSettingService::class)->value('currency_symbol_position');
            session()->put('currency_symbol_position', $currency_symbol_position);
        }
        $currency_symbol_position = session()->get('currency_symbol_position');

        return $currency_symbol_position == 'right' ? number_format($n, config('round_up_to_digit')).$suffix.' '.$this->symbol() : $this->symbol().' '.number_format($n, config('round_up_to_digit')).$suffix;
    }

    /**
     * The smallest price step the shop works in, as a string such as `0.01`: ten to the minus
     * `round_up_to_digit`, written with that many decimals. Used as the lower bound of price fields.
     *
     * Moved here verbatim from `Helpers::getDecimalPlaces()` (doc section 125), which now delegates to it.
     * The name there is misleading: it returns a step, not a count of decimal places.
     * 88 calls in 45 other files still go through the helper, most of them price fields in views.
     */
    public function minimumStep()
    {
        $decimalPlaces = (int) config('round_up_to_digit') ?? 2;

        return number_format(pow(10, -$decimalPlaces), $decimalPlaces, '.', '');

    }
}
