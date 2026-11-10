<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $shared_account_id
 * @property int|null $triggered_by null for the automatic month-end run
 * @property CarbonImmutable $created_at
 * @property-read SharedAccount $sharedAccount
 */
final class Settlement extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<SharedAccount, $this>
     */
    public function sharedAccount(): BelongsTo
    {
        return $this->belongsTo(SharedAccount::class);
    }

    /**
     * @return HasMany<SettlementPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SettlementPayment::class)->orderBy('id');
    }

    /**
     * Snapshot of the members the closed book belonged to (ABS-01).
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'settlement_members')->orderBy('users.id');
    }
}
