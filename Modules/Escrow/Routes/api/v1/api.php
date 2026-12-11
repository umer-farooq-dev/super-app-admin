<?php

use Illuminate\Support\Facades\Route;
use Modules\Escrow\Http\Controllers\Api\V1\EscrowApiController;

Route::prefix('escrow')->group(function () {
    Route::get('/gateways', [EscrowApiController::class, 'gateways']);
    Route::get('/intercity-hubs', [EscrowApiController::class, 'intercityHubs']);

    Route::middleware('auth:api')->group(function () {
        Route::post('/hold', [EscrowApiController::class, 'hold']);
        Route::post('/{id}/verify-otp', [EscrowApiController::class, 'verifyOtp']);
        Route::post('/{id}/dispute', [EscrowApiController::class, 'dispute']);
    });
});
