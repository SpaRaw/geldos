<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts\Exceptions;

use DomainException;

final class SettlementPaymentNotPaid extends DomainException
{
    public static function create(): self
    {
        return new self('The settlement payment cannot be confirmed before the payer marked it as paid.');
    }
}
