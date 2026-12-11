<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class FirebaseAndStorageTestPagesTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    private function setting(string $key, mixed $value): void
    {
        BusinessSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::flush();
    }

    private function hitTestRoute(string $route)
    {
        return $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route($route));
    }

    public function test_both_test_pages_render_with_their_tabs(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.firebase_otp_test'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.firebase_otp_index'), false)
            ->assertSee('id="firebase-test-results"', false);

        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.storage_connection_test'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.storage_connection_index'), false)
            ->assertSee('id="storage-test-results"', false);
    }

    public function test_the_firebase_test_is_refused_without_a_key(): void
    {
        $this->setting('firebase_web_api_key', '');

        $this->hitTestRoute('admin.business-settings.third-party.firebase_otp_test_run')
            ->assertOk()
            ->assertJson(['ok' => false, 'message' => translate('Save the web API key before testing it.')]);
    }

    public function test_a_working_firebase_key_passes_every_check(): void
    {
        $this->setting('firebase_web_api_key', 'key');
        Http::fake([
            'identitytoolkit.googleapis.com/v1/projects*' => Http::response(['projectId' => 'demo-project', 'authorizedDomains' => ['example.com']]),
            'identitytoolkit.googleapis.com/v1/accounts*' => Http::response(['error' => ['message' => 'INVALID_SESSION_INFO']], 400),
        ]);

        $html = implode('', $this->hitTestRoute('admin.business-settings.third-party.firebase_otp_test_run')->assertOk()->json('fragments'));

        $this->assertSame(3, substr_count($html, 'tps-pill--on'));
        $this->assertStringContainsString('demo-project', $html);
    }

    public function test_phone_sign_in_switched_off_in_firebase_is_named(): void
    {
        $this->setting('firebase_web_api_key', 'key');
        Http::fake([
            'identitytoolkit.googleapis.com/v1/projects*' => Http::response(['projectId' => 'demo-project', 'authorizedDomains' => ['example.com']]),
            'identitytoolkit.googleapis.com/v1/accounts*' => Http::response(['error' => ['message' => 'OPERATION_NOT_ALLOWED']], 400),
        ]);

        $html = implode('', $this->hitTestRoute('admin.business-settings.third-party.firebase_otp_test_run')->json('fragments'));

        $this->assertStringContainsString(e(translate('Phone sign-in is not enabled in Firebase Authentication.')), $html);
    }

    public function test_the_storage_test_round_trips_local_storage_and_leaves_nothing_behind(): void
    {
        $this->setting('local_storage', 1);
        $this->setting('s3_credential', json_encode(['key' => '', 'secret' => '', 'bucket' => '']));

        $html = implode('', $this->hitTestRoute('admin.business-settings.third-party.storage_connection_test_run')->assertOk()->json('fragments'));

        $this->assertSame(4, substr_count($html, 'tps-pill--on'));
        $this->assertSame(4, substr_count($html, 'tps-pill--warn'));
        $this->assertFalse(Storage::disk('public')->exists('connection-test'));
    }
}
