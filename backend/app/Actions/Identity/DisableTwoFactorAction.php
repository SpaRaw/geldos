<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\User;

final readonly class DisableTwoFactorAction
{
    /**
     * Turns two-factor off and drops the secret. Also cancels an unconfirmed setup.
     */
    public function handle(User $user): void
    {
        $user->two_factor_method = null;
        $user->two_factor_secret = null;
        $user->two_factor_confirmed_at = null;
        $user->two_factor_last_step = null;
        $user->save();
    }
}
