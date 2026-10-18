<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Identity\CurrentUserController;
use App\Http\Controllers\Api\V1\Identity\RegisterUserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(static function (): void {
    Route::post('/auth/register', RegisterUserController::class)
        ->middleware('throttle:5,1,register')
        ->name('auth.register');

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::get('/user', CurrentUserController::class)->name('user');
    });
});
