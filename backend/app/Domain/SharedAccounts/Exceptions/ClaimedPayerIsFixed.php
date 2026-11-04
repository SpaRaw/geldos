<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class ClaimedPayerIsFixed extends DomainException
{
    public static function create(): self
    {
        return new self('The payer of a claimed entry cannot change; the claimer gives the claim back instead.');
    }
}
