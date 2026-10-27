<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\NoPendingTwoFactorLogin;
use App\Domain\Identity\Exceptions\TooManyTwoFactorAttempts;
use App\Domain\Identity\TwoFactorMethod;
use App\Models\User;

final readonly class ResendTwoFactorCodeAction
{
    public function __construct(
        private PendingTwoFactorLogin $pending,
        private EmailTwoFactorCode $emailCode,
        private TwoFactorAttemptLimit $attempts,
    ) {}

    /**
     * Sends a new code for the pending login. The old code stops working.
     *
     * @throws NoPendingTwoFactorLogin when there is no pending email-code login
     * @throws TooManyTwoFactorAttempts
     */
    public function handle(): void
    {
        $user = User::query()->find($this->pending->current()['user_id']);

        if ($user === null || ! $user->hasTwoFactorEnabled() || $user->two_factor_method !== TwoFactorMethod::Email) {
            $this->pending->clear();

            throw NoPendingTwoFactorLogin::create();
        }

        $this->attempts->ensureNotLocked($user->id);
        $this->emailCode->issue($user);
    }
}
