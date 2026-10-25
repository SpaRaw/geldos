<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Domain\Savings\Exceptions\AccountAlreadyLinked;
use App\Models\SavingsGoal;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class UpdateSavingsGoalAction
{
    /**
     * @param array<string, mixed> $changes validated attributes only
     *
     * @throws AccountAlreadyLinked when a concurrent request linked the account first
     */
    public function handle(SavingsGoal $goal, array $changes): SavingsGoal
    {
        try {
            $goal->update($changes);
        } catch (UniqueConstraintViolationException) {
            throw AccountAlreadyLinked::create();
        }

        return $goal->load('account');
    }
}
