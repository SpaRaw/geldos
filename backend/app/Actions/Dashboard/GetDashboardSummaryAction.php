<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Domain\Dashboard\MonthSummary;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Fluent;

final readonly class GetDashboardSummaryAction
{
    public function __construct(private OwnShareLedger $ownShareLedger) {}

    /**
     * Savings goals count with their monthly rate while they run, i.e. until the month of their end date.
     *
     * @throws MoneyOverflow
     */
    public function handle(User $user, CarbonImmutable $month): MonthSummary
    {
        $rates = $user->savingsGoals()
            ->where('ends_on', '>=', $month->startOfMonth()->toDateString())
            ->sum('monthly_rate_cents');

        return new MonthSummary(
            income: $this->ownShareLedger->income($user, $month),
            expense: $this->ownShareLedger->expense($user, $month),
            savingsRates: Money::ofCents(new Fluent(['cents' => $rates])->integer('cents')),
            netContributions: $this->ownShareLedger->netContributions($user, $month),
        );
    }
}
