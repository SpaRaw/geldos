<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Shared\Money;
use App\Models\SharedPot;

final readonly class ComputePotBalanceAction
{
    /**
     * The only pot balance formula: opening balance. Later tickets add bookings and movements here.
     */
    public function handle(SharedPot $pot): Money
    {
        return Money::ofCents($pot->opening_balance_cents);
    }
}
