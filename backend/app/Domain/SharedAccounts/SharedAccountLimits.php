<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

final readonly class SharedAccountLimits
{
    public const int NAME_MAX_LENGTH = 50;

    /**
     * Invited friends, the creator not counted.
     */
    public const int MAX_INVITEES = 19;
}
