<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class RecaptchaTestPageTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    private function saveKeys(string $siteKey, string $secretKey): void
    {
        BusinessSetting::updateOrCreate(['key' => 'recaptcha'], ['value' => json_encode([
            'status' => 0,
            'site_key' => $siteKey,
            'secret_key' => $secretKey,
        ])]);
        Cache::flush();
    }

    private function hitTestRoute(array $payload)
    {
        return $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.third-party.recaptcha_test_run'), $payload);
    }

    public function test_the_test_page_renders_with_the_recaptcha_tabs(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.recaptcha_test'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.recaptcha_index'), false)
            ->assertSee('id="recaptcha-test-results"', false);
    }

    public function test_the_test_is_refused_without_both_keys(): void
    {
        $this->saveKeys('site', '');

        $this->hitTestRoute(['token' => 'abc'])
            ->assertOk()
            ->assertJson(['ok' => false, 'message' => translate('Save both reCAPTCHA keys before testing them.')]);
    }

    public function test_a_token_google_accepts_passes_every_check(): void
    {
        $this->saveKeys('site', 'secret');
        Http::fake(['www.google.com/*' => Http::response(['success' => true, 'hostname' => 'example.com', 'score' => 0.9])]);

        $html = implode('', $this->hitTestRoute(['token' => 'abc'])->assertOk()->json('fragments'));

        $this->assertSame(3, substr_count($html, 'tps-pill--on'));
        $this->assertStringContainsString('example.com', $html);
    }

    public function test_a_domain_the_site_key_does_not_allow_is_named(): void
    {
        $this->saveKeys('site', 'secret');
        Http::fake(['www.google.com/*' => Http::response(['success' => false, 'error-codes' => ['browser-error']])]);

        $html = implode('', $this->hitTestRoute(['token' => 'abc'])->assertOk()->json('fragments'));

        $this->assertStringContainsString(e(translate('This domain is not allowed for the site key. Add it in the reCAPTCHA admin console.')), $html);
    }

    public function test_no_token_from_the_browser_fails_the_site_key_and_skips_the_rest(): void
    {
        $this->saveKeys('site', 'secret');
        Http::fake();

        $html = implode('', $this->hitTestRoute(['token' => '', 'client_error' => 'Invalid site key'])->assertOk()->json('fragments'));

        Http::assertNothingSent();
        $this->assertStringContainsString('Invalid site key', $html);
        $this->assertSame(2, substr_count($html, 'tps-pill--off'));
    }
}
