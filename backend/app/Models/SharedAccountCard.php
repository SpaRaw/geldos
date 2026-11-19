<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * GEM-24: the last four digits of a card of the shared bank account and the member who holds it.
 *
 * @property int $id
 * @property int $shared_account_id
 * @property string $digits
 * @property int $holder_id
 * @property User $holder
 * @property SharedAccount $sharedAccount
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['digits'])]
final class SharedAccountCard extends Model
{
    /**
     * @return BelongsTo<SharedAccount, $this>
     */
    public function sharedAccount(): BelongsTo
    {
        return $this->belongsTo(SharedAccount::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'holder_id');
    }
}
