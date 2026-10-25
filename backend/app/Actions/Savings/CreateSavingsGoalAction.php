<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Domain\Savings\Exceptions\AccountAlreadyLinked;
use App\Domain\Shared\Money;
use App\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class CreateSavingsGoalAction
{
    /**
     * @throws AccountAlreadyLinked when a concurrent request linked the account first
     */
    public function handle(
        User $user,
        int $accountId,
        string $name,
        Money $target,
        Money $monthlyRate,
        string $endsOn,
    ): SavingsGoal {
        try {
            $goal = $user->savingsGoals()->create([
                'account_id' => $accountId,
                'name' => $name,
                'target_cents' => $target->cents(),
                'monthly_rate_cents' => $monthlyRate->cents(),
                'ends_on' => $endsOn,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw AccountAlreadyLinked::create();
        }

        return $goal->load('account');
    }
}
