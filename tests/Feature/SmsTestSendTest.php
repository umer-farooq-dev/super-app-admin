<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\Notification\Sms;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionProperty;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

class SmsTestSendTest extends TestCase
{
    use DatabaseTransactions;
    use InspectsNotifications;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::where('settings_type', 'sms_config')->delete();
        $this->forgetSmsConfigs();
    }

    protected function tearDown(): void
    {
        $this->forgetSmsConfigs();

        parent::tearDown();
    }

    public function test_the_test_page_renders_with_the_sms_tabs(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.sms-test'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.sms-module'), false)
            ->assertSee(route('admin.business-settings.third-party.sms-test-send'), false)
            ->assertSee('name="phone"', false);
    }

    public function test_the_config_page_links_to_the_test_tab(): void
    {
        $this->actingAsSuperAdmin()
            ->get(route('admin.business-settings.third-party.sms-module'))
            ->assertOk()
            ->assertSee(route('admin.business-settings.third-party.sms-test'), false);
    }

    public function test_a_phone_without_a_country_code_is_refused(): void
    {
        $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.third-party.sms-test-send'), ['phone' => '01700000000'])
            ->assertJsonValidationErrors('phone');
    }

    public function test_with_no_active_gateway_the_admin_is_told_to_switch_one_on(): void
    {
        if (Sms::gatewayPublished()) {
            $this->markTestSkipped('the Gateways addon sends SMS here');
        }

        $this->actingAsSuperAdmin()
            ->withHeaders(['X-Ajax-Request' => '1'])
            ->postJson(route('admin.business-settings.third-party.sms-test-send'), ['phone' => '+8801700000000'])
            ->assertOk()
            ->assertJson([
                'type' => 'warning',
                'message' => translate('No SMS gateway is active. Switch one on before sending a test SMS.'),
            ]);
    }

    private function forgetSmsConfigs(): void
    {
        $property = new ReflectionProperty(Sms::class, 'smsGatewayConfigs');
        $property->setAccessible(true);
        $property->setValue(null, null);
    }
}
