<?php

declare(strict_types=1);

use App\Domain\Accounts\Exceptions\MainAccountCannotBeArchived;
use App\Domain\Friendship\Exceptions\AlreadyFriends;
use App\Domain\Friendship\Exceptions\FriendLinkNotFound;
use App\Domain\Friendship\Exceptions\FriendRequestPending;
use App\Domain\Friendship\Exceptions\InvalidFriendQrCode;
use App\Domain\Friendship\Exceptions\OwnFriendLink;
use App\Domain\Identity\Exceptions\AvatarNotFound;
use App\Domain\Identity\Exceptions\EmailNotVerified;
use App\Domain\Identity\Exceptions\InvalidTotpCode;
use App\Domain\Identity\Exceptions\NoPendingTwoFactorLogin;
use App\Domain\Identity\Exceptions\TooManyTwoFactorAttempts;
use App\Domain\Identity\Exceptions\TwoFactorAlreadyEnabled;
use App\Domain\Identity\Exceptions\UnreadableAvatarImage;
use App\Domain\Ledger\Exceptions\AccountIsArchived;
use App\Domain\Ledger\Exceptions\BookIsClosed;
use App\Domain\Savings\Exceptions\AccountAlreadyLinked;
use App\Domain\SharedAccounts\Exceptions\BalanceNotSettled;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\NothingToSettle;
use App\Domain\SharedAccounts\Exceptions\OpenEntriesBlockLeave;
use App\Domain\SharedAccounts\Exceptions\OpenEntriesBlockSettlement;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\OpenPaymentsBlockLeave;
use App\Domain\SharedAccounts\Exceptions\OpenSettlementPayments;
use App\Domain\SharedAccounts\Exceptions\PayerAlreadySet;
use App\Domain\SharedAccounts\Exceptions\PotAlreadyActive;
use App\Domain\SharedAccounts\Exceptions\PotBalanceNotZero;
use App\Domain\SharedAccounts\Exceptions\PotHasRunningRules;
use App\Domain\SharedAccounts\Exceptions\PotMoneyBlocksLastMember;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentAlreadyConfirmed;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentAlreadyPaid;
use App\Domain\SharedAccounts\Exceptions\SettlementPaymentNotPaid;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: \dirname(__DIR__))
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(static function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        // API only: there is no login route to send guests to. They get 401 JSON (see shouldRenderJsonWhen).
        $middleware->redirectGuestsTo(null);
        $middleware->statefulApi();
        $middleware->alias(['verified' => EnsureEmailIsVerified::class]);
        // Before SubstituteBindings, so a missing bound model is reported in the user's language.
        $middleware->api(remove: [SubstituteBindings::class], append: [SetLocale::class, SubstituteBindings::class]);
    })
    ->withExceptions(static function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            static fn(Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport([MainAccountCannotBeArchived::class, AccountIsArchived::class, BookIsClosed::class]);

        $exceptions->render(
            static function (AccountIsArchived $exception): JsonResponse {
                $message = __('ledger.account_is_archived');

                return new JsonResponse(
                    ['message' => $message, 'errors' => ['account' => [$message]]],
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            },
        );

        $exceptions->render(
            static function (BookIsClosed $exception): JsonResponse {
                $message = __('ledger.book_closed');

                return new JsonResponse(
                    ['message' => $message, 'errors' => ['transaction' => [$message]]],
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            },
        );

        $exceptions->render(
            static function (MainAccountCannotBeArchived $exception): JsonResponse {
                $message = __('accounts.main_account_cannot_be_archived');

                return new JsonResponse(
                    ['message' => $message, 'errors' => ['account' => [$message]]],
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            },
        );

        // Also covers missing route-bound models: the framework turns them into a NotFoundHttpException
        // whose message names the model class and id.
        $exceptions->render(
            static fn(NotFoundHttpException $exception, Request $request): ?JsonResponse => $request->is('api/*')
                ? new JsonResponse(['message' => __('errors.not_found')], Response::HTTP_NOT_FOUND)
                : null,
        );

        $exceptions->map(
            SplitSumMismatch::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'split' => Lang::string('shared_accounts.split_sum_mismatch'),
            ]),
        );
        $exceptions->map(
            UnbalancedLedger::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'balances' => Lang::string('shared_accounts.unbalanced_ledger'),
            ]),
        );
        $exceptions->map(
            BalanceNotSettled::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'membership' => Lang::string('shared_accounts.balance_not_settled'),
            ]),
        );
        $exceptions->map(
            PotAlreadyActive::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'pot' => Lang::string('shared_accounts.pot_already_active'),
            ]),
        );
        $exceptions->map(
            PotNotActive::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'pot' => Lang::string('shared_accounts.pot_not_active'),
            ]),
        );
        $exceptions->map(
            PotHasRunningRules::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'pot' => Lang::string('shared_accounts.pot_has_running_rules'),
            ]),
        );
        $exceptions->map(
            PotBalanceNotZero::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'pot' => Lang::string('shared_accounts.pot_balance_not_zero'),
            ]),
        );
        $exceptions->map(
            OpenPaymentsBlockLeave::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'membership' => Lang::string('shared_accounts.open_payments_block_leave'),
            ]),
        );
        $exceptions->map(
            NothingToSettle::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'settlement' => Lang::string('shared_accounts.nothing_to_settle'),
            ]),
        );
        $exceptions->map(
            OpenSettlementPayments::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'settlement' => Lang::string('shared_accounts.open_settlement_payments'),
            ]),
        );
        $exceptions->map(
            SettlementPaymentAlreadyPaid::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'payment' => Lang::string('shared_accounts.payment_already_paid'),
            ]),
        );
        $exceptions->map(
            SettlementPaymentNotPaid::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'payment' => Lang::string('shared_accounts.payment_not_paid'),
            ]),
        );
        $exceptions->map(
            SettlementPaymentAlreadyConfirmed::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'payment' => Lang::string('shared_accounts.payment_already_confirmed'),
            ]),
        );
        $exceptions->map(
            PayerAlreadySet::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'claim' => Lang::string('shared_accounts.payer_already_set'),
            ]),
        );
        $exceptions->map(
            ClaimedPayerIsFixed::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'paid_by' => Lang::string('shared_accounts.claimed_payer_is_fixed'),
            ]),
        );
        $exceptions->map(
            OpenPayerNeedsExpense::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'paid_by' => Lang::string('shared_accounts.open_payer_needs_expense'),
            ]),
        );
        $exceptions->map(
            OpenEntriesBlockSettlement::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'settlement' => Lang::string('shared_accounts.open_entries_block_settlement'),
            ]),
        );
        $exceptions->map(
            PotMoneyBlocksLastMember::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'membership' => Lang::string('shared_accounts.pot_money_blocks_last_member'),
            ]),
        );
        $exceptions->map(
            OpenEntriesBlockLeave::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'membership' => Lang::string('shared_accounts.open_entries_block_leave'),
            ]),
        );
        $exceptions->map(
            InvalidSplit::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'split' => Lang::string('shared_accounts.split_invalid'),
            ]),
        );

        $exceptions->map(
            AccountAlreadyLinked::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'account_id' => Lang::string('savings.account_already_linked'),
            ]),
        );

        $exceptions->dontReport([AvatarNotFound::class, UnreadableAvatarImage::class]);
        $exceptions->render(static fn(AvatarNotFound $exception): JsonResponse => new JsonResponse(
            ['message' => __('errors.not_found')],
            Response::HTTP_NOT_FOUND,
        ));
        $exceptions->render(
            static function (UnreadableAvatarImage $exception): JsonResponse {
                $message = __('avatars.unreadable');

                return new JsonResponse(
                    ['message' => $message, 'errors' => ['avatar' => [$message]]],
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            },
        );

        $exceptions->dontReport(FriendLinkNotFound::class);
        $exceptions->render(static fn(FriendLinkNotFound $exception): JsonResponse => response()->json(
            ['message' => __('friendship.link_not_found')],
            Response::HTTP_NOT_FOUND,
        ));
        $exceptions->dontReport(InvalidFriendQrCode::class);
        $exceptions->map(
            InvalidFriendQrCode::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'c' => __('friendship.invalid_qr_code'),
            ]),
        );
        $exceptions->map(
            OwnFriendLink::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'token' => __('friendship.own_link'),
            ]),
        );

        // A missing or expired pending login looks like a wrong code: it reveals nothing.
        $exceptions->map(
            InvalidTotpCode::class,
            static fn(): ValidationException => ValidationException::withMessages(['code' => __('auth.two_factor_invalid')]),
        );
        $exceptions->map(
            NoPendingTwoFactorLogin::class,
            static fn(): ValidationException => ValidationException::withMessages(['code' => __('auth.two_factor_invalid')]),
        );
        $exceptions->map(
            TooManyTwoFactorAttempts::class,
            static fn(TooManyTwoFactorAttempts $exception): ThrottleRequestsException => new ThrottleRequestsException(
                app('translator')->string('auth.two_factor_locked'),
                null,
                ['Retry-After' => (string) $exception->retryAfterSeconds],
            ),
        );
        $exceptions->map(
            TwoFactorAlreadyEnabled::class,
            static fn(): ValidationException => ValidationException::withMessages(['password' => __('auth.two_factor_already_enabled')]),
        );
        $exceptions->map(
            EmailNotVerified::class,
            static fn(): ValidationException => ValidationException::withMessages(['email' => __('auth.two_factor_email_unverified')]),
        );
        $exceptions->map(
            AlreadyFriends::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'token' => __('friendship.already_friends'),
            ]),
        );
        $exceptions->map(
            FriendRequestPending::class,
            static fn(): ValidationException => ValidationException::withMessages([
                'token' => __('friendship.request_pending'),
            ]),
        );
    })->create();
