<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * How a user proves the second factor at login. `Totp` is an authenticator app, `Email` is a code sent by mail.
 */
enum TwoFactorMethod: string
{
    case Totp = 'totp';
    case Email = 'email';
}
