<?php

namespace Modules\Escrow\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    protected string $moduleNamespace = 'Modules\Escrow\Http\Controllers';

    public function map(): void
    {
        Route::prefix('api/v1')
            ->middleware('api')
            ->namespace($this->moduleNamespace)
            ->group(module_path('Escrow', '/Routes/api/v1/api.php'));

        Route::middleware('web')
            ->namespace($this->moduleNamespace)
            ->group(module_path('Escrow', '/Routes/web.php'));
    }
}
