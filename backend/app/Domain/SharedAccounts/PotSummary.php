<?php

declare(strict_types=1);

namespace App\Domain\SharedAccounts;

use App\Domain\Shared\Money;

final readonly class PotSummary
{
    public function __construct(public bool $active, public Money $balance) {}

    public static function inactive(): self
    {
        return new self(false, Money::zero());
    }
}
