<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class BankAccountRulesRunning extends DomainException
{
    public static function create(): self
    {
        return new self('The bank account cannot be switched off while an Einzahlung or Auszahlung rule still runs.');
    }
}
