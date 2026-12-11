<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\VoicePack\Entities\VoicePack;
use Tests\TestCase;

class VoicePackModuleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_voice_packs_api_returns_active_prompts_filtered_by_language_and_scope(): void
    {
        VoicePack::create([
            'prompt_key' => 'onboarding.welcome',
            'scope' => 'onboarding',
            'language' => 'moore',
            'title' => 'Moore Welcome',
            'audio_file' => 'moore-welcome.mp3',
            'duration_sec' => 8,
            'status' => true,
            'version' => 2,
        ]);

        VoicePack::create([
            'prompt_key' => 'nav.cart',
            'scope' => 'ui',
            'language' => 'fr',
            'title' => 'French Cart',
            'audio_file' => 'fr-cart.mp3',
            'duration_sec' => 3,
            'status' => true,
            'version' => 1,
        ]);

        VoicePack::create([
            'prompt_key' => 'onboarding.disabled',
            'scope' => 'onboarding',
            'language' => 'moore',
            'title' => 'Disabled Moore',
            'audio_file' => 'disabled.mp3',
            'status' => false,
            'version' => 1,
        ]);

        $response = $this->getJson('/api/v1/voice-packs?lang=moore&scope=onboarding');

        $response->assertStatus(200)
            ->assertJsonPath('content.language', 'moore')
            ->assertJsonPath('content.pack_version', 2)
            ->assertJsonPath('content.count', 1)
            ->assertJsonPath('content.prompts.0.prompt_key', 'onboarding.welcome');

        $this->assertStringContainsString(
            'moore-welcome.mp3',
            (string) $response->json('content.prompts.0.audio_full_url')
        );
    }
}
