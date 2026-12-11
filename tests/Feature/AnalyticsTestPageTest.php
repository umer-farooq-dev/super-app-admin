<?php

namespace Tests\Feature;

use App\Models\AnalyticScript;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class AnalyticsTestPageTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    protected function setUp(): void
    {
        parent::setUp();

        AnalyticScript::query()->delete();
    }

    private function save(string $type, string $id, bool $active = true): void
    {
        $script = new AnalyticScript();
        $script->name = $type;
        $script->type = $type;
        $script->script_id = $id;
        $script->is_active = $active;
        $script->save();
    }

    private function results(): string
    {
        return implode('', $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.marketing.analyticTestRun'))
            ->assertOk()
            ->json('fragments'));
    }

    public function test_the_test_tab_renders_with_its_tabs(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.marketing.analyticTest'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.marketing.analytic'), false)
            ->assertSee('id="analytics-test-results"', false);
    }

    public function test_the_test_is_refused_when_nothing_is_saved(): void
    {
        $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.marketing.analyticTestRun'))
            ->assertJson(['ok' => false, 'message' => translate('No marketing tool ID is saved yet.')]);
    }

    public function test_an_unpublished_gtm_container_fails_and_a_known_ga4_id_passes(): void
    {
        $this->save('google_tag_manager', 'GTM-ABC1234');
        $this->save('google_analytics', 'G-ABC123DEF4');
        Http::fake([
            'www.googletagmanager.com/gtm.js*' => Http::response('{"resource":{"version":"1","macros":[],"tags":[]}}'),
            'www.googletagmanager.com/gtag/js*' => Http::response('{"function":"__set_product_settings"}'),
        ]);

        $html = $this->results();

        $this->assertStringContainsString(e(translate('Google has no published container with this ID. Publish the container in Tag Manager.')), $html);
        $this->assertStringContainsString(e(translate('Google knows this ID and it is sent to the website.')), $html);
    }

    public function test_a_pasted_script_and_a_switched_off_pixel_are_named(): void
    {
        $this->save('meta_pixel', '<script>fbq("init","123")</script>');
        $this->save('tiktok_tag', 'C4ABCDEFGHIJKLMNOPQR', false);
        Http::fake();

        $html = $this->results();

        Http::assertNothingSent();
        $this->assertStringContainsString(e(translate('A whole script or URL is saved here. Paste only the ID.')), $html);
        $this->assertStringContainsString(e(translate('Switched off')), $html);
    }
}
