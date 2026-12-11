<?php

use Illuminate\Support\Facades\Route;
use Modules\Classifieds\Http\Controllers\Admin\ClassifiedsAdminController;

Route::middleware(['admin', 'module:settings', 'current-module', 'actch:admin_panel'])
    ->prefix('admin/classifieds')
    ->name('admin.classifieds.')
    ->group(function () {
        Route::controller(ClassifiedsAdminController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/toggle-auto-approve', 'toggleAutoApprove')->name('toggle-auto-approve');
            Route::post('/category/store', 'storeCategory')->name('category.store');
            Route::post('/attribute/store', 'storeAttribute')->name('attribute.store');
            Route::get('/listing/{id}/approval/{decision}', 'updateApproval')->name('listing.approval');
            Route::delete('/listing/{id}', 'destroyListing')->name('listing.destroy');
        });
    });
