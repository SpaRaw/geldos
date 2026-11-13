<?php

declare(strict_types=1);

namespace App\Documents\Charts;

/**
 * One person's saldo (paid minus own share, int cents) for a diverging chart.
 */
final readonly class Balance
{
    public function __construct(
        public string $name,
        public int $cents,
        public string $color,
    ) {}
}
