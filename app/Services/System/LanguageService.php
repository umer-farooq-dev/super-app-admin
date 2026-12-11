<?php

namespace App\Services\System;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The admin Language screens: which locales exist, and what is in their messages.php
 * (doc section 70).
 *
 * Two stores, kept in step by hand:
 *  - the `system_language` business setting -- a JSON list of {id, code, direction, status,
 *    default} -- plus a `language` setting holding just the codes, which other code reads;
 *  - `resources/lang/{code}/messages.php`, a plain `<?php return [...]` file of roughly 11k rows.
 *
 * Every write to the file rewrites the whole ~850KB of it, which is why the bulk endpoint exists.
 *
 * `{lang}` arrives as a raw route segment and is concatenated into a filesystem path, so nothing
 * here touches the disk before `filePath()` has confirmed the locale is one of the configured
 * ones.
 */
class LanguageService
{
    /** Row counts the translate screen offers; anything else falls back to the default. */
    public const PER_PAGE_OPTIONS = [25, 50, 100, 200];

    /** A locale code we are willing to put in a path. */
    public const CODE_PATTERN = '/^[A-Za-z0-9_-]{2,10}$/';

    /**
     * `sourceLabel()` runs a regex per key and is asked for the same keys over and over -- once
     * per row on the translate screen, and once per language on the index. Memoised per request,
     * not per language: the key set is shared, so the second language reads the first one's work.
     */
    private array $sourceLabels = [];

    public function __construct(
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    // ---------------------------------------------------------------- the configured locales

    /**
     * The configured locales, seeding English on a fresh install.
     */
    public function configured(): array
    {
        $setting = BusinessSetting::where('key', 'system_language')->first();

        if (! $setting) {
            Helpers::insert_business_settings_key('system_language', '[{"id":1,"direction":"ltr","code":"en","status":1,"default":true}]');
            $setting = BusinessSetting::where('key', 'system_language')->first();
        }

        return json_decode($setting?->value, true) ?? [];
    }

    /**
     * The same list without the fresh-install seeding, for the write paths -- they all ran off a
     * plain read and would have been a different call order with the seed in it.
     */
    private function stored(): array
    {
        return json_decode(BusinessSetting::where('key', 'system_language')->first()?->value, true) ?? [];
    }

    private function saveConfigured(array $langArray): void
    {
        $this->businessSettingService->saveValue('system_language', $langArray);
    }

    private function saveCodeList(array $codes): void
    {
        $this->businessSettingService->saveValue('language', json_encode($codes));
    }

    /**
     * One locale's row, rebuilt in the exact key order the screens were storing.
     *
     * `default` is derived when the row has no such key at all, which old rows do not: English is
     * the default and nothing else is.
     */
    private function row(array $data, array $overrides = []): array
    {
        return array_merge([
            'id' => $data['id'],
            'direction' => $data['direction'] ?? 'ltr',
            'code' => $data['code'],
            'status' => $data['status'],
            'default' => array_key_exists('default', $data) ? $data['default'] : ($data['code'] == 'en'),
        ], $overrides);
    }

    /**
     * What the index screen shows per locale.
     */
    public function listForIndex(): array
    {
        $languages = [];

        foreach ($this->configured() as $index => $data) {
            $code = (string) ($data['code'] ?? '');
            /* LANGUAGE_NAMES stores "English name - native spelling"
               ("Arabic - العربية"). Split so the card can print the native
               name underneath; codes with no entry fall back to the code. */
            [$name, $native] = array_pad(explode(' - ', Helpers::get_language_name($code), 2), 2, null);

            $languages[] = [
                'index' => $index,
                'code' => $code,
                'name' => $name,
                'native' => $native,
                'direction' => ($data['direction'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr',
                'status' => (int) ($data['status'] ?? 0) === 1,
                'default' => (bool) ($data['default'] ?? false),
                'progress' => $this->progress($code),
            ];
        }

        return $languages;
    }

    /**
     * Completion figures for a locale, so the list can show how much of each language is actually
     * written rather than just that it exists.
     *
     * Costs one include() and one pass over ~11k keys per language (~10ms). Returns null when the
     * file is missing, which the view renders as an explicit "file missing" state instead of a
     * misleading 0%.
     */
    public function progress(string $code): ?array
    {
        if (! preg_match(self::CODE_PATTERN, $code)) {
            return null;
        }

        $path = base_path('resources/lang/'.$code.'/messages.php');
        if (! file_exists($path)) {
            return null;
        }

        $data = include $path;
        if (! is_array($data)) {
            return null;
        }

        $total = 0;
        $translated = 0;

        foreach ($data as $key => $value) {
            if (is_null($value)) {
                continue;
            }
            $total++;
            if ($this->isTranslatedValue($code, $key, $value)) {
                $translated++;
            }
        }

        // ~850KB per language file; released before the next one is read.
        unset($data);

        return [
            'total' => $total,
            'translated' => $translated,
            'pending' => $total - $translated,
            'percentage' => $total > 0 ? round(($translated / $total) * 100, 1) : 0,
        ];
    }

    /**
     * Resolves the messages.php path for a locale, but only for locales that are actually
     * configured. `{lang}` is a raw route segment concatenated into a filesystem path, so it must
     * never be trusted as-is.
     */
    public function filePath($lang): ?string
    {
        if (! is_string($lang) || ! preg_match(self::CODE_PATTERN, $lang)) {
            return null;
        }

        $codes = array_column($this->stored(), 'code');
        $codes[] = (string) config('app.locale');
        if (! in_array($lang, $codes, true)) {
            return null;
        }

        $path = base_path('resources/lang/'.$lang.'/messages.php');

        return file_exists($path) ? $path : null;
    }

    public function direction($lang): string
    {
        foreach ($this->stored() as $data) {
            if (($data['code'] ?? null) === $lang) {
                return ($data['direction'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr';
            }
        }

        return 'ltr';
    }

    /**
     * Drop the cached translation set so the next page renders in the locale just chosen.
     */
    public function reloadTranslationCache(): void
    {
        Helpers::language_load();
    }

    /**
     * The direction to switch the session to when the admin picks a locale, falling back to the
     * site-wide setting for a locale that is not configured.
     */
    public function sessionDirection(string $locale): string
    {
        $direction = Helpers::get_business_settings('site_direction', false) ?? 'ltr';

        foreach ($this->stored() as $data) {
            if ($data['code'] == $locale) {
                $direction = $data['direction'] ?? 'ltr';
            }
        }

        return $direction;
    }

    // ---------------------------------------------------------------- per-row presentation

    /**
     * A row counts as translated when it has a value that is no longer the English source phrase.
     * English itself is the source, so any non-empty value there is complete.
     */
    public function isTranslatedValue($lang, $key, $value): bool
    {
        $value = trim((string) $value);

        if ($value === '') {
            return false;
        }

        if ($lang === 'en') {
            return true;
        }

        return strcasecmp($value, trim($this->sourceLabel($key))) !== 0;
    }

    /**
     * The English phrase a key stands for.
     *
     * Deliberately does NOT run the key through remove_invalid_charcaters(): that strips ' " ; < >,
     * so a key like 'Click Plus icon -> select App IDs -> click on Continue' rendered as
     * '... - select App IDs - ...' beside the untouched key, and the row read as two
     * near-identical duplicates. Only the underscore convention is unwound here, so the column
     * shows the real source text.
     */
    public function sourceLabel($key): string
    {
        $key = (string) $key;

        return $this->sourceLabels[$key]
            ??= ucfirst(trim(preg_replace('/\s+/u', ' ', preg_replace_callback(
                '/:[a-zA-Z_][a-zA-Z0-9_]*|_/',
                fn ($match) => $match[0] === '_' ? ' ' : $match[0],
                $key
            ))));
    }

    private function keyPlaceholders(string $key): array
    {
        return preg_match_all('/:[a-zA-Z_][a-zA-Z0-9_]*/', $key, $matches)
            ? array_values(array_unique($matches[0]))
            : [];
    }

    /**
     * Placeholders the key has and the translation dropped. Losing one means the rendered string
     * silently loses a value, so the write is refused rather than accepted.
     */
    public function missingPlaceholders(string $key, string $value): array
    {
        return array_values(array_filter(
            $this->keyPlaceholders($key),
            fn ($token) => ! str_contains($value, $token)
        ));
    }

    public function placeholderRefusal(array $missing): string
    {
        return translate('messages.Each placeholder is replaced with a value when the page renders.').' '.translate('messages.Keep these placeholders exactly as written').': '.implode(', ', $missing);
    }

    /**
     * Why an automatic lookup failed, in words the admin can act on.
     *
     * "Please try again" is the wrong advice for a rate limit -- retrying immediately is what
     * caused it -- so a throttled service says to wait instead. Anything else keeps the original
     * wording, because retrying really is the right move for a blip.
     */
    public function translationFailureMessage(): string
    {
        return Helpers::lastTranslationFailure() === 'rate_limited'
            ? translate('messages.Translation service is rate limiting this server, please wait a few minutes and try again')
            : translate('messages.Translation service did not respond, please try again');
    }

    // ---------------------------------------------------------------- the translate screen

    /**
     * The rows the translate screen lists, after the status and search filters, plus the
     * unfiltered stats.
     *
     * Only nulls are dropped. Blank values are exactly the rows that still need work, so they stay
     * listed instead of being invisible.
     *
     * @return array{rows: array, stats: array}
     */
    public function translateRows(string $path, string $lang, string $status, string $searchTerm): array
    {
        $full_data = array_filter(include $path, fn ($value) => ! is_null($value));

        $translated_count = 0;
        foreach ($full_data as $key => $value) {
            if ($this->isTranslatedValue($lang, $key, $value)) {
                $translated_count++;
            }
        }

        $total = count($full_data);
        $stats = [
            'total' => $total,
            'translated' => $translated_count,
            'pending' => $total - $translated_count,
            'percentage' => $total > 0 ? round(($translated_count / $total) * 100, 1) : 0,
        ];

        if ($status !== 'all') {
            $wanted = $status === 'translated';
            $full_data = array_filter($full_data, function ($value, $key) use ($lang, $wanted) {
                return $this->isTranslatedValue($lang, $key, $value) === $wanted;
            }, ARRAY_FILTER_USE_BOTH);
        }

        if ($searchTerm !== '') {
            $full_data = array_filter($full_data, function ($value, $key) use ($searchTerm) {
                return (stripos((string) $value, $searchTerm) !== false)
                    || (stripos($key, $searchTerm) !== false)
                    || (stripos($this->sourceLabel($key), $searchTerm) !== false);
            }, ARRAY_FILTER_USE_BOTH);
        }

        ksort($full_data);

        return ['rows' => $full_data, 'stats' => $stats];
    }

    /**
     * What one listed row shows, resolved here so the view never has to re-derive what
     * "translated" means.
     */
    public function presentRow(string $lang, $key, $value): array
    {
        return [
            'source' => $this->sourceLabel($key),
            'value' => (string) $value,
            'translated' => $this->isTranslatedValue($lang, $key, $value),
        ];
    }

    // ---------------------------------------------------------------- writing messages.php

    /** The locale whose file is the key list: the app's own, English unless configured otherwise. */
    private function masterLang(): string
    {
        return (string) (config('app.locale') ?: 'en');
    }

    /**
     * Give this language a row for every key the source locale has.
     *
     * `add()` starts a new locale from a copy of the source file, so the convention here is that
     * every locale file carries every key, and an untranslated row holds the English text --
     * which is how `isTranslatedValue()` tells the two apart. Arabic and Bengali predate that and
     * hold only the keys someone had already worked on: 3,839 and 3,546 against English's 10,208.
     * The missing ones were not listed on this screen, were refused by `saveKey()` as unknown, and
     * were never queued by the auto-translate batch -- so the language reported as fully
     * translated while most of the panel stayed English.
     *
     * The gap also reopens on its own, because a newly written English string is collected into
     * `en/messages.php` alone. Topping up here means opening the screen closes it again.
     *
     * The value written is the same string `translate()` already falls back to for a key the
     * locale has no row for, so nothing renders differently: the rows become listed and
     * translatable, that is the whole change.
     *
     * @return int how many rows were added
     */
    public function syncWithMaster(string $path, string $lang): int
    {
        if ($lang === $this->masterLang()) {
            return 0;
        }

        $masterPath = base_path('resources/lang/'.$this->masterLang().'/messages.php');

        if (! file_exists($masterPath)) {
            return 0;
        }

        $rows = include $path;
        $rows = is_array($rows) ? $rows : [];
        $masterRows = include $masterPath;
        $added = 0;

        foreach (array_keys(is_array($masterRows) ? $masterRows : []) as $key) {
            if (! array_key_exists($key, $rows)) {
                $rows[$key] = $this->sourceLabel($key);
                $added++;
            }
        }

        if ($added > 0) {
            $this->writeRows($path, $rows);
        }

        return $added;
    }

    private function writeRows(string $path, array $rows): void
    {
        file_put_contents($path, '<?php return '.var_export($rows, true).';', LOCK_EX);
    }

    /**
     * Save one translation.
     *
     * Edit-only. This endpoint saves a translation for a key that is already in the file; letting
     * it create keys means any POST body becomes a permanent row in the admin Language table.
     *
     * @return array{code: int, body: array}
     */
    public function saveKey(string $path, string $lang, string $key, mixed $value): array
    {
        $full_data = include $path;

        if (! array_key_exists($key, $full_data)) {
            return ['code' => 422, 'body' => ['message' => 'Unknown translation key']];
        }

        $value = is_scalar($value) ? (string) $value : '';

        $missing = $this->missingPlaceholders($key, $value);
        if ($missing) {
            return ['code' => 422, 'body' => ['message' => $this->placeholderRefusal($missing)]];
        }

        $full_data[$key] = $value;
        $this->writeRows($path, $full_data);

        return ['code' => 200, 'body' => [
            'message' => 'updated',
            'translated' => $this->isTranslatedValue($lang, $key, $full_data[$key]),
        ]];
    }

    /**
     * @return array{code: int, body: array}
     */
    public function removeKey(string $path, string $key): array
    {
        $full_data = include $path;

        if (! array_key_exists($key, $full_data)) {
            return ['code' => 422, 'body' => ['message' => 'Unknown translation key']];
        }

        unset($full_data[$key]);
        $this->writeRows($path, $full_data);

        return ['code' => 200, 'body' => ['message' => 'removed']];
    }

    /**
     * Save every edited row in one write.
     *
     * `saveKey()` re-serialises the whole ~800KB file per request, so saving a page of 25 rows one
     * by one meant 25 full rewrites.
     *
     * @return array{code: int, body: array}
     */
    public function saveKeys(string $path, string $lang, mixed $translations): array
    {
        if (! is_array($translations) || count($translations) === 0) {
            return ['code' => 422, 'body' => ['message' => translate('messages.Nothing to update')]];
        }

        $full_data = include $path;
        $updated = [];
        $skipped = 0;
        $placeholder_errors = [];

        foreach ($translations as $key => $value) {
            $key = (string) $key;

            // Edit-only, same rule as saveKey().
            if (! array_key_exists($key, $full_data) || (! is_scalar($value) && ! is_null($value))) {
                $skipped++;
                continue;
            }

            $value = (string) $value;
            $missing = $this->missingPlaceholders($key, $value);

            if ($missing) {
                $placeholder_errors[$key] = $missing;
                $skipped++;
                continue;
            }

            $full_data[$key] = $value;
            $updated[$key] = $this->isTranslatedValue($lang, $key, $full_data[$key]);
        }

        if (count($updated) > 0) {
            $this->writeRows($path, $full_data);
        }

        return ['code' => 200, 'body' => [
            'message' => 'updated',
            'updated' => count($updated),
            'skipped' => $skipped,
            'states' => $updated,
            'placeholder_errors' => $placeholder_errors,
            'placeholder_message' => $placeholder_errors
                ? $this->placeholderRefusal(array_values(array_unique(array_merge(...array_values($placeholder_errors)))))
                : null,
        ]];
    }

    /**
     * Translate one row through the external service.
     *
     * @return array{code: int, body: array}
     */
    public function autoTranslateKey(string $path, string $lang, string $key): array
    {
        $full_data = include $path;

        // Same edit-only rule as saveKey().
        if (! array_key_exists($key, $full_data)) {
            return ['code' => 422, 'body' => ['message' => 'Unknown translation key']];
        }

        // Same English text the Source column shows, so the row translates what the admin is
        // looking at.
        $source = $this->sourceLabel($key);
        $translated = Helpers::auto_translator($source, 'en', $lang);

        // auto_translator() hands the source back when the call failed, so an unchanged string is a
        // failed lookup -- not a translation. Writing it would replace the row with English and
        // report it as done.
        if ($lang !== 'en' && strcasecmp(trim($translated), trim($source)) === 0) {
            return ['code' => 503, 'body' => ['message' => $this->translationFailureMessage()]];
        }

        $full_data[$key] = $translated;
        $this->writeRows($path, $full_data);

        return ['code' => 200, 'body' => [
            'translated_data' => $translated,
            'translated' => $this->isTranslatedValue($lang, $key, $translated),
        ]];
    }

    /**
     * One pass of the whole-language translation batch.
     *
     * The caller polls this. The first call finds no scratch queue and builds one from the rows
     * that still look like English, answering `data_prepared`; every later call drains 20 rows off
     * the queue and writes them back.
     *
     * Kept as one method on purpose: the queue file, the merge and the progress arithmetic are a
     * single state machine, and splitting it would make the "which pass am I in" question
     * implicit.
     */
    public function autoTranslateBatch(string $path, string $lang, int $translating_count): array
    {
        $data_filtered = [];
        $data_filtered_2 = [];
        $new_messages_path = dirname($path).'/new-messages.php';
        $count = 0;
        $start_time = now();
        $items_processed = 20;

        if (! file_exists($new_messages_path)) {
            $this->writeRows($new_messages_path, $data_filtered);
        }

        $translated_data = include $new_messages_path;
        $full_data = include $path;

        // The scratch queue outlives the file it was built from. Keys pruned from messages.php
        // since it was written must be dropped here, or the array_replace() below reintroduces
        // every one of them as a brand-new row.
        $translated_data = array_intersect_key($translated_data, $full_data);
        $translated_data_count = count($translated_data);

        if ($translated_data_count > 0) {
            foreach ($translated_data as $key_1 => $data_1) {
                if ($count > $items_processed) {
                    break;
                }
                $source = $this->sourceLabel($key_1);
                if (strlen($source) > 0) {
                    $translated = Helpers::auto_translator($source, 'en', $lang);

                    // Unchanged means the lookup failed. Leave the row as it was rather than
                    // stamping English over it, or the admin can never tell a failure from a
                    // translation.
                    if (strcasecmp(trim($translated), trim($source)) !== 0) {
                        $data_filtered_2[$key_1] = $translated;
                    }
                }
                unset($translated_data[$key_1]);
                $count++;
            }

            // A pass where every row came back unchanged is nearly always the service refusing us,
            // not 20 rows that happen to translate to themselves. Probe once with a sentence that
            // cannot plausibly be identical in the target language; if that fails too, stop
            // *before* the queue is written back, so an outage does not chew through thousands of
            // rows and report success.
            if ($count > 0 && count($data_filtered_2) === 0) {
                $probe = 'The delivery man has accepted your order.';

                if (strcasecmp(trim(Helpers::auto_translator($probe, 'en', $lang)), $probe) === 0) {
                    return [
                        'message' => $this->translationFailureMessage(),
                        'data' => 'error',
                    ];
                }
            }

            $this->writeRows($new_messages_path, $translated_data);

            // Edit-only, like every other write on this screen: translating a row may change its
            // value but never adds a row.
            $merged_data = array_replace($full_data, array_intersect_key($data_filtered_2, $full_data));

            file_put_contents($path, "<?php\n\nreturn ".var_export($merged_data, true).";\n", LOCK_EX);
            $renmaining_translated_data_count = count($translated_data);

            // The caller echoes back the total it was handed, which can be stale: reloading
            // mid-batch starts it at 0, and a queue built before keys were pruned reports more
            // rows than are left. Never let the denominator fall below the queue this pass started
            // with, or the bar reads over 100% / a "done" above "total".
            $translating_count = max($translating_count, $translated_data_count);

            $done = max($translating_count - $renmaining_translated_data_count, 0);
            $percentage = $translating_count > 0 ? ($done / $translating_count) * 100 : 100;
            $percentage = min(max($percentage, 1), 100);

            $end_time = now();
            $time_taken = $start_time->diffInSeconds($end_time);
            $rate_per_second = $time_taken > 0 ? $items_processed / $time_taken : 0.01;
            $total_time_needed = (int) ($renmaining_translated_data_count > 0 ? $renmaining_translated_data_count / $rate_per_second : 1);

            // % is an integer operator; $total_time_needed was a float, so PHP 8.1+ raised a
            // deprecation on every poll.
            $hours = intdiv($total_time_needed, 3600);
            $minutes = 2 + intdiv($total_time_needed % 3600, 60);
            $seconds = $total_time_needed % 60;

            return [
                'message' => translate('translating'), 'data' => 'translating', 'total' => $translating_count, 'percentage' => round($percentage, 1), 'hours' => $hours, 'minutes' => $minutes, 'seconds' => $seconds,
                'remaining' => $renmaining_translated_data_count,
                'done' => $done,
                'status' => $renmaining_translated_data_count > 0 ? 'pending' : 'done',
            ];
        }

        foreach ($full_data as $key => $data) {
            // A blank row is the most untranslated row there is, but '+' never matches '' so it
            // used to be skipped.
            if (trim((string) $data) === '' || preg_match('/^[\x20-\x7E\x{2019}]+$/u', $data)) {
                $data_filtered[$key] = $data;
            }
        }

        // Serialize once. Writing inside the loop re-wrote the whole ~800KB file on every one of
        // ~14k iterations.
        $this->writeRows($new_messages_path, $data_filtered);

        // Nothing left to queue. Reporting 'data_prepared' here sent the caller straight back to
        // this same branch, which rebuilt an empty queue and answered 'data_prepared' again -- the
        // batch never terminated once a language was fully translated.
        if (count($data_filtered) === 0) {
            return [
                'message' => translate('messages.All data is translated'), 'data' => 'success',
            ];
        }

        return [
            'message' => translate('Data prepared'), 'data' => 'data_prepared', 'total' => count($data_filtered),
        ];
    }

    // ---------------------------------------------------------------- adding / changing locales

    /**
     * Add a locale: copy English's file as the starting point and register the code.
     *
     * @return array{ok: bool, message: string}
     */
    public function add(string $code, ?string $direction): array
    {
        $stored = $this->stored();

        foreach ($stored as $data) {
            if ($data['code'] === $code) {
                return ['ok' => false, 'message' => 'Language already exists!'];
            }
        }

        $lang_array = [];
        $codes = [];

        // Pushed as-is, not through row(): this one path has always stored each existing row
        // exactly as it found it, only appending a derived `default` when the row had none. Going
        // through row() would rewrite the stored JSON's key order for every locale.
        foreach ($stored as $data) {
            if ($data['code'] != $code) {
                if (! array_key_exists('default', $data)) {
                    $data = array_merge($data, ['default' => $data['code'] == 'en']);
                }
                $lang_array[] = $data;
                $codes[] = $data['code'];
            }
        }
        $codes[] = $code;

        $dir = base_path('resources/lang/'.$code);
        if (! file_exists($dir)) {
            mkdir($dir, 0777, true);
        }

        // English is the source file, so a new locale starts as a full copy of it and every row
        // reads as untranslated until it is changed.
        file_put_contents($dir.'/messages.php', file_get_contents(base_path('resources/lang/en/messages.php')));

        $lang_array[] = [
            'id' => $code.count($stored) + 1,
            'code' => $code,
            'direction' => $direction,
            'status' => 0,
            'default' => false,
        ];

        $this->saveConfigured($lang_array);
        $this->saveCodeList($codes);

        return ['ok' => true, 'message' => 'Language Added!'];
    }

    /**
     * Flip a locale's active flag. The default locale cannot be switched off.
     *
     * @return array{ok: bool}
     */
    public function toggleStatus(string $code): array
    {
        $lang_array = [];

        foreach ($this->stored() as $data) {
            if ($data['code'] == $code) {
                if (array_key_exists('default', $data) && $data['default'] == true) {
                    return ['ok' => false];
                }
                $lang_array[] = $this->row($data, ['status' => $data['status'] == 1 ? 0 : 1]);
            } else {
                $lang_array[] = $this->row($data);
            }
        }

        $this->saveConfigured($lang_array);

        return ['ok' => true];
    }

    /**
     * Make a locale the default, which also activates it and demotes every other one.
     *
     * @return array{ok: bool}
     */
    public function makeDefault(string $code): array
    {
        $lang_array = [];

        foreach ($this->stored() as $data) {
            if ($data['code'] == $code) {
                if ($data['default'] == true) {
                    return ['ok' => false];
                }
                $lang_array[] = $this->row($data, ['status' => 1, 'default' => true]);
            } else {
                $lang_array[] = $this->row($data, ['status' => $data['status'], 'default' => false]);
            }
        }

        $this->saveConfigured($lang_array);

        return ['ok' => true];
    }

    /**
     * Change a locale's code and/or direction. A changed code renames its directory.
     */
    public function rename(?string $oldCode, ?string $code, ?string $direction): void
    {
        $lang_array = [];

        foreach ($this->stored() as $data) {
            if ($data['code'] == $oldCode) {
                $lang_array[] = $this->row($data, [
                    'direction' => $direction ?? 'ltr',
                    'code' => $code,
                ]);
            } else {
                $lang_array[] = $this->row($data);
            }
        }

        $this->saveConfigured($lang_array);

        if ($code != $oldCode) {
            $dir = base_path('resources/lang/'.$oldCode);
            if (File::isDirectory($dir)) {
                rename($dir, base_path('resources/lang/'.$code));
            }

            $this->saveCodeList(array_column($lang_array, 'code'));
        }
    }

    /**
     * Remove a locale and its directory.
     *
     * Deleting the default one promotes English back, so the panel is never left with no default.
     *
     * @return array{ok: bool}
     */
    public function remove(string $lang): array
    {
        $stored = $this->stored();

        foreach ($stored as $data) {
            if (($data['code'] ?? null) == $lang && ! empty($data['default'])) {
                return ['ok' => false];
            }
        }

        $del_default = false;
        foreach ($stored as $data) {
            if ($data['code'] == $lang && array_key_exists('default', $data) && $data['default'] == true) {
                $del_default = true;
            }
        }

        $lang_array = [];
        foreach ($stored as $data) {
            if ($data['code'] != $lang) {
                $lang_array[] = $this->row($data, [
                    'status' => ($del_default == true && $data['code'] == 'en') ? 1 : $data['status'],
                    'default' => ($del_default == true && $data['code'] == 'en') ? true : (array_key_exists('default', $data) ? $data['default'] : ($data['code'] == 'en')),
                ]);
            }
        }

        // A plain update(), not the service's saveValue(): this one has always written the array
        // itself rather than the JSON the other paths write, and the cache is cleared by hand
        // right after. Left as it was.
        BusinessSetting::where('key', 'system_language')->update([
            'value' => $lang_array,
        ]);
        Helpers::clearBusinessSettingsCache();

        $this->deleteDirectory(base_path('resources/lang/'.$lang));

        $languages = [];
        foreach (json_decode(BusinessSetting::where('key', 'language')->first()?->value, true) ?? [] as $data) {
            if ($data != $lang) {
                $languages[] = $data;
            }
        }
        if (in_array('en', $languages)) {
            unset($languages[array_search('en', $languages)]);
        }
        array_unshift($languages, 'en');

        $this->saveCodeList($languages);

        return ['ok' => true];
    }

    private function deleteDirectory(string $dir): void
    {
        if (! File::isDirectory($dir)) {
            return;
        }

        $it = new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($files as $file) {
            if ($file->isDir()) {
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }

        rmdir($dir);
    }

    /**
     * The language tabs a translation drawer renders: each locale with its display label.
     *
     * Four panel controllers built this identically -- `collect($locales)->map(fn ($locale) =>
     * ['code' => $locale, 'label' => Helpers::get_language_name($locale).'('.strtoupper($locale).')'])`
     * -- which was both a four-way duplication and each file's only `CentralLogics` call
     * (doc section 114).
     *
     * `LANGUAGE_NAMES` is read directly rather than through `Helpers::get_language_name()`, which is
     * just that lookup: the point is to remove the dependency, not move it one file along.
     * `array_key_exists` rather than `??` so a null entry would still answer null, exactly as the
     * helper does.
     *
     * @param  array<int, string>  $locales
     * @return list<array{code: string, label: string}>
     */
    public function tabOptions(array $locales): array
    {
        return collect($locales)->map(fn ($locale) => [
            'code' => $locale,
            'label' => (array_key_exists($locale, LANGUAGE_NAMES) ? LANGUAGE_NAMES[$locale] : $locale).'('.strtoupper($locale).')',
        ])->all();
    }

    /**
     * The configured locales that are also switched on, in configured order.
     *
     * Moved from `Helpers::active_extra_languages()`, which was the **only** non-delegate helper
     * three zone controllers called -- so rehoming these five lines is what let all three come off
     * the CentralLogics ratchet (doc section 116).
     *
     * Reads through the injected `BusinessSettingService` rather than the helper that wrapped it,
     * and keeps `array_intersect` + `array_values`: the order comes from `language`, the filter from
     * `system_language`, and re-indexing matters because the result is handed to Blade as a list.
     *
     * @return list<string>
     */
    public function activeExtraLocales(): array
    {
        $activeCodes = collect($this->businessSettingService->value('system_language') ?? [])
            ->where('status', 1)
            ->pluck('code')
            ->all();

        return array_values(array_intersect($this->businessSettingService->value('language') ?? [], $activeCodes));
    }
}
