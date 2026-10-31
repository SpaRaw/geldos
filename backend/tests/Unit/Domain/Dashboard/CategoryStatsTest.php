<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Dashboard;

use App\Domain\Dashboard\CategoryStats;
use App\Domain\Dashboard\CategoryTotal;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CategoryStats::class)]
#[CoversClass(CategoryTotal::class)]
final class CategoryStatsTest extends TestCase
{
    public function test_income_and_expense_are_sorted_by_amount_descending(): void
    {
        $stats = new CategoryStats(
            income: [$this->total(1, 'Gehalt', 10_000), $this->total(2, 'Zins', 50_000)],
            expense: [$this->total(3, 'Miete', 30_000), $this->total(4, 'Restaurant', 3_000), $this->total(5, 'Auto', 90_000)],
        );

        self::assertSame([2, 1], $this->ids($stats->income));
        self::assertSame([5, 3, 4], $this->ids($stats->expense));
    }

    public function test_equal_amounts_are_ordered_by_name_then_id(): void
    {
        $stats = new CategoryStats(
            income: [],
            expense: [$this->total(9, 'Kino', 1_000), $this->total(8, 'Kino', 1_000), $this->total(7, 'Bücher', 1_000)],
        );

        self::assertSame([7, 8, 9], $this->ids($stats->expense));
    }

    public function test_empty_stats_stay_empty(): void
    {
        $stats = new CategoryStats([], []);

        self::assertSame([], $stats->income);
        self::assertSame([], $stats->expense);
    }

    private function total(int $categoryId, string $name, int $cents): CategoryTotal
    {
        return new CategoryTotal($categoryId, $name, Money::ofCents($cents));
    }

    /**
     * @param list<CategoryTotal> $totals
     *
     * @return list<int>
     */
    private function ids(array $totals): array
    {
        return array_map(static fn(CategoryTotal $total): int => $total->categoryId, $totals);
    }
}
