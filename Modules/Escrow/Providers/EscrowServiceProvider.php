<?php

namespace Modules\Escrow\Providers;

use Illuminate\Support\ServiceProvider;

class EscrowServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Escrow';
    protected string $moduleNameLower = 'escrow';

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
