<?php

declare(strict_types=1);

namespace App\Domain\Shared\Exceptions;

use DomainException;

final class InvalidAllocationRatios extends DomainException
{
    public static function noRatios(): self
    {
        return new self('Allocation needs at least one ratio.');
    }

    public static function negativeRatio(): self
    {
        return new self('Allocation ratios must not be negative.');
    }

    public static function noPositiveRatio(): self
    {
        return new self('Allocation needs at least one ratio greater than zero.');
    }
}
