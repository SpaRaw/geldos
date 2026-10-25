<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\InvalidTotpCode;
use App\Domain\Identity\Exceptions\NoPendingTwoFactorLogin;
use App\Domain\Identity\Exceptions\TooManyTwoFactorAttempts;
use App\Domain\Identity\TotpAuthenticator;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\ConnectionInterface;
use SensitiveParameter;

final readonly class ChallengeTwoFactorAction
{
    public function __construct(
        private StatefulGuard $guard,
        private PendingTwoFactorLogin $pending,
        private TotpAuthenticator $totp,
        private ConnectionInterface $database,
        private TwoFactorAttemptLimit $attempts,
    ) {}

    /**
     * Finishes a login that waits for its second factor. A code works once: its time step is
     * stored, so replaying it fails. The login only starts when the code is right.
     *
     * @throws NoPendingTwoFactorLogin
     * @throws InvalidTotpCode
     * @throws TooManyTwoFactorAttempts
     */
    public function handle(#[SensitiveParameter] string $code): void
    {
        $pending = $this->pending->current();

        // The row lock makes two parallel requests with the same code race on one step.
        $user = $this->database->transaction(fn(): User => $this->verify($pending['user_id'], $code));

        $this->pending->clear();
        $this->guard->login($user, $pending['remember']);
    }

    /**
     * @throws NoPendingTwoFactorLogin
     * @throws InvalidTotpCode
     * @throws TooManyTwoFactorAttempts
     */
    private function verify(int $userId, #[SensitiveParameter] string $code): User
    {
        $user = User::query()->lockForUpdate()->find($userId);
        $secret = $user?->two_factor_secret;

        if ($user === null || ! $user->hasTwoFactorEnabled() || $secret === null) {
            $this->pending->clear();

            throw NoPendingTwoFactorLogin::create();
        }

        $this->attempts->ensureNotLocked($user->id);

        try {
            $step = $this->totp->verify($secret, $code, CarbonImmutable::now()->getTimestamp(), $user->two_factor_last_step ?? 0);
        } catch (InvalidTotpCode $wrongCode) {
            $this->pending->recordFailure();
            $this->attempts->recordWrongCode($user->id);

            throw $wrongCode;
        }

        $user->two_factor_last_step = $step;
        $user->save();
        $this->attempts->clear($user->id);

        return $user;
    }
}
