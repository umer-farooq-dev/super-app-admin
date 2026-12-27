<?php

namespace Tests\Feature;

use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SuperAppFeatureFlagsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_api_v1_config_endpoint_returns_superapp_features(): void
    {
        $response = $this->getJson('/api/v1/config');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'content' => [
                    'superapp_features' => [
                        'voice_first_ux',
                        'c2c_classifieds',
                        'live_selling',
                        'escrow_enabled',
                        'escrow_hold_hours',
                        'low_data_video',
                        'voice_address_max_sec',
                        'quick_offer_enabled',
                        'intercity_hub_enabled',
                        'default_voice_lang',
                        'intro_video_enabled',
                        'intro_video_url',
                        'intro_audio_urls',
                    ],
                ],
            ]);
    }

    public function test_superapp_features_are_dynamically_controlled_by_business_settings(): void
    {
        $service = app(BusinessSettingService::class);
        $service->saveValue('superapp_voice_first_ux', 1);
        $service->saveValue('superapp_c2c_classifieds', 0);
        $service->saveValue('superapp_escrow_hold_hours', 72);
        $service->saveValue('superapp_default_voice_lang', 'moore');
        $service->saveValue('superapp_intro_video_enabled', 1);
        $service->saveValue('superapp_intro_video_external_url', 'https://cdn.superapp.bf/intro-custom.mp4');
        $service->saveValue('superapp_intro_audio_moore', 'intro-moore.mp3');
        Cache::flush();

        $response = $this->getJson('/api/v1/config');

        $response->assertStatus(200)
            ->assertJsonPath('content.superapp_features.voice_first_ux', true)
            ->assertJsonPath('content.superapp_features.c2c_classifieds', false)
            ->assertJsonPath('content.superapp_features.escrow_hold_hours', 72)
            ->assertJsonPath('content.superapp_features.default_voice_lang', 'moore')
            ->assertJsonPath('content.superapp_features.intro_video_enabled', true)
            ->assertJsonPath('content.superapp_features.intro_video_url', 'https://cdn.superapp.bf/intro-custom.mp4');

        $audioUrls = $response->json('content.superapp_features.intro_audio_urls');
        $this->assertIsArray($audioUrls);
        $this->assertStringContainsString('superapp_intro/intro-moore.mp3', $audioUrls['moore'] ?? '');
    }
}
