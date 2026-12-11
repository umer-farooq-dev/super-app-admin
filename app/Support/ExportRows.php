<?php

namespace App\Support;

/**
 * Hands rows to a spreadsheet writer one at a time instead of as one array.
 *
 * Moved here verbatim from `Helpers::Export_generator()` (doc section 125), which now delegates to it. It is a
 * generator: nothing runs until the first row is asked for, and `getReturn()` is `true` once it is exhausted.
 * 5 other files (item, store, Rental, Service) still go through the helper.
 */
final class ExportRows
{
    public static function generate($datas)
    {
        foreach ($datas as $data) {
            yield $data;
        }

        return true;
    }
}
