<?php

use Illuminate\Support\Facades\Route;
use Modules\VoicePack\Http\Controllers\Api\V1\VoicePackApiController;

Route::get('voice-packs', [VoicePackApiController::class, 'index']);
