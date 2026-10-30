<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class OpenSettlementPayments extends DomainException
{
    public static function create(): self
    {
        return new self('Unconfirmed settlement payments exist, settle them first.');
    }
}
