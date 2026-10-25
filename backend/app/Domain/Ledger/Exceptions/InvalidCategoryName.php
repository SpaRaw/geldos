<?php

declare(strict_types=1);

namespace App\Domain\Ledger\Exceptions;

use DomainException;

final class InvalidCategoryName extends DomainException
{
    public static function notValidText(): self
    {
        return new self('Category name must be valid UTF-8 text.');
    }
}
