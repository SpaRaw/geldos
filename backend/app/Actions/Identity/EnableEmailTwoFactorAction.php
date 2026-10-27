<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Domain\Identity\Exceptions\EmailNotVerified;
use App\Domain\Identity\Exceptions\TwoFactorAlreadyEnabled;
use App\Domain\Identity\TwoFactorMethod;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class EnableEmailTwoFactorAction
{
    /**
     * Turns on the email code as second factor. It is active at once: the user already proved the
     * address when verifying it, and the request re-checked the password.
     *
     * @throws TwoFactorAlreadyEnabled when two-factor is active: it must be disabled first
     * @throws EmailNotVerified
     */
    public function handle(User $user): void
    {
        if ($user->hasTwoFactorEnabled()) {
            throw TwoFactorAlreadyEnabled::create();
        }

        if (! $user->hasVerifiedEmail()) {
            throw EmailNotVerified::create();
        }

        $user->two_factor_method = TwoFactorMethod::Email;
        $user->two_factor_secret = null;
        $user->two_factor_last_step = null;
        $user->two_factor_confirmed_at = CarbonImmutable::now();
        $user->two_factor_email_code_hash = null;
        $user->two_factor_email_code_expires_at = null;
        $user->two_factor_email_code_attempts = 0;
        $user->save();
    }
}
