<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

/**
 * How a private income or expense was paid (TRA-06). A transfer between accounts has none. A card is named by its
 * four-digit ending, kept next to the method as a text snapshot.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Card = 'card';

    /**
     * An empty or missing method counts as cash (TRA-06).
     */
    public static function orCash(string $value): self
    {
        return self::tryFrom($value) ?? self::Cash;
    }
}
