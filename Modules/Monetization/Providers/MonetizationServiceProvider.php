<?php

namespace Modules\Monetization\Providers;

use Illuminate\Support\ServiceProvider;

class MonetizationServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Monetization';
    protected string $moduleNameLower = 'monetization';

    public function boot(): void
    {
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'),
            $this->moduleNameLower
        );
        $this->loadViewsFrom([module_path($this->moduleName, 'Resources/views')], $this->moduleNameLower);
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
