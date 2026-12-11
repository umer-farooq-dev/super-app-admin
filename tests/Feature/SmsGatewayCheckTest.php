<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\Payment\SettingService;
use App\Support\Notification\Sms;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class SmsGatewayCheckTest extends TestCase
{
    use DatabaseTransactions;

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

    public function test_both_checks_agree_whether_the_status_is_stored_as_a_number_or_a_string(): void
    {
        foreach ([[1, true], ['1', true], [0, false], ['0', false]] as [$status, $expected]) {
            Setting::where('settings_type', 'sms_config')->delete();
            Setting::create([
                'key_name' => 'twilio',
                'settings_type' => 'sms_config',
                'mode' => 'live',
                'is_active' => 1,
                'live_values' => ['status' => $status, 'sid' => 'x', 'token' => 'y'],
                'test_values' => ['status' => $status, 'sid' => 'x', 'token' => 'y'],
            ]);
            $this->forgetSmsConfigs();

            $this->assertSame($expected, app(SettingService::class)->hasActiveSmsGateway(), 'config check for status '.var_export($status, true));
            $this->assertSame($expected, $this->senderSeesTwilioActive(), 'sender check for status '.var_export($status, true));
        }
    }

    public function test_no_sms_gateway_rows_means_no_active_gateway(): void
    {
        $this->assertFalse(app(SettingService::class)->hasActiveSmsGateway());
    }

    public function test_a_published_gateways_addon_without_its_sms_trait_falls_back_to_the_core_gateways(): void
    {
        if (trait_exists('Modules\\Gateways\\Traits\\SmsGateway')) {
            $this->markTestSkipped('the Gateways addon is installed here');
        }

        config()->set('get_payment_publish_status', [['is_published' => 1]]);

        $this->assertFalse(Sms::gatewayPublished());
        $this->assertSame('not_found', Sms::deliver('+8801000000000', '123456'));
    }

    private function senderSeesTwilioActive(): bool
    {
        $method = new ReflectionMethod(Sms::class, 'smsGatewayActive');
        $method->setAccessible(true);

        return $method->invoke(null, 'twilio');
    }

    private function forgetSmsConfigs(): void
    {
        $property = new ReflectionProperty(Sms::class, 'smsGatewayConfigs');
        $property->setAccessible(true);
        $property->setValue(null, null);
    }
}
