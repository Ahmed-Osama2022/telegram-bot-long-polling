<?php

use App\Http\Controllers\Api\TelegramStatusController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| The bot itself runs over Telegram long polling (see `telegram:poll`), so the
| HTTP API is used only for health checks and local operational visibility.
| Routes here are automatically prefixed with `/api`.
|
*/

Route::get('/health', fn () => response()->json([
    'status' => 'ok',
    'time' => now()->toIso8601String(),
]));

Route::get('/telegram/status', TelegramStatusController::class);
