<?php

declare(strict_types=1);

namespace App\Domain\Dashboard;

use App\Domain\Shared\Money;

/**
 * Own-share total of one category over a period.
 */
final readonly class CategoryTotal
{
    public function __construct(
        public int $categoryId,
        public string $categoryName,
        public Money $total,
    ) {}
}
