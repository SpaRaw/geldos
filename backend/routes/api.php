<?php

declare(strict_types=1);

use App\Domain\Friendship\FriendToken;
use App\Http\Controllers\Api\V1\Accounts\ArchiveAccountController;
use App\Http\Controllers\Api\V1\Accounts\CreateAccountController;
use App\Http\Controllers\Api\V1\Accounts\ListAccountsController;
use App\Http\Controllers\Api\V1\Accounts\RenameAccountController;
use App\Http\Controllers\Api\V1\Accounts\ReplaceCardDigitsController;
use App\Http\Controllers\Api\V1\Accounts\UnarchiveAccountController;
use App\Http\Controllers\Api\V1\Dashboard\ShowCategoryStatsController;
use App\Http\Controllers\Api\V1\Dashboard\ShowDashboardSummaryController;
use App\Http\Controllers\Api\V1\Friendship\AcceptFriendRequestController;
use App\Http\Controllers\Api\V1\Friendship\DeclineFriendRequestController;
use App\Http\Controllers\Api\V1\Friendship\ListFriendRequestsController;
use App\Http\Controllers\Api\V1\Friendship\ListFriendsController;
use App\Http\Controllers\Api\V1\Friendship\PreviewFriendLinkController;
use App\Http\Controllers\Api\V1\Friendship\RedeemFriendQrController;
use App\Http\Controllers\Api\V1\Friendship\RegenerateFriendLinkController;
use App\Http\Controllers\Api\V1\Friendship\RemoveFriendController;
use App\Http\Controllers\Api\V1\Friendship\SendFriendRequestController;
use App\Http\Controllers\Api\V1\Friendship\ShowFriendLinkController;
use App\Http\Controllers\Api\V1\Friendship\ShowFriendQrController;
use App\Http\Controllers\Api\V1\Identity\ConfirmTotpController;
use App\Http\Controllers\Api\V1\Identity\CurrentUserController;
use App\Http\Controllers\Api\V1\Identity\DisableTwoFactorController;
use App\Http\Controllers\Api\V1\Identity\EnableEmailTwoFactorController;
use App\Http\Controllers\Api\V1\Identity\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Identity\LoginController;
use App\Http\Controllers\Api\V1\Identity\LogoutController;
use App\Http\Controllers\Api\V1\Identity\RegisterUserController;
use App\Http\Controllers\Api\V1\Identity\RemoveAvatarController;
use App\Http\Controllers\Api\V1\Identity\ResendTwoFactorCodeController;
use App\Http\Controllers\Api\V1\Identity\ResendVerificationController;
use App\Http\Controllers\Api\V1\Identity\ResetPasswordController;
use App\Http\Controllers\Api\V1\Identity\SettingsController;
use App\Http\Controllers\Api\V1\Identity\ShowAvatarController;
use App\Http\Controllers\Api\V1\Identity\StartTotpSetupController;
use App\Http\Controllers\Api\V1\Identity\TwoFactorChallengeController;
use App\Http\Controllers\Api\V1\Identity\UploadAvatarController;
use App\Http\Controllers\Api\V1\Identity\VerifyEmailController;
use App\Http\Controllers\Api\V1\Ledger\CreateRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\CreateSharedRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\CreateTransactionController;
use App\Http\Controllers\Api\V1\Ledger\CreateTransferController;
use App\Http\Controllers\Api\V1\Ledger\DeleteRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\DeleteTransactionController;
use App\Http\Controllers\Api\V1\Ledger\FindOrCreateCategoryController;
use App\Http\Controllers\Api\V1\Ledger\ListAccountTransactionsController;
use App\Http\Controllers\Api\V1\Ledger\ListRecurringTransactionsController;
use App\Http\Controllers\Api\V1\Ledger\SearchCategoriesController;
use App\Http\Controllers\Api\V1\Ledger\ShowRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\UpdateRecurringTransactionController;
use App\Http\Controllers\Api\V1\Ledger\UpdateTransactionController;
use App\Http\Controllers\Api\V1\Notifications\ListNotificationsController;
use App\Http\Controllers\Api\V1\Notifications\MarkAllNotificationsReadController;
use App\Http\Controllers\Api\V1\Notifications\MarkNotificationReadController;
use App\Http\Controllers\Api\V1\Notifications\UnreadNotificationCountController;
use App\Http\Controllers\Api\V1\Savings\CreateSavingsGoalController;
use App\Http\Controllers\Api\V1\Savings\DeleteSavingsGoalController;
use App\Http\Controllers\Api\V1\Savings\ListSavingsGoalsController;
use App\Http\Controllers\Api\V1\Savings\ShowSavingsGoalController;
use App\Http\Controllers\Api\V1\Savings\UpdateSavingsGoalController;
use App\Http\Controllers\Api\V1\SharedAccounts\ActivateSharedPotController;
use App\Http\Controllers\Api\V1\SharedAccounts\ClaimSharedTransactionController;
use App\Http\Controllers\Api\V1\SharedAccounts\ConfirmSettlementPaymentController;
use App\Http\Controllers\Api\V1\SharedAccounts\CreatePotMovementController;
use App\Http\Controllers\Api\V1\SharedAccounts\CreatePotMovementRuleController;
use App\Http\Controllers\Api\V1\SharedAccounts\CreateSharedAccountController;
use App\Http\Controllers\Api\V1\SharedAccounts\CreateSharedTransactionController;
use App\Http\Controllers\Api\V1\SharedAccounts\DeactivateSharedPotController;
use App\Http\Controllers\Api\V1\SharedAccounts\DeletePotMovementController;
use App\Http\Controllers\Api\V1\SharedAccounts\DeleteSharedTransactionController;
use App\Http\Controllers\Api\V1\SharedAccounts\InviteSharedAccountMemberController;
use App\Http\Controllers\Api\V1\SharedAccounts\LeaveSharedAccountController;
use App\Http\Controllers\Api\V1\SharedAccounts\ListPotMovementsController;
use App\Http\Controllers\Api\V1\SharedAccounts\ListSettlementPaymentsController;
use App\Http\Controllers\Api\V1\SharedAccounts\ListSharedAccountsController;
use App\Http\Controllers\Api\V1\SharedAccounts\ListSharedTransactionsController;
use App\Http\Controllers\Api\V1\SharedAccounts\MarkSettlementPaymentPaidController;
use App\Http\Controllers\Api\V1\SharedAccounts\ReleaseSharedTransactionClaimController;
use App\Http\Controllers\Api\V1\SharedAccounts\ReplacePotCardDigitsController;
use App\Http\Controllers\Api\V1\SharedAccounts\SetTargetAccountController;
use App\Http\Controllers\Api\V1\SharedAccounts\ShowPotMonthController;
use App\Http\Controllers\Api\V1\SharedAccounts\ShowSharedAccountBalancesController;
use App\Http\Controllers\Api\V1\SharedAccounts\ShowSharedAccountController;
use App\Http\Controllers\Api\V1\SharedAccounts\ShowSharedPotController;
use App\Http\Controllers\Api\V1\SharedAccounts\TriggerSettlementController;
use App\Http\Controllers\Api\V1\SharedAccounts\UpdatePotMovementController;
use App\Http\Controllers\Api\V1\SharedAccounts\UpdateSharedAccountController;
use App\Http\Controllers\Api\V1\SharedAccounts\UpdateSharedTransactionController;
use App\Http\RateLimiting\LoginRateLimit;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(static function (): void {
    Route::post('/auth/register', RegisterUserController::class)
        ->middleware('throttle:register')
        ->name('auth.register');

    Route::post('/auth/login', LoginController::class)
        ->middleware('throttle:' . LoginRateLimit::NAME)
        ->name('auth.login');

    Route::post('/auth/two-factor-challenge', TwoFactorChallengeController::class)
        ->middleware('throttle:5,1,two-factor-challenge')
        ->name('auth.two-factor-challenge');

    Route::post('/auth/two-factor-challenge/resend', ResendTwoFactorCodeController::class)
        ->middleware('throttle:1,1,two-factor-resend')
        ->name('auth.two-factor-challenge.resend');

    Route::post('/auth/forgot-password', ForgotPasswordController::class)
        ->middleware('throttle:5,1,forgot-password')
        ->name('auth.forgot-password');

    Route::post('/auth/reset-password', ResetPasswordController::class)
        ->middleware('throttle:5,1,reset-password')
        ->name('auth.reset-password');

    // Signed link from the mail; works without a session (opened on another device).
    Route::get('/auth/verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware('signed')
        ->name('auth.verify-email');

    Route::middleware('auth:sanctum')->group(static function (): void {
        Route::post('/auth/logout', LogoutController::class)->name('auth.logout');

        // Password-protected, so a hijacked session cannot guess the password without limit.
        Route::prefix('two-factor')->name('two-factor.')->middleware('throttle:5,1,two-factor-setup')->group(static function (): void {
            Route::post('/totp', StartTotpSetupController::class)->name('totp.start');
            Route::post('/email', EnableEmailTwoFactorController::class)->name('email.enable');
            Route::post('/totp/confirm', ConfirmTotpController::class)->name('totp.confirm');
            Route::delete('/', DisableTwoFactorController::class)->name('disable');
        });

        Route::get('/user', CurrentUserController::class)->name('user');

        Route::post('/auth/verification-notification', ResendVerificationController::class)
            ->middleware('throttle:3,1')
            ->name('auth.verification-notification');

        Route::get('/settings', [SettingsController::class, 'show'])->name('settings.show');
        Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');

        // Everything below needs a verified email (AUTH-02). Auth, user and settings routes stay above.
        Route::middleware('verified')->group(static function (): void {
            Route::get('/accounts', ListAccountsController::class)->name('accounts.index');
            Route::post('/accounts', CreateAccountController::class)->name('accounts.store');

            Route::patch('/accounts/{account}', RenameAccountController::class)
                ->whereNumber('account')
                ->can('update', 'account')
                ->name('accounts.update');
            Route::put('/accounts/{account}/card-digits', ReplaceCardDigitsController::class)
                ->whereNumber('account')
                ->can('update', 'account')
                ->name('accounts.card-digits.replace');
            Route::post('/accounts/{account}/archive', ArchiveAccountController::class)
                ->whereNumber('account')
                ->can('archive', 'account')
                ->name('accounts.archive');
            Route::post('/accounts/{account}/unarchive', UnarchiveAccountController::class)
                ->whereNumber('account')
                ->can('unarchive', 'account')
                ->name('accounts.unarchive');

            Route::get('/accounts/{account}/transactions', ListAccountTransactionsController::class)
                ->whereNumber('account')
                ->can('viewTransactions', 'account')
                ->name('accounts.transactions.index');
            Route::post('/accounts/{account}/transactions', CreateTransactionController::class)
                ->whereNumber('account')
                ->can('bookTransaction', 'account')
                ->name('accounts.transactions.store');
            Route::post('/transfers', CreateTransferController::class)->name('transfers.store');
            Route::patch('/transactions/{transaction}', UpdateTransactionController::class)
                ->whereNumber('transaction')
                ->can('update', 'transaction')
                ->name('transactions.update');
            Route::delete('/transactions/{transaction}', DeleteTransactionController::class)
                ->whereNumber('transaction')
                ->can('delete', 'transaction')
                ->name('transactions.destroy');

            Route::get('/recurring-transactions', ListRecurringTransactionsController::class)->name('recurring-transactions.index');
            Route::post('/recurring-transactions', CreateRecurringTransactionController::class)->name('recurring-transactions.store');
            Route::get('/recurring-transactions/{recurringTransaction}', ShowRecurringTransactionController::class)
                ->whereNumber('recurringTransaction')
                ->can('view', 'recurringTransaction')
                ->name('recurring-transactions.show');
            Route::patch('/recurring-transactions/{recurringTransaction}', UpdateRecurringTransactionController::class)
                ->whereNumber('recurringTransaction')
                ->can('update', 'recurringTransaction')
                ->name('recurring-transactions.update');
            Route::delete('/recurring-transactions/{recurringTransaction}', DeleteRecurringTransactionController::class)
                ->whereNumber('recurringTransaction')
                ->can('delete', 'recurringTransaction')
                ->name('recurring-transactions.destroy');

            Route::prefix('friend-link')->name('friend-link.')->group(static function (): void {
                Route::get('/', ShowFriendLinkController::class)->name('show');
                Route::get('/qr', ShowFriendQrController::class)
                    ->middleware('throttle:30,1,friend-link-qr')
                    ->name('qr');
                Route::post('/regenerate', RegenerateFriendLinkController::class)
                    ->middleware('throttle:10,1,friend-link-regenerate')
                    ->name('regenerate');
                Route::get('/{token}', PreviewFriendLinkController::class)
                    ->where('token', FriendToken::PATTERN)
                    ->middleware('throttle:30,1,friend-link-preview')
                    ->name('preview');
            });

            Route::get('/dashboard', ShowDashboardSummaryController::class)->name('dashboard.show');
            Route::get('/stats/categories', ShowCategoryStatsController::class)->name('stats.categories');
            Route::get('/savings-goals', ListSavingsGoalsController::class)->name('savings-goals.index');
            Route::post('/savings-goals', CreateSavingsGoalController::class)->name('savings-goals.store');
            Route::get('/savings-goals/{savingsGoal}', ShowSavingsGoalController::class)
                ->whereNumber('savingsGoal')
                ->can('view', 'savingsGoal')
                ->name('savings-goals.show');
            Route::patch('/savings-goals/{savingsGoal}', UpdateSavingsGoalController::class)
                ->whereNumber('savingsGoal')
                ->can('update', 'savingsGoal')
                ->name('savings-goals.update');
            Route::delete('/savings-goals/{savingsGoal}', DeleteSavingsGoalController::class)
                ->whereNumber('savingsGoal')
                ->can('delete', 'savingsGoal')
                ->name('savings-goals.destroy');

            Route::get('/shared-accounts', ListSharedAccountsController::class)->name('shared-accounts.index');
            Route::post('/shared-accounts', CreateSharedAccountController::class)->name('shared-accounts.store');
            Route::get('/shared-accounts/{sharedAccount}', ShowSharedAccountController::class)
                ->whereNumber('sharedAccount')
                ->can('view', 'sharedAccount')
                ->name('shared-accounts.show');
            Route::patch('/shared-accounts/{sharedAccount}', UpdateSharedAccountController::class)
                ->whereNumber('sharedAccount')
                ->can('update', 'sharedAccount')
                ->name('shared-accounts.update');

            Route::post('/shared-accounts/{sharedAccount}/members', InviteSharedAccountMemberController::class)
                ->whereNumber('sharedAccount')
                ->can('invite', 'sharedAccount')
                ->name('shared-accounts.members.store');
            Route::patch('/shared-accounts/{sharedAccount}/membership', SetTargetAccountController::class)
                ->whereNumber('sharedAccount')
                ->can('update', 'sharedAccount')
                ->name('shared-accounts.membership.update');
            Route::delete('/shared-accounts/{sharedAccount}/membership', LeaveSharedAccountController::class)
                ->whereNumber('sharedAccount')
                ->can('leave', 'sharedAccount')
                ->name('shared-accounts.membership.destroy');

            Route::get('/shared-accounts/{sharedAccount}/pot', ShowSharedPotController::class)
                ->whereNumber('sharedAccount')
                ->can('view', 'sharedAccount')
                ->name('shared-accounts.pot.show');
            Route::post('/shared-accounts/{sharedAccount}/pot', ActivateSharedPotController::class)
                ->whereNumber('sharedAccount')
                ->can('managePot', 'sharedAccount')
                ->name('shared-accounts.pot.store');
            Route::delete('/shared-accounts/{sharedAccount}/pot', DeactivateSharedPotController::class)
                ->whereNumber('sharedAccount')
                ->can('managePot', 'sharedAccount')
                ->name('shared-accounts.pot.destroy');
            Route::get('/shared-accounts/{sharedAccount}/pot/movements', ListPotMovementsController::class)
                ->whereNumber('sharedAccount')
                ->can('view', 'sharedAccount')
                ->name('shared-accounts.pot.movements.index');
            Route::post('/shared-accounts/{sharedAccount}/pot/movements', CreatePotMovementController::class)
                ->whereNumber('sharedAccount')
                ->can('managePot', 'sharedAccount')
                ->name('shared-accounts.pot.movements.store');
            Route::put('/shared-accounts/{sharedAccount}/pot/card-digits', ReplacePotCardDigitsController::class)
                ->whereNumber('sharedAccount')
                ->can('managePot', 'sharedAccount')
                ->name('shared-accounts.pot.card-digits.replace');
            Route::get('/shared-accounts/{sharedAccount}/pot/months/{month}', ShowPotMonthController::class)
                ->whereNumber('sharedAccount')
                ->can('view', 'sharedAccount')
                ->name('shared-accounts.pot.months.show');
            Route::post('/shared-accounts/{sharedAccount}/pot/movement-rules', CreatePotMovementRuleController::class)
                ->whereNumber('sharedAccount')
                ->can('managePot', 'sharedAccount')
                ->name('shared-accounts.pot.movement-rules.store');
            Route::patch('/shared-accounts/{sharedAccount}/pot/movements/{movement}', UpdatePotMovementController::class)
                ->whereNumber(['sharedAccount', 'movement'])
                ->scopeBindings()
                ->can('view', 'sharedAccount')
                ->can('update', 'movement')
                ->name('shared-accounts.pot.movements.update');
            Route::delete('/shared-accounts/{sharedAccount}/pot/movements/{movement}', DeletePotMovementController::class)
                ->whereNumber(['sharedAccount', 'movement'])
                ->scopeBindings()
                ->can('view', 'sharedAccount')
                ->can('delete', 'movement')
                ->name('shared-accounts.pot.movements.destroy');

            Route::get('/shared-accounts/{sharedAccount}/balances', ShowSharedAccountBalancesController::class)
                ->whereNumber('sharedAccount')
                ->can('view', 'sharedAccount')
                ->name('shared-accounts.balances.show');
            Route::post('/shared-accounts/{sharedAccount}/settlements', TriggerSettlementController::class)
                ->whereNumber('sharedAccount')
                ->can('settle', 'sharedAccount')
                ->name('shared-accounts.settlements.store');
            Route::get('/shared-accounts/{sharedAccount}/settlement-payments', ListSettlementPaymentsController::class)
                ->whereNumber('sharedAccount')
                ->can('view', 'sharedAccount')
                ->name('shared-accounts.settlement-payments.index');
            Route::post('/settlement-payments/{settlementPayment}/paid', MarkSettlementPaymentPaidController::class)
                ->whereNumber('settlementPayment')
                ->middleware('throttle:10,1,settlement-payment-paid')
                ->can('markPaid', 'settlementPayment')
                ->name('settlement-payments.paid');
            Route::post('/settlement-payments/{settlementPayment}/confirm', ConfirmSettlementPaymentController::class)
                ->whereNumber('settlementPayment')
                ->middleware('throttle:10,1,settlement-payment-confirm')
                ->can('confirm', 'settlementPayment')
                ->name('settlement-payments.confirm');
            Route::get('/shared-accounts/{sharedAccount}/transactions', ListSharedTransactionsController::class)
                ->whereNumber('sharedAccount')
                ->can('view', 'sharedAccount')
                ->name('shared-accounts.transactions.index');
            Route::post('/shared-accounts/{sharedAccount}/transactions', CreateSharedTransactionController::class)
                ->whereNumber('sharedAccount')
                ->can('bookTransaction', 'sharedAccount')
                ->name('shared-accounts.transactions.store');
            Route::post('/shared-accounts/{sharedAccount}/recurring-transactions', CreateSharedRecurringTransactionController::class)
                ->whereNumber('sharedAccount')
                ->can('bookTransaction', 'sharedAccount')
                ->name('shared-accounts.recurring-transactions.store');
            Route::patch('/shared-accounts/{sharedAccount}/transactions/{transaction}', UpdateSharedTransactionController::class)
                ->whereNumber(['sharedAccount', 'transaction'])
                ->scopeBindings()
                ->can('view', 'sharedAccount')
                ->can('update', 'transaction')
                ->name('shared-accounts.transactions.update');
            Route::delete('/shared-accounts/{sharedAccount}/transactions/{transaction}', DeleteSharedTransactionController::class)
                ->whereNumber(['sharedAccount', 'transaction'])
                ->scopeBindings()
                ->can('view', 'sharedAccount')
                ->can('delete', 'transaction')
                ->name('shared-accounts.transactions.destroy');

            Route::post('/shared-accounts/{sharedAccount}/transactions/{transaction}/claim', ClaimSharedTransactionController::class)
                ->whereNumber(['sharedAccount', 'transaction'])
                ->scopeBindings()
                ->can('view', 'sharedAccount')
                ->name('shared-accounts.transactions.claim.store');
            Route::delete('/shared-accounts/{sharedAccount}/transactions/{transaction}/claim', ReleaseSharedTransactionClaimController::class)
                ->whereNumber(['sharedAccount', 'transaction'])
                ->scopeBindings()
                ->can('view', 'sharedAccount')
                ->can('release', 'transaction')
                ->name('shared-accounts.transactions.claim.destroy');

            Route::get('/categories', SearchCategoriesController::class)->name('categories.index');
            Route::post('/categories', FindOrCreateCategoryController::class)
                ->middleware('throttle:categories')
                ->name('categories.store');

            Route::prefix('notifications')->name('notifications.')->group(static function (): void {
                Route::get('/', ListNotificationsController::class)->name('index');
                Route::get('/unread-count', UnreadNotificationCountController::class)->name('unread-count');
                Route::post('/read-all', MarkAllNotificationsReadController::class)->name('read-all');
                Route::post('/{notification}/read', MarkNotificationReadController::class)
                    ->whereUuid('notification')
                    ->name('read');
            });
            Route::get('/friends', ListFriendsController::class)->name('friends.index');
            Route::delete('/friends/{friend}', RemoveFriendController::class)
                ->whereNumber('friend')
                ->name('friends.destroy');
            Route::get('/friend-requests', ListFriendRequestsController::class)->name('friend-requests.index');
            Route::post('/friend-requests', SendFriendRequestController::class)
                ->middleware('throttle:10,1,friend-request-send')
                ->name('friend-requests.store');
            Route::post('/friendships/qr', RedeemFriendQrController::class)
                ->middleware('throttle:10,1,friendship-qr-redeem')
                ->name('friendships.qr');
            Route::post('/friend-requests/{friendship}/accept', AcceptFriendRequestController::class)
                ->whereNumber('friendship')
                ->can('accept', 'friendship')
                ->middleware('throttle:10,1,friend-request-accept')
                ->name('friend-requests.accept');
            Route::post('/friend-requests/{friendship}/decline', DeclineFriendRequestController::class)
                ->whereNumber('friendship')
                ->can('decline', 'friendship')
                ->middleware('throttle:10,1,friend-request-decline')
                ->name('friend-requests.decline');

            // The uploaded image is decoded and re-encoded, which is CPU and memory heavy: throttle per user.
            Route::post('/profile/avatar', UploadAvatarController::class)
                ->middleware('throttle:10,1,avatar-upload')
                ->name('profile.avatar.update');
            Route::delete('/profile/avatar', RemoveAvatarController::class)->name('profile.avatar.destroy');
            Route::get('/users/{user}/avatar', ShowAvatarController::class)
                ->whereNumber('user')
                ->name('users.avatar');
        });
    });
});
