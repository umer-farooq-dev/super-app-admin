<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class OpenAITestPageTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    private function results(): string
    {
        return implode('', $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.openAITestRun'))
            ->assertOk()
            ->json('fragments'));
    }

    public function test_the_test_tab_renders_with_the_ai_tabs(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.openAITest'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.openAI'), false)
            ->assertSee('id="openai-test-results"', false);
    }

    public function test_the_test_is_refused_without_a_key(): void
    {
        config(['openai.api_key' => null]);

        $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.openAITestRun'))
            ->assertJson(['ok' => false, 'message' => translate('Save an OpenAI API key before testing it.')]);
    }

    public function test_a_working_key_with_credit_passes_every_check(): void
    {
        config(['openai.api_key' => 'sk-test']);
        Http::fake([
            'api.openai.com/v1/models/*' => Http::response(['id' => 'gpt-4o']),
            'api.openai.com/v1/models' => Http::response(['data' => []]),
            'api.openai.com/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'OK']]]]),
        ]);

        $this->assertSame(3, substr_count($this->results(), 'tps-pill--on'));
    }

    public function test_an_account_without_credit_is_named_and_the_key_is_never_echoed(): void
    {
        config(['openai.api_key' => 'sk-test']);
        Http::fake([
            'api.openai.com/v1/models/*' => Http::response(['id' => 'gpt-4o']),
            'api.openai.com/v1/models' => Http::response(['data' => []]),
            'api.openai.com/v1/chat/completions' => Http::response(['error' => ['code' => 'insufficient_quota', 'message' => 'You exceeded your quota for sk-test-secret']], 429),
        ]);

        $html = $this->results();

        $this->assertStringContainsString(e(translate('The OpenAI account has no credit left. Add credit or raise the usage limit in OpenAI billing.')), $html);
        $this->assertStringNotContainsString('sk-test-secret', $html);
    }
}
