<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use Illuminate\Support\Facades\Password;

final readonly class SendPasswordResetLinkAction
{
    /**
     * Sends the link when the account exists. The outcome is deliberately not returned: callers
     * must answer the same way for known, unknown and throttled emails (no user enumeration).
     */
    public function handle(string $email): void
    {
        Password::sendResetLink(['email' => $email]);
    }
}
