<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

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
