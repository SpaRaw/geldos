<?php

declare(strict_types=1);

use App\Domain\Friendship\FriendToken;
use App\Http\Controllers\Api\V1\Accounts\ArchiveAccountController;
use App\Http\Controllers\Api\V1\Accounts\CreateAccountController;
use App\Http\Controllers\Api\V1\Accounts\ListAccountsController;
use App\Http\Controllers\Api\V1\Accounts\RenameAccountController;
use App\Http\Controllers\Api\V1\Accounts\UnarchiveAccountController;
use App\Http\Controllers\Api\V1\Friendship\PreviewFriendLinkController;
use App\Http\Controllers\Api\V1\Friendship\RegenerateFriendLinkController;
use App\Http\Controllers\Api\V1\Friendship\ShowFriendLinkController;
use App\Http\Controllers\Api\V1\Identity\CurrentUserController;
use App\Http\Controllers\Api\V1\Identity\LoginController;
use App\Http\Controllers\Api\V1\Identity\LogoutController;
use App\Http\Controllers\Api\V1\Identity\RegisterUserController;
use App\Http\Controllers\Api\V1\Notifications\ListNotificationsController;
use App\Http\Controllers\Api\V1\Notifications\MarkAllNotificationsReadController;
use App\Http\Controllers\Api\V1\Notifications\MarkNotificationReadController;
use App\Http\Controllers\Api\V1\Notifications\UnreadNotificationCountController;
use App\Http\RateLimiting\LoginRateLimit;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(static function (): void {
    Route::post('/auth/register', RegisterUserController::class)
        ->middleware('throttle:register')
        ->name('auth.register');

    Route::post('/auth/login', LoginController::class)
        ->middleware('throttle:' . LoginRateLimit::NAME)
        ->name('auth.login');

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::post('/auth/logout', LogoutController::class)->name('auth.logout');
        Route::get('/user', CurrentUserController::class)->name('user');

        Route::get('/accounts', ListAccountsController::class)->name('accounts.index');
        Route::post('/accounts', CreateAccountController::class)->name('accounts.store');

        Route::patch('/accounts/{account}', RenameAccountController::class)
            ->whereNumber('account')
            ->can('update', 'account')
            ->name('accounts.update');
        Route::post('/accounts/{account}/archive', ArchiveAccountController::class)
            ->whereNumber('account')
            ->can('archive', 'account')
            ->name('accounts.archive');
        Route::post('/accounts/{account}/unarchive', UnarchiveAccountController::class)
            ->whereNumber('account')
            ->can('unarchive', 'account')
            ->name('accounts.unarchive');

        Route::prefix('friend-link')->name('friend-link.')->group(static function (): void {
            Route::get('/', ShowFriendLinkController::class)->name('show');
            Route::post('/regenerate', RegenerateFriendLinkController::class)
                ->middleware('throttle:10,1,friend-link-regenerate')
                ->name('regenerate');
            Route::get('/{token}', PreviewFriendLinkController::class)
                ->where('token', FriendToken::PATTERN)
                ->middleware('throttle:30,1,friend-link-preview')
                ->name('preview');
        });

        Route::prefix('notifications')->name('notifications.')->group(static function (): void {
            Route::get('/', ListNotificationsController::class)->name('index');
            Route::get('/unread-count', UnreadNotificationCountController::class)->name('unread-count');
            Route::post('/read-all', MarkAllNotificationsReadController::class)->name('read-all');
            Route::post('/{notification}/read', MarkNotificationReadController::class)
                ->whereUuid('notification')
                ->name('read');
        });
    });
});
