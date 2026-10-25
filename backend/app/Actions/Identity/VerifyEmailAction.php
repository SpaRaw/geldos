<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\User;

final readonly class VerifyEmailAction
{
    /**
     * Idempotent: an already verified user keeps the original timestamp.
     */
    public function handle(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }
    }
}
