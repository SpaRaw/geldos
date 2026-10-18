<?php

declare(strict_types=1);

namespace App\Domain\Shared\Exceptions;

use DomainException;

final class InvalidMoneyAmount extends DomainException
{
    public static function notADecimal(): self
    {
        return new self('Money amount must be a decimal number with at most 2 decimal places, e.g. "12.34".');
    }

    public static function outOfRange(): self
    {
        return new self('Money amount exceeds the supported range of cents.');
    }
}
