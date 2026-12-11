<?php

use Illuminate\Support\Facades\Route;
use Modules\Escrow\Http\Controllers\Admin\EscrowAdminController;

Route::middleware(['admin', 'module:settings', 'current-module', 'actch:admin_panel'])
    ->prefix('admin/escrow')
    ->name('admin.escrow.')
    ->group(function () {
        Route::controller(EscrowAdminController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/commission', 'updateCommission')->name('commission');
            Route::post('/gateway/{key}', 'updateGateway')->name('gateway.update');
            Route::post('/resolve/{id}/{decision}', 'resolve')->name('resolve');
            Route::post('/hub/store', 'storeHub')->name('hub.store');
        });
    });
