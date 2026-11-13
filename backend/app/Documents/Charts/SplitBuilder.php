<?php

declare(strict_types=1);

namespace App\Documents\Charts;

use App\Documents\Formatting\AmountFormatter;
use App\Documents\Formatting\PercentFormatter;
use App\Domain\Identity\Locale;
use Closure;
use InvalidArgumentException;

/**
 * Builds the `segments` of a split block (vorlagen/README.md). Zero parts drop out. At most 6 parts stay: with more,
 * the 5 largest remain and the rest merge into one "other" part that lists the merged labels in `sub`.
 *
 * @phpstan-type Segment array{label: string, sub?: string, value: string, pct: float, share: string, color: string, show_share: bool}
 */
final readonly class SplitBuilder
{
    private const int MAX_PARTS = 6;

    private const int SHARE_MIN_PERCENT = 8;

    private const string OTHER = 'other';

    public function __construct(
        private AmountFormatter $amounts,
        private PercentFormatter $percents,
    ) {}

    /**
     * Colors "1".."6" by rank, largest first (categories).
     *
     * @param list<SplitPart> $parts
     *
     * @throws InvalidArgumentException
     *
     * @return list<Segment>
     */
    public function byRank(array $parts, Locale $locale, string $otherLabel): array
    {
        return $this->build($parts, $locale, $otherLabel, static fn(SplitPart $part, int $rank): string => PersonColors::forPosition($rank));
    }

    /**
     * Colors from the document-wide person map (people).
     *
     * @param list<SplitPart> $parts
     *
     * @throws InvalidArgumentException
     *
     * @return list<Segment>
     */
    public function byPerson(array $parts, Locale $locale, string $otherLabel, PersonColors $colors): array
    {
        return $this->build($parts, $locale, $otherLabel, static fn(SplitPart $part, int $rank): string => $colors->for($part->key));
    }

    /**
     * @param list<SplitPart> $parts
     * @param Closure(SplitPart, int): string $colorOf
     *
     * @throws InvalidArgumentException
     *
     * @return list<Segment>
     */
    private function build(array $parts, Locale $locale, string $otherLabel, Closure $colorOf): array
    {
        array_map(static fn(SplitPart $part) => ChartLimits::assertWithin($part->cents), $parts);

        $parts = array_values(array_filter($parts, static fn(SplitPart $part): bool => $part->cents > 0));
        usort($parts, static fn(SplitPart $a, SplitPart $b): int => $b->cents <=> $a->cents);

        $total = array_sum(array_map(static fn(SplitPart $part): int => $part->cents, $parts));
        $kept = array_slice($parts, 0, count($parts) > self::MAX_PARTS ? self::MAX_PARTS - 1 : self::MAX_PARTS);
        $rest = array_slice($parts, count($kept));
        $segments = [];

        foreach ($kept as $rank => $part) {
            $segments[] = $this->segment($part->label, '', $part->cents, $colorOf($part, $rank), $total, $locale);
        }

        if ($rest !== []) {
            $segments[] = $this->segment(
                $otherLabel,
                implode(', ', array_map(static fn(SplitPart $part): string => $part->label, $rest)),
                array_sum(array_map(static fn(SplitPart $part): int => $part->cents, $rest)),
                self::OTHER,
                $total,
                $locale,
            );
        }

        return $segments;
    }

    /**
     * @return Segment
     */
    private function segment(string $label, string $sub, int $cents, string $color, int $total, Locale $locale): array
    {
        $pct = $cents / $total * 100;

        return [
            'label' => $label,
            ...($sub === '' ? [] : ['sub' => $sub]),
            'value' => $this->amounts->format($cents, $locale),
            'pct' => round($pct, 2),
            'share' => $this->percents->format($pct, $locale),
            'color' => $color,
            'show_share' => $cents * 100 >= self::SHARE_MIN_PERCENT * $total,
        ];
    }
}
