<?php

declare(strict_types=1);

namespace App\Actions\Identity;

/**
 * Outcome of a login attempt. Callers match on it exhaustively, so a later step only needs a
 * new case here.
 */
enum LoginResult
{
    case Authenticated;
    case InvalidCredentials;

    /** Password is right, the user is not logged in yet: a second-factor code is required. */
    case TwoFactorRequired;

    /** Like TwoFactorRequired, and a code was sent to the user's email. */
    case TwoFactorEmailRequired;
}
