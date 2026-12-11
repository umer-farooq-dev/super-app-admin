<?php

use Illuminate\Support\Facades\Route;
use Modules\Monetization\Http\Controllers\Api\V1\MonetizationApiController;

Route::prefix('monetization')->group(function () {
    Route::get('/boost-packages', [MonetizationApiController::class, 'packages']);
    Route::get('/ads', [MonetizationApiController::class, 'ads']);
    Route::post('/ads/{id}/track', [MonetizationApiController::class, 'trackAd']);

    Route::middleware('auth:api')->group(function () {
        Route::post('/boost', [MonetizationApiController::class, 'boost']);
        Route::post('/ads', [MonetizationApiController::class, 'storeAd']);
        Route::post('/kyc', [MonetizationApiController::class, 'submitKyc']);
        Route::get('/kyc/status', [MonetizationApiController::class, 'kycStatus']);
    });
});
