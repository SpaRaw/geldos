<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class InvalidSplit extends DomainException
{
    public static function nonPositiveTotal(int $totalCents): self
    {
        return new self("Split total must be greater than 0 cents, got {$totalCents}.");
    }

    public static function noParticipants(): self
    {
        return new self('Split needs at least one participant.');
    }

    public static function duplicateParticipant(int $userId): self
    {
        return new self("Participant {$userId} appears more than once.");
    }

    public static function nonPositiveValue(int $userId, int $value): self
    {
        return new self("Participant {$userId} needs a value greater than 0, got {$value}.");
    }
}
