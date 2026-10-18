<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

enum SplitMode: string
{
    case Equal = 'equal';
    case Absolute = 'absolute';
    case Percent = 'percent';
}
