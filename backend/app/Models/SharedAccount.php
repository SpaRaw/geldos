<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\SharedAccounts\SettlementMode;
use Carbon\CarbonImmutable;
use Database\Factories\SharedAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $name
 * @property SettlementMode $settlement_mode
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['name', 'settlement_mode'])]
final class SharedAccount extends Model
{
    /** @use HasFactory<SharedAccountFactory> */
    use HasFactory;

    /**
     * Mirrors the column default so a freshly created model matches the stored row.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'settlement_mode' => 'manual',
    ];

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'shared_account_members')
            ->using(SharedAccountMember::class)
            ->withPivot(['target_account_id', 'joined_at'])
            ->orderBy('users.username')
            ->orderBy('users.id');
    }

    /**
     * @return HasMany<SharedTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(SharedTransaction::class);
    }

    /**
     * @return HasOne<SharedPot, $this>
     */
    public function pot(): HasOne
    {
        return $this->hasOne(SharedPot::class);
    }

    /**
     * Contributions and payouts of this account's pot (GEM-18). Scopes the route binding of `{movement}`.
     *
     * @return HasManyThrough<SharedPotMovement, SharedPot, $this>
     */
    public function movements(): HasManyThrough
    {
        return $this->hasManyThrough(SharedPotMovement::class, SharedPot::class);
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settlement_mode' => SettlementMode::class,
        ];
    }
}
