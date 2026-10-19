<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

/**
 * Kind of account (KON-06). New kinds (e.g. investment) are added as cases without touching the schema.
 */
enum AccountType: string
{
    case Private = 'private';
}
