<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class SocialLoginTestPageTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    public function test_the_test_page_renders_with_the_social_login_tabs(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.social-login.test'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.social-login.view'), false)
            ->assertSee(route('admin.business-settings.third-party.social-login.test-run'), false)
            ->assertSee('id="social-test-results"', false);
    }

    public function test_the_config_page_links_to_the_test_tab(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.social-login.view'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.social-login.test'), false);
    }

    public function test_the_test_is_refused_when_no_credential_is_saved(): void
    {
        BusinessSetting::updateOrCreate(['key' => 'social_login'], ['value' => json_encode([
            ['login_medium' => 'google', 'client_id' => '', 'client_secret' => '', 'status' => 0],
            ['login_medium' => 'facebook', 'client_id' => '', 'client_secret' => '', 'status' => 0],
        ])]);
        BusinessSetting::updateOrCreate(['key' => 'apple_login'], ['value' => json_encode([
            ['login_medium' => 'apple', 'client_id' => '', 'client_id_app' => '', 'team_id' => '', 'key_id' => '', 'service_file' => '', 'status' => 0],
        ])]);
        Cache::flush();

        $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.third-party.social-login.test-run'))
            ->assertOk()
            ->assertJson([
                'ok' => false,
                'message' => translate('No social login credentials are saved yet.'),
            ]);
    }
}
