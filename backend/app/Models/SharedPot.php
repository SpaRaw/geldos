<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * GEM-16: the shared pot of one shared account. The row stays after deactivation, marked by `deactivated_at`.
 *
 * @property int $id
 * @property int $shared_account_id
 * @property int $opening_balance_cents
 * @property CarbonImmutable|null $deactivated_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['shared_account_id', 'opening_balance_cents', 'deactivated_at'])]
final class SharedPot extends Model
{
    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /**
     * @return HasMany<SharedPotCardDigit, $this>
     */
    public function cardDigits(): HasMany
    {
        return $this->hasMany(SharedPotCardDigit::class);
    }

    /**
     * @return list<string> ascending
     */
    public function sortedCardDigits(): array
    {
        return array_values(array_map(
            static fn(SharedPotCardDigit $cardDigit): string => $cardDigit->digits,
            $this->cardDigits()->orderBy('digits')->get()->all(),
        ));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_balance_cents' => 'integer',
            'deactivated_at' => 'immutable_datetime',
        ];
    }
}
