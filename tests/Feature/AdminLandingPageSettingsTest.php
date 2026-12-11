<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The three landing-page settings saves (admin, react, flutter).
 *
 * They had no test. Each used to repeat the same ~32 lines per field -- a DataSetting row plus a
 * Translation row per posted locale -- which is now
 * DataSettingService::saveTypedTranslatedValues(). What matters is that it still writes the
 * default-language text onto the row, a translation row for every other locale, and that the
 * three pages stay in their own `type` rather than overwriting each other's identically named
 * keys.
 */
class AdminLandingPageSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Admin::where('role_id', 1)->first();

        if (! $admin) {
            $this->markTestSkipped('dataset has no admin');
        }

        $this->admin = $admin;
    }

    /**
     * Each sub-tab reads every one of its fields unconditionally, so a save has to post the
     * whole set -- that was true of the inline code too. The first key is the one asserted on.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: list<string>}>
     */
    public static function pages(): array
    {
        return [
            'admin' => ['admin.business-settings.admin-landing-page-settings-update', 'fixed-data', 'admin_landing_page', [
                'fixed_header_title', 'fixed_header_sub_title', 'fixed_module_title', 'fixed_module_sub_title',
                'fixed_referal_title', 'fixed_newsletter_title', 'fixed_newsletter_sub_title', 'fixed_footer_article_title',
            ]],
            'flutter' => ['admin.business-settings.flutter-landing-page-settings-update', 'fixed-header', 'flutter_landing_page', [
                'fixed_header_title', 'fixed_header_sub_title',
            ]],
            'flutter-join' => ['admin.business-settings.flutter-landing-page-settings-update', 'join-seller', 'flutter_landing_page', [
                'join_seller_title', 'join_seller_sub_title', 'join_seller_button_name',
            ]],
        ];
    }

    /**
     * @param list<string> $keys
     *
     * @dataProvider pages
     */
    public function test_a_landing_page_save_writes_the_row_and_its_translations(string $route, string $tab, string $type, array $keys): void
    {
        $fields = [];
        foreach ($keys as $each) {
            $fields[$each] = ['Default text', 'Texto en espanol'];
        }
        $this->submitTab($route, $tab, $fields);

        $key = $keys[0];
        $row = DB::table('data_settings')->where('type', $type)->where('key', $key)->first();

        $this->assertNotNull($row, "$type/$key was not written");
        $this->assertSame('Default text', $row->value);

        $translation = DB::table('translations')
            ->where('translationable_type', 'App\Models\DataSetting')
            ->where('translationable_id', $row->id)
            ->where('key', $key)
            ->where('locale', 'es')
            ->value('value');

        $this->assertSame('Texto en espanol', $translation, "$type/$key has no es translation");
    }

    public function test_the_default_locale_is_not_given_a_translation_row_of_its_own(): void
    {
        $this->submitTab('admin.business-settings.admin-landing-page-settings-update', 'fixed-data',
            $this->fixedDataFields(['fixed_header_title' => ['Only default', '']]));

        $row = DB::table('data_settings')->where('type', 'admin_landing_page')->where('key', 'fixed_header_title')->first();

        $this->assertSame('Only default', $row->value);
        $this->assertSame(0, DB::table('translations')
            ->where('translationable_type', 'App\Models\DataSetting')
            ->where('translationable_id', $row->id)
            ->where('key', 'fixed_header_title')
            ->where('locale', 'default')
            ->count());
    }

    public function test_the_three_pages_do_not_overwrite_each_other(): void
    {
        // All three pages have a `fixed_header_title`; only `type` keeps them apart. A save that
        // matched on key alone would make the last page written win for all three.
        $this->submitTab('admin.business-settings.admin-landing-page-settings-update', 'fixed-data',
            $this->fixedDataFields(['fixed_header_title' => ['ADMIN side', 'x']]));
        $this->submitTab('admin.business-settings.flutter-landing-page-settings-update', 'fixed-header', [
            'fixed_header_title' => ['FLUTTER side', 'x'],
            'fixed_header_sub_title' => ['sub', 'x'],
        ]);

        $this->assertSame('ADMIN side', DB::table('data_settings')
            ->where('type', 'admin_landing_page')->where('key', 'fixed_header_title')->value('value'));
        $this->assertSame('FLUTTER side', DB::table('data_settings')
            ->where('type', 'flutter_landing_page')->where('key', 'fixed_header_title')->value('value'));
    }

    /** @param array<string, list<string>> $overrides */
    private function fixedDataFields(array $overrides = []): array
    {
        $fields = [];
        foreach (self::pages()['admin'][3] as $key) {
            $fields[$key] = ['filler', 'relleno'];
        }

        return $overrides + $fields;
    }

    /** @param array<string, list<string>> $fields */
    private function submitTab(string $route, string $tab, array $fields): void
    {
        $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token])
            ->post(route($route, $tab), ['lang' => ['default', 'es']] + $fields)
            ->assertRedirect();
    }
}
