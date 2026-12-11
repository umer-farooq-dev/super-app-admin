<?php

namespace App\Support;

/**
 * Excel's per-cell character ceiling, checked before a spreadsheet download starts.
 *
 * FastExcel streams the file as it writes it, so a cell over 32,767 characters throws from
 * OpenSpout after the headers have gone out: the browser gets half a response and shows
 * ERR_INVALID_RESPONSE, and the user never learns which row did it. Checking the built rows
 * first lets the page say so instead.
 *
 * The value is reported, never cut to fit: a truncated description would come straight back
 * through bulk import in update mode and overwrite the full text.
 */
final class ExportCellLimit
{
    // OpenSpout's WorksheetManager::MAX_CHARACTERS_PER_CELL, measured the same way (mb_strlen).
    public const MAX_CHARACTERS = 32767;

    /**
     * The first cell in `$rows` that Excel cannot hold, or null when every cell fits.
     *
     * @return array{id: mixed, column: string, length: int}|null
     */
    public static function firstOverflow(iterable $rows, string $idKey = 'Id'): ?array
    {
        foreach ($rows as $row) {
            foreach ($row as $column => $value) {
                if (! is_string($value)) {
                    continue;
                }

                $length = mb_strlen($value);

                if ($length > self::MAX_CHARACTERS) {
                    return ['id' => $row[$idKey] ?? null, 'column' => (string) $column, 'length' => $length];
                }
            }
        }

        return null;
    }

    /** The overflow as one line for a flash message, e.g. "… : Id 660, Description (36,841 / 32,767)". */
    public static function message(array $overflow): string
    {
        return translate('messages.A value is too long for an Excel cell. Shorten it and export again')
            .': Id '.$overflow['id'].', '.$overflow['column']
            .' ('.number_format($overflow['length']).' / '.number_format(self::MAX_CHARACTERS).')';
    }
}
