<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * Interface languages a user can choose. The value is the ISO 639-1 code stored in `users.locale`.
 */
enum Locale: string
{
    case De = 'de';
    case En = 'en';

    public const self DEFAULT = self::De;
}
