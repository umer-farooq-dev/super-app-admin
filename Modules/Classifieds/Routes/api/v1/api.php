<?php

use Illuminate\Support\Facades\Route;
use Modules\Classifieds\Http\Controllers\Api\V1\ClassifiedsApiController;

Route::prefix('classifieds')->group(function () {
    Route::get('/categories', [ClassifiedsApiController::class, 'categories']);
    Route::get('/listings', [ClassifiedsApiController::class, 'listings']);
    Route::get('/listings/{id}', [ClassifiedsApiController::class, 'show']);

    Route::middleware('auth:api')->group(function () {
        Route::post('/listings', [ClassifiedsApiController::class, 'store']);
        Route::get('/my-listings', [ClassifiedsApiController::class, 'myListings']);
        Route::post('/listings/{id}/mark-sold', [ClassifiedsApiController::class, 'markSold']);
        Route::delete('/listings/{id}', [ClassifiedsApiController::class, 'destroy']);
    });
});
