<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SavingsGoal;
use App\Models\User;

final readonly class SavingsGoalPolicy
{
    public function view(User $user, SavingsGoal $goal): bool
    {
        return $this->owns($user, $goal);
    }

    public function update(User $user, SavingsGoal $goal): bool
    {
        return $this->owns($user, $goal);
    }

    public function delete(User $user, SavingsGoal $goal): bool
    {
        return $this->owns($user, $goal);
    }

    private function owns(User $user, SavingsGoal $goal): bool
    {
        return $goal->user_id === $user->id;
    }
}
