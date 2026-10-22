<?php

declare(strict_types=1);

namespace App\Actions\Identity;

/**
 * Outcome of a login attempt. Callers match on it exhaustively, so a later step such as a
 * two-factor challenge only needs a new case here.
 */
enum LoginResult
{
    case Authenticated;
    case InvalidCredentials;
}
