<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use App\Domain\SharedAccounts\SplitMode;
use DomainException;

final class SplitSumMismatch extends DomainException
{
    public static function for(SplitMode $mode, int $expected): self
    {
        return new self("Split mode \"{$mode->value}\" values must sum to {$expected}.");
    }
}
