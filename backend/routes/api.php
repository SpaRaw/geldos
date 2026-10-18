<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(static function (): void {
    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::get('/user', static fn(Request $request): mixed => $request->user())->name('user');
    });
});
