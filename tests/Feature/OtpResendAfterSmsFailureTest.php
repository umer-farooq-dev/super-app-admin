<?php

namespace Tests\Feature;

use App\Models\BusinessSetting;
use App\Models\DeliveryMan;
use App\Models\NotificationSetting;
use App\Models\Setting;
use App\Services\Auth\PasswordResetService;
use App\Services\Customer\UserService;
use App\Support\Notification\NotificationGate;
use App\Support\Notification\Sms;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class OtpResendAfterSmsFailureTest extends TestCase
{
    use DatabaseTransactions;

    private const PHONE = '+8801799000001';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('envAppMode_conf', 'live');
        config()->set('get_payment_publish_status', []);
        config()->set('mail.status', 0);
        Setting::where('settings_type', 'sms_config')->delete();
        BusinessSetting::updateOrCreate(['key' => 'firebase_otp_verification'], ['value' => 0]);
        BusinessSetting::updateOrCreate(['key' => 'send_otp_via'], ['value' => 'sms']);
        $this->forgetSmsGatewayConfigs();
    }

    protected function tearDown(): void
    {
        $this->forgetSmsGatewayConfigs();

        parent::tearDown();
    }

    public function test_a_failed_login_otp_sms_lets_the_customer_ask_again_at_once(): void
    {
        $service = app(UserService::class);

        foreach ([1, 2] as $attempt) {
            $this->assertSame(
                translate('messages.Failed to send sms'),
                $service->sendLoginOtp(self::PHONE)['message'] ?? null,
                "attempt {$attempt}",
            );
        }
    }

    public function test_a_failed_phone_verification_sms_lets_the_customer_ask_again_at_once(): void
    {
        $sendPhoneOtp = new ReflectionMethod(UserService::class, 'sendPhoneOtp');
        $sendPhoneOtp->setAccessible(true);

        foreach ([1, 2] as $attempt) {
            $this->assertSame(translate('Failed to send OTP'), $sendPhoneOtp->invoke(app(UserService::class), self::PHONE)['message'], "attempt {$attempt}");
        }
    }

    public function test_releasing_the_reset_wait_keeps_the_issued_token(): void
    {
        $service = app(PasswordResetService::class);
        $owner = ['phone' => self::PHONE, 'created_by' => 'user'] + $service->getTenantScope();

        $service->issueToken($owner, '654321');
        $this->assertGreaterThan(0, $service->secondsUntilResend($owner));

        $service->allowImmediateResend($owner);

        $this->assertSame(0, $service->secondsUntilResend($owner));
        $this->assertTrue($service->tokenMatches($owner, '654321'));
    }

    public function test_a_failed_delivery_man_reset_otp_lets_them_ask_again_at_once(): void
    {
        $deliveryMan = DeliveryMan::withoutGlobalScope('delivery_only')->whereNotNull('phone')->first();

        if (! $deliveryMan) {
            $this->markTestSkipped('dataset has no delivery man with a phone');
        }

        NotificationSetting::where('type', 'deliveryman')->where('key', 'deliveryman_forget_password')->update(['sms_status' => 'active']);
        NotificationGate::flush();

        foreach ([1, 2] as $attempt) {
            $body = $this->postJson('/api/v1/auth/delivery-man/forgot-password', ['phone' => $deliveryMan->phone])->getContent();

            $this->assertStringContainsString(translate('messages.Failed to send sms'), $body, "attempt {$attempt}");
        }
    }

    private function forgetSmsGatewayConfigs(): void
    {
        $configs = new ReflectionProperty(Sms::class, 'smsGatewayConfigs');
        $configs->setAccessible(true);
        $configs->setValue(null, null);
    }
}
