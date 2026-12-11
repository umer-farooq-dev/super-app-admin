<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class MapApiTestPageTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    public function test_the_test_page_renders_with_the_map_tabs(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.config-test'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.config-setup'), false)
            ->assertSee(route('admin.business-settings.third-party.config-test-run'), false)
            ->assertSee('id="map-server-results"', false);
    }

    public function test_the_config_page_links_to_the_test_tab(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.config-setup'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.config-test'), false);
    }

    public function test_the_server_test_is_refused_without_a_saved_server_key(): void
    {
        BusinessSetting::updateOrCreate(['key' => 'map_api_key_server'], ['value' => '']);
        Cache::flush();

        $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.third-party.config-test-run'))
            ->assertOk()
            ->assertJson([
                'ok' => false,
                'message' => translate('Save a server key before testing it.'),
            ]);
    }
}
