<?php

declare(strict_types=1);

namespace App\Domain\Dashboard;

/**
 * DAS-03: income and expense per category, biggest first. Equal amounts are ordered by name, then id,
 * so the order is the same on every call.
 */
final readonly class CategoryStats
{
    /** @var list<CategoryTotal> */
    public array $income;

    /** @var list<CategoryTotal> */
    public array $expense;

    /**
     * @param list<CategoryTotal> $income
     * @param list<CategoryTotal> $expense
     */
    public function __construct(array $income, array $expense)
    {
        $this->income = self::ranked($income);
        $this->expense = self::ranked($expense);
    }

    /**
     * @param list<CategoryTotal> $totals
     *
     * @return list<CategoryTotal>
     */
    private static function ranked(array $totals): array
    {
        usort($totals, static fn(CategoryTotal $a, CategoryTotal $b): int => [$b->total->cents(), $a->categoryName, $a->categoryId]
            <=> [$a->total->cents(), $b->categoryName, $b->categoryId]);

        return $totals;
    }
}
