<?php

namespace App\Providers;

use App\Broadcasting\InProcessReverbBroadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class BroadcastServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    /**
     * Inside the Reverb server itself, publish in memory rather than over HTTP to ourselves --
     * see InProcessReverbBroadcaster for why that deadlocks the loop.
     *
     * In register(), not boot(): the first `Broadcast::channel()` call builds and caches the
     * driver, and the RideShare module's RouteServiceProvider makes one while booting, ahead of
     * this provider. An extend() after that point never takes effect.
     */
    public function register()
    {
        if (! $this->app->runningConsoleCommand('reverb:start')) {
            return;
        }

        $useInProcess = fn (BroadcastManager $manager) => $manager->extend(
            'reverb',
            fn ($app, array $config) => new InProcessReverbBroadcaster($manager->pusher($config), (string) $config['app_id']),
        );

        $this->app->afterResolving(BroadcastManager::class, $useInProcess);

        if ($this->app->resolved(BroadcastManager::class)) {
            $useInProcess($this->app->make(BroadcastManager::class))->purge('reverb');
        }
    }

    public function boot()
    {
        // The stock endpoint. Runs on the `web` group and resolves the user through
        // whichever guards a channel declares — `api` is Passport, so customers
        // authorise here.
        Broadcast::routes();

        $this->tokenAuthRoutes();

        require base_path('routes/channels.php');

        // is_file as well as the published flag: an older RideShare copy left behind by a
        // partial update is still "published" but need not ship this file, and a failed
        // require here runs on every request.
        if (addon_published_status('RideShare') && is_file(base_path('Modules/RideShare/Routes/channels.php'))) {
            require base_path('Modules/RideShare/Routes/channels.php');
        }
    }

    /**
     * Channel authorisation for the apps whose guards are session-driven.
     *
     * `delivery_men`, `vendor`, `vendor_employee` and `serviceman` cannot authorise
     * on the stock endpoint: their apps carry a token that only their own middleware
     * knows how to exchange for a logged-in guard, and that middleware does not run
     * on `/broadcasting/auth`.
     * Each gets an endpoint wrapped in the middleware it already uses, so the
     * token handling stays in one place per actor.
     *
     * Deliberately outside both route groups:
     *   - not `web`, so no session or CSRF is required of an app;
     *   - not `api`, because EnforceApiEnvelope would wrap the response in the
     *     standard envelope and Pusher expects a bare {"auth": "key:hmac"}.
     *
     * HandleCors still applies — it sits in the global stack — provided the path
     * is listed in config/cors.php.
     */
    private function tokenAuthRoutes(): void
    {
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        // DmTokenIsValid logs the rider into its guard, so nothing more is needed.
        Route::middleware('dm.api')->post(
            'broadcasting/auth/delivery-man',
            fn (Request $request) => Broadcast::auth($request),
        );

        // VendorTokenIsValid does not: it hands the vendor back on the request
        // instead. The guard is primed here rather than in that middleware, which
        // every vendor API route depends on. setUser() sets the user for this
        // request only and writes nothing to a session.
        Route::middleware('vendor.api')->post('broadcasting/auth/vendor', function (Request $request) {
            if ($vendor = $request->get('vendor')) {
                Auth::guard('vendor')->setUser($vendor);
            }

            // `vendorType: employee` resolves both: the owner vendor, so the store's
            // own channels still authorise, and the staff account itself, which has
            // its own id space and its own channel. One endpoint serves both because
            // one middleware already distinguishes them.
            if ($employee = $request->get('vendor_employee')) {
                Auth::guard('vendor_employee')->setUser($employee);
            }

            return Broadcast::auth($request);
        });

        // ServicemanTokenIsValid logs the serviceman into its guard, like the rider's
        // middleware, so nothing has to be primed here.
        Route::middleware('serviceman.api')->post(
            'broadcasting/auth/serviceman',
            fn (Request $request) => Broadcast::auth($request),
        );
    }
}
