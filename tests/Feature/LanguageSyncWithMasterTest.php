<?php

namespace Tests\Feature;

use App\Services\System\LanguageService;
use Tests\TestCase;

/**
 * A translated locale's file must carry a row for every key English has, or the admin Translate
 * screen cannot list it, saveKey() refuses it as unknown and the auto-translate batch never
 * queues it -- the language then reports as fully translated while the panel stays English.
 *
 * Works on a copy in the temp directory: the real locale files are not touched.
 */
class LanguageSyncWithMasterTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'lang').'.php';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    private function write(array $rows): void
    {
        file_put_contents($this->path, '<?php return '.var_export($rows, true).';');
    }

    private function rows(): array
    {
        return include $this->path;
    }

    private function masterKeys(): array
    {
        return array_keys(include base_path('resources/lang/en/messages.php'));
    }

    public function test_every_english_key_gets_a_row_and_existing_translations_are_kept(): void
    {
        $keys = $this->masterKeys();
        $this->assertNotEmpty($keys, 'en/messages.php must have keys');

        $kept = $keys[0];
        $this->write([$kept => 'ترجمة', 'a_key_english_does_not_have' => 'قديم']);

        $added = app(LanguageService::class)->syncWithMaster($this->path, 'ar');
        $rows = $this->rows();

        $this->assertSame(count($keys) - 1, $added);
        $this->assertSame('ترجمة', $rows[$kept], 'an existing translation must not be overwritten');
        $this->assertSame('قديم', $rows['a_key_english_does_not_have'], 'a row English lacks must be left alone');

        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $rows);
        }
    }

    public function test_it_is_idempotent(): void
    {
        $this->write([]);
        $service = app(LanguageService::class);

        $this->assertGreaterThan(0, $service->syncWithMaster($this->path, 'ar'));
        $this->assertSame(0, $service->syncWithMaster($this->path, 'ar'));
    }

    public function test_a_topped_up_row_reads_as_pending_not_translated(): void
    {
        $this->write([]);
        $service = app(LanguageService::class);
        $service->syncWithMaster($this->path, 'ar');

        $rows = $this->rows();
        $key = $this->masterKeys()[0];

        $this->assertFalse(
            $service->isTranslatedValue('ar', $key, $rows[$key]),
            'a row holding the English text is untranslated work, not a translation'
        );
    }

    public function test_the_source_locale_is_left_alone(): void
    {
        $this->write(['Only' => 'Only']);

        $this->assertSame(0, app(LanguageService::class)->syncWithMaster($this->path, 'en'));
        $this->assertSame(['Only' => 'Only'], $this->rows());
    }
}
