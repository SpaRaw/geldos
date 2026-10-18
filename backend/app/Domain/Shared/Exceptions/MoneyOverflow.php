<?php

declare(strict_types=1);

namespace App\Domain\Shared\Exceptions;

use DomainException;

final class MoneyOverflow extends DomainException
{
    public static function inOperation(string $operation): self
    {
        return new self(sprintf('Money %s exceeds the supported range of cents.', $operation));
    }
}
