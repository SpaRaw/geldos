<?php

declare(strict_types=1);

namespace App\Documents\Charts;

use App\Documents\DocumentPalette;

/**
 * Chart color per person, fixed for one document: first person gets "1", the next "2", and so on.
 * Everyone past the sixth color shares "other". Build it once from the full person list and pass it to every chart.
 */
final readonly class PersonColors
{
    /**
     * @param array<string, string> $byKey
     */
    private function __construct(private array $byKey) {}

    /**
     * @param list<string> $keys one stable key per person (user id or name), in display order; duplicates keep their first color
     */
    public static function assign(array $keys): self
    {
        $byKey = [];

        foreach ($keys as $key) {
            $byKey[$key] ??= self::forPosition(count($byKey));
        }

        return new self($byKey);
    }

    public static function forPosition(int $zeroBasedIndex): string
    {
        return DocumentPalette::CHART_KEYS[$zeroBasedIndex] ?? 'other';
    }

    public function for(string $key): string
    {
        return $this->byKey[$key] ?? 'other';
    }
}
