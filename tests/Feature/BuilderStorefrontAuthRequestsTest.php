<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Modules\Builder\Contracts\CustomerAuthProvider;
use Modules\Builder\Http\Middleware\EnforceMaintenance;
use Modules\Builder\Http\Middleware\RequireCustomer;
use Modules\Builder\Http\Middleware\RequireStorefrontScope;
use Modules\Builder\Http\Middleware\ShareStorefrontProps;
use Tests\TestCase;

/**
 * Doc section 154: the storefront auth steps validate through FormRequests instead of inline Validator calls.
 * Compared against the old controllers over 258 requests when they moved; this pins the parts that matter:
 * a switched-off step is a 404 before any field is looked at, the field errors are the same, and the host
 * auth provider only ever receives the validated fields. The provider is a recording fake: no login, SMS or
 * e-mail can run.
 */
class BuilderStorefrontAuthRequestsTest extends TestCase
{
    use DatabaseTransactions;

    private array $methods = ['manual' => true, 'otp' => true];

    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Storefront routes are only registered at boot for hosts other than app.host_domain (see BuilderStorefrontReviewHttpTest).
        if (! Route::has('storefront.auth.login')) {
            Route::middleware('web')->namespace('Modules\Builder\Http\Controllers')->group(module_path('Builder', '/routes/web.php'));
            app('router')->getRoutes()->refreshNameLookups();
        }

        $this->withoutMiddleware([RequireStorefrontScope::class, ShareStorefrontProps::class, EnforceMaintenance::class, RequireCustomer::class]);

        $fake = \Mockery::mock(CustomerAuthProvider::class)->shouldIgnoreMissing();
        $fake->shouldReceive('loginMethods')->andReturnUsing(fn () => $this->methods);
        foreach (['sendLoginOtp', 'sendPasswordResetOtp'] as $name) {
            $fake->shouldReceive($name)->andReturnUsing(function (...$args) use ($name) {
                $this->calls[] = [$name, $args];
            });
        }
        $fake->shouldReceive('register')->andReturnUsing(function (...$args) {
            $this->calls[] = ['register', $args];

            return ['needsPhoneVerification' => false, 'needsEmailVerification' => false];
        });
        $fake->shouldReceive('current')->andReturn(null);
        $this->app->instance(CustomerAuthProvider::class, $fake);
    }

    private function submit(string $route, array $body): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route($route, [], false), $body);
    }

    public function test_a_switched_off_login_step_is_a_404_before_the_fields_are_checked(): void
    {
        $this->methods = ['manual' => false, 'otp' => false];

        foreach (['storefront.auth.login', 'storefront.auth.login_otp.request', 'storefront.auth.login_otp.verify'] as $route) {
            $this->submit($route, [])->assertNotFound();
        }

        $this->methods = ['manual' => true, 'otp' => true];
        $this->submit('storefront.auth.login', [])->assertStatus(422)->assertJsonValidationErrors(['email_or_phone', 'password', 'field_type']);
        $this->submit('storefront.auth.login_otp.request', ['phone' => 'abc'])->assertStatus(422)->assertJsonValidationErrors(['phone']);
        $this->submit('storefront.auth.login_otp.verify', [])->assertStatus(422)->assertJsonValidationErrors(['phone', 'otp']);
    }

    public function test_social_login_is_a_404_until_it_is_switched_on(): void
    {
        config(['builder.social_login_enabled' => false]);
        $this->submit('storefront.auth.social', [])->assertNotFound();

        config(['builder.social_login_enabled' => true]);
        $this->submit('storefront.auth.social', ['provider' => 'x'])->assertStatus(422)->assertJsonValidationErrors(['provider', 'token', 'unique_id']);
    }

    public function test_forgot_password_follows_the_hosts_switch_and_channel_list(): void
    {
        config(['builder.capabilities.auth.forgotPassword' => ['status' => false, 'modes' => ['phone', 'email']]]);
        $this->submit('storefront.auth.forgot.request', [])->assertNotFound();

        config(['builder.capabilities.auth.forgotPassword' => ['status' => true, 'modes' => []]]);
        $this->submit('storefront.auth.forgot.request', [])->assertNotFound();

        config(['builder.capabilities.auth.forgotPassword' => ['status' => true, 'modes' => ['phone']]]);
        $this->submit('storefront.auth.forgot.request', ['type' => 'email', 'value' => 'a@b.c'])->assertStatus(422)->assertJsonValidationErrors(['type']);
        $this->submit('storefront.auth.forgot.verify', ['type' => 'phone', 'value' => '017'])->assertStatus(422)->assertJsonValidationErrors(['otp']);
        $this->submit('storefront.auth.forgot.reset', ['type' => 'phone', 'value' => '017', 'otp' => '1', 'password' => 'Abcd@1234xyz', 'confirm_password' => 'other'])
            ->assertStatus(422)->assertJsonValidationErrors(['confirm_password']);

        $this->submit('storefront.auth.forgot.request', ['type' => 'phone', 'value' => '017'])->assertRedirect();
        $this->assertSame([['sendPasswordResetOtp', ['phone', '017']]], $this->calls);
    }

    public function test_the_provider_only_receives_the_validated_fields(): void
    {
        $body = ['name' => 'A', 'email' => 'reg'.uniqid().'@example.test', 'phone' => '+88017'.random_int(10000000, 99999999), 'password' => 'Abcd@1234xyz'];

        $this->submit('storefront.auth.register', $body + ['is_admin' => 1, 'wallet_balance' => 999])->assertRedirect();
        $this->assertSame([['register', [$body]]], $this->calls);

        $this->calls = [];
        $this->submit('storefront.auth.login_otp.request', ['phone' => '+8801712345678', 'extra' => 'x'])->assertRedirect();
        $this->assertSame([['sendLoginOtp', ['+8801712345678']]], $this->calls);
    }
}
