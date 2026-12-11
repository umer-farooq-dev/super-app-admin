<?php

namespace App\Services\System;

use App\CentralLogics\Helpers;
use App\Models\EmailTemplate;
use App\Models\Translation;
use App\Services\BaseService;

/**
 * The email-format screens: one template row per (audience, event) pair, plus a translation row per
 * locale for each of its six text fields.
 *
 * Written for the Service module's screen (doc section 104). The **same** 237-line save exists in
 * `Modules/Rental/.../Admin/SettingsController` and in core `Admin/BusinessSettingsController`;
 * both can move onto this when their slices run (recorded in section 13). What stays with each
 * screen is its own tab map — the three surfaces offer different events — and its own model class.
 */
class EmailTemplateService extends BaseService
{
    /**
     * The six translated fields, and the three different rules they are written under.
     *
     * - `present_first`: the field is optional on the form, and when it was not sent at all nothing
     *   is written for any locale — `body_2` is the only one.
     * - `present_in_guard`: the emptiness test also checks the field was sent, which `button_name`
     *   does and the other four do not.
     * - `fallback`: what a locale gets when it is the default language **and** its box was left
     *   empty. Every field copies the posted default value, except `body_2`, which copies what was
     *   just saved on the row.
     *
     * These are not tidied into one rule on purpose: they are what the three screens do today, and
     * the differences are small enough to be accidental. Changing them is a product decision.
     */
    private const FIELDS = [
        'title' => ['present_first' => false, 'present_in_guard' => false, 'fallback' => 'posted'],
        'body' => ['present_first' => false, 'present_in_guard' => false, 'fallback' => 'posted'],
        'body_2' => ['present_first' => true, 'present_in_guard' => false, 'fallback' => 'saved'],
        'button_name' => ['present_first' => false, 'present_in_guard' => true, 'fallback' => 'posted'],
        'footer_text' => ['present_first' => false, 'present_in_guard' => false, 'fallback' => 'posted'],
        'copyright_text' => ['present_first' => false, 'present_in_guard' => false, 'fallback' => 'posted'],
    ];

    /** The four images the format screens can replace, each kept when nothing new is sent. */
    private const IMAGES = ['background_image', 'image', 'logo', 'icon'];

    /** Which locale index the default values come from. */
    public function defaultIndex(array $lang): int|string|false
    {
        return array_search('default', $lang);
    }

    public function findOrNew(string $modelClass, string $type, string $emailType)
    {
        return $modelClass::where('type', $type)->where('email_type', $emailType)->first() ?? new $modelClass;
    }

    /**
     * The template row itself.
     *
     * The nine social and policy flags are written as `'1'` or `0` exactly as they were — a string
     * and an int in the same column, which the column's own type then settles.
     */
    public function save($template, array $d, $files, string $type, string $emailType): void
    {
        $default = $this->defaultIndex($d['lang']);

        $template->title = $d['title'][$default];
        $template->body = $d['body'][$default];
        $template->body_2 = ($d['body_2'] ?? null) ? $d['body_2'][$default] : null;
        $template->button_name = ($d['button_name'] ?? null) ? $d['button_name'][$default] : '';
        $template->footer_text = $d['footer_text'][$default];
        $template->copyright_text = $d['copyright_text'][$default];

        foreach (self::IMAGES as $image) {
            $template->{$image} = array_key_exists($image, $d)
                ? Helpers::update('email_template/', $template->{$image}, 'png', $files[$image] ?? null)
                : $template->{$image};
        }

        $template->email_type = $emailType;
        $template->type = $type;
        $template->button_url = $d['button_url'] ?? '';
        $template->email_template = $d['email_template'] ?? null;

        foreach (['privacy', 'refund', 'cancelation', 'contact', 'facebook', 'instagram',
            'twitter', 'linkedin', 'pinterest'] as $flag) {
            $template->{$flag} = ($d[$flag] ?? null) ? '1' : 0;
        }

        $template->save();
    }

    /**
     * The per-locale rows, one per field per posted locale.
     *
     * `default` itself is never written — it lives on the template row. Everything else follows the
     * per-field rules in `FIELDS`.
     */
    public function syncTranslations($template, array $d, string $modelClass): void
    {
        $defaultLang = str_replace('_', '-', app()->getLocale());
        $default = $this->defaultIndex($d['lang']);

        foreach ($d['lang'] as $index => $key) {
            foreach (self::FIELDS as $field => $rule) {
                $sent = $d[$field] ?? null;

                if ($rule['present_first'] && ! $sent) {
                    continue;
                }

                $isDefaultLangAndEmpty = $rule['present_in_guard']
                    ? ($defaultLang == $key && ! ($sent && $sent[$index]))
                    : ($defaultLang == $key && ! ($sent[$index]));

                if ($isDefaultLangAndEmpty) {
                    if ($key != 'default') {
                        $this->writeTranslation($template, $modelClass, $key, $field,
                            $rule['fallback'] === 'saved'
                                ? $template->{$field}
                                : ($sent[$default] ?? ''));
                    }

                    continue;
                }

                if ($sent && $sent[$index] && $key != 'default') {
                    $this->writeTranslation($template, $modelClass, $key, $field, $sent[$index]);
                }
            }
        }
    }

    private function writeTranslation($template, string $modelClass, string $locale, string $key, $value): void
    {
        Translation::updateOrInsert(
            [
                'translationable_type' => $modelClass,
                'translationable_id' => $template->id,
                'locale' => $locale,
                'key' => $key,
            ],
            ['value' => $value]
        );
    }

    /** The business-settings flag behind one tab, for one audience. */
    public function updateStatus(string $settingKey, mixed $status): void
    {
        Helpers::businessUpdateOrInsert(['key' => $settingKey], ['value' => $status]);
    }

    /** The row an email-template form is about to write, created in memory if absent. */
    public function panelRowForWrite(string $type, string $emailType): EmailTemplate
    {
        return EmailTemplate::where('type', $type)
            ->where('email_type', $emailType)
            ->firstOrNew();
    }
}
