<?php

declare(strict_types=1);

namespace App\Documents\Charts;

/**
 * One slice input of a split chart. `key` identifies a person for the person color map; categories pass their label.
 */
final readonly class SplitPart
{
    public function __construct(
        public string $key,
        public string $label,
        public int $cents,
    ) {}
}
