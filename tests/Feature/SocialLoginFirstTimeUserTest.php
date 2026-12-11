<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Customer\UserService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A first social login creates the user, and AuthController refuses anyone whose
 * `status` is falsy. The new model must therefore carry the database's defaults, or
 * the first attempt answers 403 "account blocked" and only the second one works.
 *
 * Driven at the service because the controller fetches the profile from Google /
 * Facebook / Apple with a bare Guzzle client that a test cannot fake.
 */
class SocialLoginFirstTimeUserTest extends TestCase
{
    use DatabaseTransactions;

    private function context(string $email, string $verified = 'default'): array
    {
        return [
            'verified' => $verified,
            'medium' => 'google',
            'unique_id' => 'probe-'.uniqid(),
            'email' => $email,
        ];
    }

    public function test_a_first_time_social_user_comes_back_active(): void
    {
        $email = 'social-first-'.uniqid().'@example.test';

        $resolved = app(UserService::class)->resolveSocialUser(
            ['email' => $email, 'sub' => 'google-'.uniqid()],
            $this->context($email),
        );

        $this->assertArrayNotHasKey('error', $resolved);
        $this->assertFalse($resolved['pending']);
        $this->assertTrue($resolved['user']->exists);
        $this->assertSame(1, (int) $resolved['user']->status);
        $this->assertNotNull($resolved['user']->status, 'status must be loaded from the database default');
        $this->assertSame(0, (int) $resolved['user']->is_email_verified);
    }

    public function test_the_replacement_user_for_an_unverified_email_comes_back_active(): void
    {
        $email = 'social-replace-'.uniqid().'@example.test';
        $old = new User;
        $old->email = $email;
        $old->save();

        $resolved = app(UserService::class)->resolveSocialUser(
            ['email' => $email, 'sub' => 'google-'.uniqid()],
            $this->context($email, 'no'),
        );

        $this->assertArrayNotHasKey('error', $resolved);
        $this->assertNotSame($old->id, $resolved['user']->id);
        $this->assertNotNull($resolved['user']->status);
        $this->assertSame(1, (int) $resolved['user']->status);
        $this->assertNull($old->fresh()->email);
    }
}
