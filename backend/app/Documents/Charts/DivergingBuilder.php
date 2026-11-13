<?php

declare(strict_types=1);

namespace App\Documents\Charts;

use App\Documents\Formatting\AmountFormatter;
use App\Domain\Identity\Locale;
use InvalidArgumentException;

/**
 * Builds the `rows` of a diverging block (vorlagen/README.md): pct = |saldo| / largest |saldo| * 100.
 * `value` is the unsigned amount; the caller adds the word ("bekommt", "zahlt").
 */
final readonly class DivergingBuilder
{
    public function __construct(private AmountFormatter $amounts) {}

    /**
     * @param list<Balance> $balances
     *
     * @throws InvalidArgumentException
     *
     * @return list<array{name: string, color: string, pos: bool, neg: bool, pct: float, value: string}>
     */
    public function build(array $balances, Locale $locale): array
    {
        array_map(static fn(Balance $balance) => ChartLimits::assertWithin($balance->cents), $balances);

        $largest = max([0, ...array_map(static fn(Balance $balance): int => abs($balance->cents), $balances)]);
        $rows = [];

        foreach ($balances as $balance) {
            $rows[] = [
                'name' => $balance->name,
                'color' => $balance->color,
                'pos' => $balance->cents > 0,
                'neg' => $balance->cents < 0,
                'pct' => $largest === 0 ? 0.0 : round(abs($balance->cents) / $largest * 100, 2),
                'value' => $this->amounts->format(abs($balance->cents), $locale),
            ];
        }

        return $rows;
    }
}
