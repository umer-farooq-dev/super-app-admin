<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminFeature;
use App\Models\AdminPromotionalBanner;
use App\Models\AdminSpecialCriteria;
use App\Models\FlutterSpecialCriteria;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The four landing-page repeater edit forms (promotional banner, feature, special criteria,
 * flutter special criteria).
 *
 * They had no test. Each repeated the same ~40-line `foreach ($request->lang …)` translation
 * loop, now TranslationService::addOrUpdate(). What matters is that the default-language text
 * still lands on the row itself and every other posted locale still gets its translation row
 * against the right model.
 */
class AdminLandingRepeaterTranslationTest extends TestCase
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

    /** @return array<string, array{0: string, 1: class-string, 2: list<string>}> */
    public static function forms(): array
    {
        return [
            'promotional banner' => ['admin.business-settings.promotional-update', AdminPromotionalBanner::class, ['title', 'sub_title']],
            'special criteria' => ['admin.business-settings.criteria-update', AdminSpecialCriteria::class, ['title']],
            'flutter criteria' => ['admin.business-settings.flutter-criteria-update', FlutterSpecialCriteria::class, ['title']],
        ];
    }

    /**
     * @param list<string> $fields
     *
     * @dataProvider forms
     */
    public function test_an_edit_saves_the_default_text_and_a_row_per_locale(string $route, string $model, array $fields): void
    {
        $row = $model::withoutGlobalScopes()->first();

        if (! $row) {
            $this->markTestSkipped('dataset has no '.class_basename($model));
        }

        $payload = ['lang' => ['default', 'es']];
        foreach ($fields as $field) {
            $payload[$field] = ['EN '.$field, 'ES '.$field];
        }

        $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token])
            ->post(route($route, $row->id), $payload)
            ->assertRedirect();

        // Read the column, not the model: these models resolve a translatable attribute through
        // their `translate` scope, so $fresh->title gives the locale's translation rather than
        // the default-language text that was just written to the row.
        $stored = (array) DB::table($row->getTable())->where('id', $row->id)->first();

        foreach ($fields as $field) {
            $this->assertSame('EN '.$field, $stored[$field], class_basename($model).".$field on the row");

            $this->assertSame('ES '.$field, DB::table('translations')
                ->where('translationable_type', $model)
                ->where('translationable_id', $row->id)
                ->where('key', $field)
                ->where('locale', 'es')
                ->value('value'), class_basename($model).".$field es translation");
        }
    }

    /**
     * D-92: the feature edit form validates `image` as required, so a text-only edit is refused
     * and nothing is saved -- the admin has to re-pick the image to fix a typo. Its three
     * siblings do not: criteria_update validates the image only when the row has none, and as
     * nullable. Recorded, not fixed: this slice moved translation writing and changed no rules.
     */
    public function test_a_feature_edit_is_refused_without_an_image(): void
    {
        $row = AdminFeature::withoutGlobalScopes()->first();

        if (! $row) {
            $this->markTestSkipped('dataset has no AdminFeature');
        }

        $before = DB::table($row->getTable())->where('id', $row->id)->value('title');

        $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token])
            ->post(route('admin.business-settings.feature-update', $row->id), [
                'lang' => ['default', 'es'],
                'title' => ['EN title', 'ES title'],
                'sub_title' => ['EN sub', 'ES sub'],
            ])
            ->assertSessionHasErrors('image');

        $this->assertSame($before, DB::table($row->getTable())->where('id', $row->id)->value('title'),
            'D-92 changed: the feature edit now saves without an image');
    }

    public function test_a_locale_left_blank_gets_no_translation_row(): void
    {
        $row = AdminSpecialCriteria::withoutGlobalScopes()->first();

        if (! $row) {
            $this->markTestSkipped('dataset has no AdminSpecialCriteria');
        }

        DB::table('translations')
            ->where('translationable_type', AdminSpecialCriteria::class)
            ->where('translationable_id', $row->id)
            ->where('locale', 'es')
            ->delete();

        $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token])
            ->post(route('admin.business-settings.criteria-update', $row->id), [
                'lang' => ['default', 'es'],
                'title' => ['Only default', ''],
            ])
            ->assertRedirect();

        $this->assertSame(0, DB::table('translations')
            ->where('translationable_type', AdminSpecialCriteria::class)
            ->where('translationable_id', $row->id)
            ->where('locale', 'es')
            ->count());
    }
}
