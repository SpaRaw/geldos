<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use App\Domain\SharedAccounts\SettlementMode;
use Carbon\CarbonImmutable;
use Database\Factories\SharedAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Fluent;

/**
 * @property int $id
 * @property string $name
 * @property SettlementMode $settlement_mode
 * @property bool $has_bank_account GEM-23: the real shared bank account is tracked, so Einzahlung and Auszahlung are allowed
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['name', 'settlement_mode', 'has_bank_account'])]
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
        'has_bank_account' => false,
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
     * GEM-24: group cards by digits. Rows outlive the bank account switch; the resource hides them while it is off.
     *
     * @return HasMany<SharedAccountCard, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(SharedAccountCard::class)->orderBy('digits');
    }

    /**
     * Einzahlungen and Auszahlungen of this account's bank account (GEM-18). Scopes the route binding of `{movement}`.
     *
     * @return HasMany<SharedPotMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(SharedPotMovement::class);
    }

    /**
     * The bank balance in cents. A model loaded without {@see self::withBankBalance()} asks the database once.
     */
    public function bankBalanceCents(): int
    {
        if (! array_key_exists('bank_balance_cents', $this->attributes)) {
            $this->setRawAttributes([...$this->attributes, 'bank_balance_cents' => self::query()->withBankBalance()->findOrFail($this->id)->getAttribute('bank_balance_cents')], true);
        }

        return new Fluent($this->attributes)->integer('bank_balance_cents');
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user->id)->exists();
    }

    /**
     * GEM-23, GEM-25: adds `bank_balance_cents`: Einzahlungen minus Auszahlungen, minus expenses and plus income the
     * shared account paid itself. No query per account.
     *
     * @param Builder<SharedAccount> $query
     */
    public function scopeWithBankBalance(Builder $query): void
    {
        $movements = SharedPotMovement::query()
            ->selectRaw('COALESCE(SUM(CASE WHEN kind = ? THEN amount_cents ELSE -amount_cents END), 0)', [PotMovementKind::Contribution->value])
            ->whereColumn('shared_pot_movements.shared_account_id', 'shared_accounts.id');
        $booked = SharedTransaction::query()
            ->selectRaw('COALESCE(SUM(CASE WHEN type = ? THEN amount_cents ELSE -amount_cents END), 0)', [TransactionType::Income->value])
            ->whereColumn('shared_transactions.shared_account_id', 'shared_accounts.id')
            ->whereIn('payment_method', SharedPaymentMethod::paidBySharedValues());

        $query->addSelect('shared_accounts.*')->selectRaw(
            "(({$movements->toSql()}) + ({$booked->toSql()})) as bank_balance_cents",
            [...$movements->getBindings(), ...$booked->getBindings()],
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settlement_mode' => SettlementMode::class,
            'has_bank_account' => 'boolean',
        ];
    }
}
