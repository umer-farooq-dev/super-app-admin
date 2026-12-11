<?php

use Illuminate\Support\Facades\Route;
use Modules\VoicePack\Http\Controllers\Admin\VoicePackController;

Route::middleware(['admin', 'module:settings', 'current-module', 'actch:admin_panel'])
    ->prefix('admin/voice-packs')
    ->name('admin.voice-packs.')
    ->group(function () {
        Route::controller(VoicePackController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/store', 'store')->name('store');
            Route::get('/status/{id}/{status}', 'status')->name('status');
            Route::delete('/delete/{id}', 'destroy')->name('destroy');
        });
    });
