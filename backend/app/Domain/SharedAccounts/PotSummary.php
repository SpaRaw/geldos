<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\Shared\Money;

final readonly class PotSummary
{
    /**
     * @param list<string> $cardDigits GEM-22: card endings of the pot, ascending. Empty while it is inactive.
     */
    public function __construct(public bool $active, public Money $balance, public array $cardDigits) {}

    public static function inactive(): self
    {
        return new self(false, Money::zero(), []);
    }
}
