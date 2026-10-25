<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Savings;

use App\Domain\Savings\SavingsProgress;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SavingsProgress::class)]
final class SavingsProgressTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function cases(): iterable
    {
        yield 'nothing saved' => [0, 100_000, 0];

        yield 'negative balance' => [-5_000, 100_000, 0];

        yield 'quarter' => [25_000, 100_000, 2_500];

        yield 'rounds down' => [1, 3, 3_333];

        yield 'exactly reached' => [100_000, 100_000, 10_000];

        yield 'capped when exceeded' => [250_000, 100_000, 10_000];

        yield 'zero target' => [100, 0, 0];

        yield 'huge amounts do not overflow' => [99_999_999_999, 100_000_000_000, 9_999];
    }

    #[DataProvider('cases')]
    public function test_progress_in_basis_points(int $current, int $target, int $expected): void
    {
        self::assertSame($expected, new SavingsProgress()->basisPoints(Money::ofCents($current), Money::ofCents($target)));
    }
}
