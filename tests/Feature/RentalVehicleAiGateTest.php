<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Vendor;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The vehicle form's AI assistant, which one controller serves to both panels.
 *
 * Three rules this screen had no test for, all of which a FormRequest could have reordered:
 * an unconfigured OpenAI answers 403 *before* the input is looked at; a bad input answers 422
 * with the first message; and the AI quota is the provider's alone -- the admin's buttons are
 * not metered, and a generation that produced nothing does not spend a use.
 */
class RentalVehicleAiGateTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Ai', 'email' => 'rental-ai-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        BusinessSettingService::forgetCache();
        parent::tearDown();
    }

    public function test_an_unconfigured_openai_is_refused_before_the_input_is_read(): void
    {
        $this->setting('openai_config', json_encode(['status' => 0]));

        $withGoodInput = $this->asVendor()->postJson(route('vendor.vehicle.ai.title'), [
            'name' => 'Toyota Axio', 'requestType' => 'vendor',
        ]);
        $withGoodInput->assertStatus(403)
            ->assertJsonPath('message', translate('messages.AI assistant is not configured'));

        // Same answer with the required field missing: the configuration check comes first, so a
        // provider is told what is actually wrong rather than being sent to fix their input.
        $this->asVendor()->postJson(route('vendor.vehicle.ai.title'), ['requestType' => 'vendor'])
            ->assertStatus(403)
            ->assertJsonPath('message', translate('messages.AI assistant is not configured'));
    }

    public function test_a_missing_name_is_a_422_naming_the_field(): void
    {
        $this->setting('openai_config', json_encode(['status' => 1]));

        $response = $this->asVendor()->postJson(route('vendor.vehicle.ai.title'), ['requestType' => 'vendor']);

        $response->assertStatus(422);
        $this->assertNotSame('', (string) $response->json('message'));
    }

    public function test_a_provider_that_has_spent_its_section_quota_is_refused(): void
    {
        $this->setting('openai_config', json_encode(['status' => 1]));
        $this->setting('section_wise_ai_limit', '2');
        $this->storeConfig(['section_wise_ai_use_count' => 2]);

        $this->asVendor()->postJson(route('vendor.vehicle.ai.title'), [
            'name' => 'Toyota Axio', 'requestType' => 'vendor',
        ])
            ->assertStatus(403)
            ->assertJsonPath('message', translate('messages.You have reached the limit of AI usage.'));
    }

    public function test_the_admin_buttons_are_not_metered_by_the_providers_quota(): void
    {
        $this->setting('openai_config', json_encode(['status' => 1]));
        $this->setting('section_wise_ai_limit', '2');
        $this->storeConfig(['section_wise_ai_use_count' => 2]);

        // No API key, so the generator throws and the screen answers 422 -- the point is that it
        // got that far: the spent provider quota did not turn this into a 403.
        config(['openai.api_key' => '']);

        $this->asAdmin()->postJson(route('admin.rental.provider.vehicle.ai.title'), [
            'name' => 'Toyota Axio', 'requestType' => 'admin',
        ])->assertStatus(422);

        $this->assertSame(2, (int) DB::table('store_configs')->where('store_id', $this->storeId)->value('section_wise_ai_use_count'));
    }

    public function test_a_successful_generation_spends_one_use_and_an_empty_one_spends_none(): void
    {
        $this->setting('openai_config', json_encode(['status' => 1]));
        $this->setting('section_wise_ai_limit', '5');
        $this->storeConfig(['section_wise_ai_use_count' => 0]);
        config(['openai.api_key' => 'sk-test']);

        // One sequence for both calls: a second Http::fake() would be appended behind the first
        // stub, which still matches, so the second request would replay the first answer.
        Http::fakeSequence('api.openai.com/*')
            ->push(['choices' => [['message' => ['content' => '{"title":"Toyota Axio 2019"}']]]])
            ->push(['choices' => [['message' => ['content' => '{"title":""}']]]]);

        $this->asVendor()->postJson(route('vendor.vehicle.ai.title'), [
            'name' => 'Toyota Axio', 'requestType' => 'vendor',
        ])->assertOk()->assertJsonPath('data.title', 'Toyota Axio 2019');

        $this->assertSame(1, $this->useCount());

        // Nothing generated: the provider is told to try again, and is not charged for it.
        $this->asVendor()->postJson(route('vendor.vehicle.ai.title'), [
            'name' => 'Toyota Axio', 'requestType' => 'vendor',
        ])->assertStatus(422);

        $this->assertSame(1, $this->useCount());
    }

    private function useCount(): int
    {
        return (int) DB::table('store_configs')->where('store_id', $this->storeId)->value('section_wise_ai_use_count');
    }

    private function setting(string $key, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        BusinessSettingService::forgetCache();
    }

    private function storeConfig(array $columns): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], $columns);
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }
}
