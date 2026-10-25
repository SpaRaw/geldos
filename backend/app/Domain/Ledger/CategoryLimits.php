<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

final readonly class CategoryLimits
{
    public const int NAME_MAX_LENGTH = 50;

    /**
     * Autocomplete suggestions per request.
     */
    public const int SEARCH_RESULT_LIMIT = 10;
}
