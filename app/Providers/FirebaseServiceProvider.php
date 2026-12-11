<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Support\Notification\Fcm\FcmCredentials;
use Kreait\Firebase\Factory;

class FirebaseServiceProvider extends ServiceProvider
{
    private const REQUIRED_CREDENTIAL_KEYS = ['type', 'project_id', 'client_email', 'private_key'];

    public function register(): void
    {
        $this->app->singleton('firebase.messaging', function ($app) {
            $serviceAccount = FcmCredentials::serviceAccount();

            foreach (self::REQUIRED_CREDENTIAL_KEYS as $key) {
                if (blank($serviceAccount[$key] ?? null)) {
                    return false;
                }
            }

            return (new Factory)->withServiceAccount($serviceAccount)->createMessaging();
        });
    }

    public function boot(): void
    {
    }
}
