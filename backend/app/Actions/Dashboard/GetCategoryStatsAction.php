<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Domain\Dashboard\CategoryStats;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class GetCategoryStatsAction
{
    public function __construct(private OwnShareLedger $ownShareLedger) {}

    /**
     * Both bounds are inclusive days.
     *
     * @throws MoneyOverflow
     */
    public function handle(User $user, CarbonImmutable $from, CarbonImmutable $to): CategoryStats
    {
        return new CategoryStats(
            income: $this->ownShareLedger->incomeByCategory($user, $from, $to),
            expense: $this->ownShareLedger->expenseByCategory($user, $from, $to),
        );
    }
}
