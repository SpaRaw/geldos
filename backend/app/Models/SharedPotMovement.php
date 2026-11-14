<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\SharedAccounts\PotMovementKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * GEM-18: an Einzahlung to or Auszahlung from the shared bank account. Its private row in `transactions` follows it (VER-07).
 *
 * @property int $id
 * @property int $shared_account_id
 * @property int $user_id
 * @property int $account_id
 * @property PotMovementKind $kind
 * @property int $amount_cents
 * @property CarbonImmutable $booked_on
 * @property string|null $description
 * @property int|null $recurring_transaction_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['kind', 'amount_cents', 'booked_on', 'description'])]
final class SharedPotMovement extends Model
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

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
            'kind' => PotMovementKind::class,
            'amount_cents' => 'integer',
            'booked_on' => 'immutable_date',
        ];
    }
}
