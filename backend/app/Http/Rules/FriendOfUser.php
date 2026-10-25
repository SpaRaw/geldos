<?php

declare(strict_types=1);

namespace App\Http\Rules;

use App\Actions\Friendship\Friendships;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

use function is_int;

/**
 * The value is the id of an accepted friend of the given user.
 */
final readonly class FriendOfUser implements ValidationRule
{
    public function __construct(
        private User $user,
        private Friendships $friendships,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_int($value) || ! $this->friendships->isFriendId($this->user, $value)) {
            $fail('shared_accounts.member_not_friend')->translate();
        }
    }
}
