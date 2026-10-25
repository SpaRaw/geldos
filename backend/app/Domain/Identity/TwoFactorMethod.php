<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * How a user proves the second factor at login. Only `Totp` is implemented so far.
 */
enum TwoFactorMethod: string
{
    case Totp = 'totp';
    case Email = 'email';
}
