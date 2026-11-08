<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SharedPotMovement;
use App\Models\User;

/**
 * GEM-18: only the booker changes a movement. The route also requires membership, so a former member cannot.
 */
final readonly class SharedPotMovementPolicy
{
    public function update(User $user, SharedPotMovement $movement): bool
    {
        return $movement->user_id === $user->id;
    }

    public function delete(User $user, SharedPotMovement $movement): bool
    {
        return $movement->user_id === $user->id;
    }
}
