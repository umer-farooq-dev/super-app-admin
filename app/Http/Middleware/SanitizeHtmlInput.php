<?php

namespace App\Http\Middleware;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;

class SanitizeHtmlInput extends TransformsRequest
{
    private const RICH_FIELDS = '/description|desc|body|content|policy|terms|conditions|about|answer|template|page/i';

    private const UNTOUCHED_FIELDS = ['password', 'current_password', 'password_confirmation'];

    private static ?HTMLPurifier $purifier = null;

    protected function transform($key, $value)
    {
        if (! is_string($value) || ! str_contains($value, '<')) {
            return $value;
        }

        $field = $this->fieldName((string) $key);

        if (in_array($field, self::UNTOUCHED_FIELDS, true)) {
            return $value;
        }

        return preg_match(self::RICH_FIELDS, $field) ? $this->purifier()->purify($value) : $this->stripTags($value);
    }

    private function fieldName(string $key): string
    {
        $names = array_filter(explode('.', $key), fn (string $part) => ! ctype_digit($part));

        return (string) end($names);
    }

    private function stripTags(string $value): string
    {
        do {
            $before = $value;
            $value = preg_replace('/<\/?[a-z!?][^>]*>/i', '', $value);
        } while ($value !== $before);

        return preg_replace('/<(?=[a-z\/!?])/i', '', $value);
    }

    private function purifier(): HTMLPurifier
    {
        if (! self::$purifier) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $config->set('Attr.AllowedFrameTargets', ['_blank']);
            self::$purifier = new HTMLPurifier($config);
        }

        return self::$purifier;
    }
}
