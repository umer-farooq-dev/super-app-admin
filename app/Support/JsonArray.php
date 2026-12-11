<?php

namespace App\Support;

/**
 * A JSON column or loosely-typed value as a plain array.
 *
 * The body of `Helpers::decodeJsonToArray()`, moved here verbatim (doc section 121); the helper now
 * delegates to it. It is a pure function with 46 callers across resources, services, traits,
 * module code and a model -- which is why it lives in `Support` and not behind a service.
 *
 * Accepts an array (returned as is), an object (round-tripped through JSON), or a JSON string.
 * Anything else, an empty string, or a string that does not decode to an array, gives `$default`.
 */
final class JsonArray
{
    public static function decode($value, $default = [])
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_object($value)) {
            return json_decode(json_encode($value), true) ?? $default;
        }

        if (! is_string($value) || $value === '') {
            return $default;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : $default;
    }
}
