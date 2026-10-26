<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

/**
 * How often a recurring transaction repeats (TRA-05).
 */
enum RecurrenceInterval: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';
}
