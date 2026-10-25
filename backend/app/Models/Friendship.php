<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Friendship\FriendshipStatus;
use Carbon\CarbonImmutable;
use Database\Factories\FriendshipFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_low_id
 * @property int $user_high_id
 * @property int $requester_id
 * @property FriendshipStatus $status
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $userLow
 * @property-read User $userHigh
 */
#[Fillable(['user_low_id', 'user_high_id', 'requester_id', 'status', 'accepted_at'])]
final class Friendship extends Model
{
    /** @use HasFactory<FriendshipFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'accepted_at' => null,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function userLow(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_low_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function userHigh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_high_id');
    }

    public function isMember(User $user): bool
    {
        return $user->id === $this->user_low_id || $user->id === $this->user_high_id;
    }

    /**
     * The other side of the friendship. Needs `userLow` and `userHigh` to be loaded.
     */
    public function counterpartOf(User $viewer): User
    {
        return $viewer->id === $this->user_low_id ? $this->userHigh : $this->userLow;
    }

    /**
     * @param Builder<self> $query
     */
    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(static function (Builder $inner) use ($user): void {
            $inner->where('user_low_id', $user->id)->orWhere('user_high_id', $user->id);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FriendshipStatus::class,
            'accepted_at' => 'immutable_datetime',
        ];
    }
}
