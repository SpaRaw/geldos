<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Friendship\FriendPair;
use App\Domain\Friendship\FriendshipStatus;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/**
 * @extends Factory<Friendship>
 */
final class FriendshipFactory extends Factory
{
    /**
     * @return array<model-property<Friendship>, mixed>
     */
    public function definition(): array
    {
        return [
            'status' => FriendshipStatus::Pending,
            'accepted_at' => null,
        ];
    }

    /**
     * Pair the two users. The first one is the requester unless `requestedBy` says otherwise.
     */
    public function between(User $first, User $second): self
    {
        $pair = FriendPair::of($first->id, $second->id);

        return $this->state([
            'user_low_id' => $pair->lowId,
            'user_high_id' => $pair->highId,
            'requester_id' => $first->id,
        ]);
    }

    public function requestedBy(User $requester): self
    {
        return $this->state(['requester_id' => $requester->id]);
    }

    public function accepted(): self
    {
        return $this->state([
            'status' => FriendshipStatus::Accepted,
            'accepted_at' => Date::now(),
        ]);
    }
}
