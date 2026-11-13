<?php

declare(strict_types=1);

namespace App\Documents\Charts;

use App\Documents\Formatting\AmountFormatter;
use App\Domain\Identity\Locale;
use InvalidArgumentException;

/**
 * Builds `ticks` and `bars` of a columns block (vorlagen/README.md). The axis spans from the lowest bar (or zero)
 * to the highest bar (or zero), rounded outward to a step of 1, 2 or 5 times a power of ten (at least 1 EUR).
 * pct = position on that axis, so the zero line sits at `base: true` when values are negative.
 */
final readonly class ColumnsBuilder
{
    private const int TARGET_INTERVALS = 3;

    private const int MIN_STEP_CENTS = 100;

    private const int MAX_MAGNITUDE = 10 ** 17;

    public function __construct(private AmountFormatter $amounts) {}

    /**
     * @param list<int> $values one value per bar, int cents
     * @param array<int, string> $xLabels label per bar index; bars without an entry get none
     *
     * @throws InvalidArgumentException
     *
     * @return array{ticks: list<array{label: string, pct: float, base: bool}>, bars: list<array{pct: float, x?: string, value?: string, start?: true, end?: true}>}
     */
    public function build(array $values, array $xLabels, Locale $locale): array
    {
        if ($values === []) {
            return ['ticks' => [], 'bars' => []];
        }

        array_map(ChartLimits::assertWithin(...), $values);

        $low = min(0, ...$values);
        $high = max(0, ...$values);
        $step = $this->step($high - $low);
        $bottom = $this->floorTo($low, $step);
        $top = max($this->ceilTo($high, $step), $bottom + $step);
        $range = $top - $bottom;

        $ticks = [];

        for ($tick = $bottom; $tick <= $top; $tick += $step) {
            $ticks[] = [
                'label' => $this->amounts->formatWhole($tick, $locale),
                'pct' => $this->pct($tick - $bottom, $range),
                'base' => $tick === 0,
            ];
        }

        $last = count($values) - 1;
        $peak = array_search(max($values), $values, true);
        $bars = [];

        foreach ($values as $index => $value) {
            $bars[] = [
                'pct' => $this->pct($value - $bottom, $range),
                ...(array_key_exists($index, $xLabels) ? ['x' => $xLabels[$index]] : []),
                ...($index === $peak || $index === $last ? ['value' => $this->amounts->format($value, $locale)] : []),
                ...($index === 0 ? ['start' => true] : []),
                ...($index === $last && $index !== 0 ? ['end' => true] : []),
            ];
        }

        return ['ticks' => $ticks, 'bars' => $bars];
    }

    private function pct(int $offset, int $range): float
    {
        return round($offset / $range * 100, 2);
    }

    private function step(int $span): int
    {
        $raw = max(self::MIN_STEP_CENTS, intdiv($this->ceilTo($span, self::TARGET_INTERVALS), self::TARGET_INTERVALS));

        for ($magnitude = self::MIN_STEP_CENTS; $magnitude <= self::MAX_MAGNITUDE; $magnitude *= 10) {
            foreach ([1, 2, 5] as $factor) {
                if ($factor * $magnitude >= $raw) {
                    return $factor * $magnitude;
                }
            }
        }

        return self::MAX_MAGNITUDE * 10;
    }

    private function ceilTo(int $value, int $step): int
    {
        return (intdiv($value, $step) + ($value % $step > 0 ? 1 : 0)) * $step;
    }

    private function floorTo(int $value, int $step): int
    {
        return intdiv($value, $step) * $step - ($value % $step < 0 ? $step : 0);
    }
}
