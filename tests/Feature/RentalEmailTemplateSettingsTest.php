<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\RentalEmailTemplate;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Business Settings -> Rental email formats: the template row and its per-locale rows.
 *
 * The six text fields are written under three different rules, and only `body_2` and
 * `button_name` depart from the plain one -- `body_2` is skipped entirely when the form did not
 * carry it, and falls back to the row's own value rather than the posted default; `button_name`'s
 * emptiness test also asks whether it was sent at all. These cases pin all three.
 */
class RentalEmailTemplateSettingsTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Mail', 'email' => 'rental-mail-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
    }

    public function test_a_template_and_its_other_locale_are_saved(): void
    {
        $this->postTemplate([
            'lang' => ['default', 'de'],
            'title' => ['Welcome', 'Willkommen'],
            'body' => ['Body', 'Inhalt'],
            'body_2' => ['Second', 'Zweite'],
            'button_name' => ['Go', 'Los'],
            'footer_text' => ['Footer', 'Fusszeile'],
            'copyright_text' => ['Copy', 'Kopie'],
            'button_url' => 'https://example.test',
            'email_template' => 'default',
            'privacy' => 1,
            'facebook' => 1,
        ])->assertSessionHasNoErrors();

        $template = $this->template();
        $this->assertSame('Welcome', $template->title);
        $this->assertSame('Body', $template->body);
        $this->assertSame('Second', $template->body_2);
        $this->assertSame('Go', $template->button_name);
        $this->assertSame('Footer', $template->footer_text);
        $this->assertSame('Copy', $template->copyright_text);
        $this->assertSame('https://example.test', $template->button_url);
        $this->assertSame('1', (string) $template->privacy);
        $this->assertSame('1', (string) $template->facebook);
        $this->assertSame('0', (string) $template->twitter);

        $this->assertSame([
            'body' => 'Inhalt',
            'body_2' => 'Zweite',
            'button_name' => 'Los',
            'copyright_text' => 'Kopie',
            'footer_text' => 'Fusszeile',
            'title' => 'Willkommen',
        ], $this->translations($template, 'de'));

        // `default` is the template row itself and never gets a locale row of its own.
        $this->assertSame([], $this->translations($template, 'default'));
    }

    public function test_the_two_optional_fields_are_left_alone_when_the_form_omits_them(): void
    {
        $this->postTemplate([
            'lang' => ['default', 'de'],
            'title' => ['Welcome', 'Willkommen'],
            'body' => ['Body', 'Inhalt'],
            'footer_text' => ['Footer', 'Fusszeile'],
            'copyright_text' => ['Copy', 'Kopie'],
        ])->assertSessionHasNoErrors();

        $template = $this->template();
        $this->assertNull($template->body_2);
        $this->assertSame('', $template->button_name);

        $this->assertSame([
            'body' => 'Inhalt',
            'copyright_text' => 'Kopie',
            'footer_text' => 'Fusszeile',
            'title' => 'Willkommen',
        ], $this->translations($template, 'de'));
    }

    public function test_the_app_locale_left_empty_falls_back_per_field(): void
    {
        $locale = str_replace('_', '-', app()->getLocale());

        $this->postTemplate([
            'lang' => ['default', $locale],
            'title' => ['Welcome', ''],
            'body' => ['Body', ''],
            'body_2' => ['Second', ''],
            'footer_text' => ['Footer', ''],
            'copyright_text' => ['Copy', ''],
        ])->assertSessionHasNoErrors();

        $template = $this->template();

        // Every field copies the posted default value, except body_2 which copies what was just
        // written on the row, and button_name which was never sent and lands as an empty string.
        $this->assertSame([
            'body' => 'Body',
            'body_2' => 'Second',
            'button_name' => '',
            'copyright_text' => 'Copy',
            'footer_text' => 'Footer',
            'title' => 'Welcome',
        ], $this->translations($template, $locale));
    }

    public function test_a_post_without_a_default_title_is_refused(): void
    {
        $this->postTemplate([
            'lang' => ['default', 'de'],
            'title' => ['', 'Willkommen'],
            'body' => ['Body', 'Inhalt'],
            'footer_text' => ['Footer', 'Fusszeile'],
            'copyright_text' => ['Copy', 'Kopie'],
        ])->assertRedirect();

        $this->assertNull($this->rawTemplate());
    }

    public function test_an_unmapped_tab_saves_nothing(): void
    {
        $this->asAdmin()->post(route('admin.business-settings.rental-email-setup-update', ['customer', 'not-a-tab']), [
            'lang' => ['default'],
            'title' => ['Welcome'],
            'body' => ['Body'],
            'footer_text' => ['Footer'],
            'copyright_text' => ['Copy'],
        ])->assertRedirect();

        $this->assertNull($this->rawTemplate());
    }

    public function test_the_tab_status_switch_writes_one_business_setting(): void
    {
        $this->asAdmin()->get(route('admin.business-settings.rental-email-status', ['customer', 'registration', 1]))
            ->assertRedirect();

        $this->assertSame('1', (string) DB::table('business_settings')
            ->where('key', 'rental_registration_mail_status_customer')->value('value'));

        $this->asAdmin()->get(route('admin.business-settings.rental-email-status', ['customer', 'not-a-tab', 1]))
            ->assertRedirect();
        $this->assertNull(DB::table('business_settings')->where('key', 'rental_not_a_tab_mail_status_customer')->value('value'));
    }

    private function postTemplate(array $payload)
    {
        return $this->asAdmin()->post(
            route('admin.business-settings.rental-email-setup-update', ['customer', 'registration']),
            $payload
        );
    }

    private function template(): RentalEmailTemplate
    {
        $row = $this->rawTemplate();
        $this->assertNotNull($row, 'no rental email template row was written');

        return RentalEmailTemplate::withoutGlobalScope('translate')->findOrFail($row->id);
    }

    private function rawTemplate(): ?object
    {
        return DB::table('rental_email_templates')
            ->where('type', 'customer')->where('email_type', 'registration')->first();
    }

    /** @return array<string, string> field => value, sorted by field. */
    private function translations(RentalEmailTemplate $template, string $locale): array
    {
        $rows = DB::table('translations')
            ->where('translationable_type', RentalEmailTemplate::class)
            ->where('translationable_id', $template->id)
            ->where('locale', $locale)
            ->orderBy('key')
            ->pluck('value', 'key')
            ->all();

        return $rows;
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }
}
