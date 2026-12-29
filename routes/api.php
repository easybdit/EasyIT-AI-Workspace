<?php

use App\Http\Controllers\Api\OpenAiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['api.token', 'throttle:120,1'])->group(function () {
    Route::get('models', [OpenAiController::class, 'models']);
    Route::post('chat/completions', [OpenAiController::class, 'chat']);
});
