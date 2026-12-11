<?php

namespace Modules\Classifieds\Providers;

use Illuminate\Support\ServiceProvider;

class ClassifiedsServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Classifieds';
    protected string $moduleNameLower = 'classifieds';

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
