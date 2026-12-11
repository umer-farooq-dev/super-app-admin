<?php

use Illuminate\Support\Facades\Route;
use Modules\Monetization\Http\Controllers\Admin\MonetizationAdminController;

Route::middleware(['admin', 'module:settings', 'current-module', 'actch:admin_panel'])
    ->prefix('admin/monetization')
    ->name('admin.monetization.')
    ->group(function () {
        Route::controller(MonetizationAdminController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/package/store', 'storePackage')->name('package.store');
            Route::get('/ad/{id}/approval/{decision}', 'updateAdApproval')->name('ad.approval');
            Route::post('/kyc/{id}/{decision}', 'updateKyc')->name('kyc.update');
        });
    });
