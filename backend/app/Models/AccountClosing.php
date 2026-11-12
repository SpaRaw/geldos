<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The monthly close of one private account book (ABS-01, ABS-02).
 *
 * @property int $id
 * @property int $account_id
 * @property string $period first day of the closed month, `Y-m-d`
 * @property int $balance_cents balance over all rows at closing time
 * @property CarbonImmutable $created_at
 */
final class AccountClosing extends Model
{
    public const null UPDATED_AT = null;

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'balance_cents' => 'integer',
        ];
    }
}
