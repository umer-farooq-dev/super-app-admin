<?php

namespace App\Support;

/**
 * A `#rrggbb` colour as the `r, g, b` text the CSS variables of the landing pages use.
 *
 * Moved here verbatim from `Helpers::hex_to_rbg()` (doc section 126), which now delegates to it (the name there has
 * the letters swapped). A value that is not `#rrggbb` is not rejected: `sscanf` gives nulls and the text comes out
 * as `, , `. No caller is left on the helper.
 */
final class HexColor
{
    public static function toRgb($color)
    {
        [$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
        $output = "$r, $g, $b";

        return $output;
    }
}
