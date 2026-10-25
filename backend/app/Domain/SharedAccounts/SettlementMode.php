<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

enum SettlementMode: string
{
    case Manual = 'manual';
    case Automatic = 'automatic';
}
