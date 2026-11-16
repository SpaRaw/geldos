<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Accounts\AccountBalance;
use App\Domain\Accounts\AccountType;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\Shared\Money;
use Carbon\CarbonImmutable;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property AccountType $type
 * @property bool $is_main
 * @property int $opening_balance_cents
 * @property CarbonImmutable|null $archived_at
 * @property int|null $income_total_cents only present when the query loaded the balance totals
 * @property int|null $expense_total_cents only present when the query loaded the balance totals
 * @property int|null $transfers_in_total_cents only present when the query loaded the balance totals
 * @property int|null $transfers_out_total_cents only present when the query loaded the balance totals
 * @property-read User $user
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['name', 'opening_balance_cents'])]
final class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    /**
     * Mirrors the column defaults so a freshly created model is complete without a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'private',
        'is_main' => false,
        'opening_balance_cents' => 0,
        'archived_at' => null,
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @return HasMany<AccountClosing, $this>
     */
    public function closings(): HasMany
    {
        return $this->hasMany(AccountClosing::class);
    }

    /**
     * @return HasMany<AccountCardDigit, $this>
     */
    public function cardDigits(): HasMany
    {
        return $this->hasMany(AccountCardDigit::class)->orderBy('digits');
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(Transaction::class, 'counter_account_id');
    }

    /**
     * @throws MoneyOverflow
     */
    public function balance(): Money
    {
        $totalsLoaded = array_key_exists('income_total_cents', $this->attributes);
        $income = $totalsLoaded ? $this->income_total_cents ?? 0 : $this->sumOf(TransactionType::Income);
        $expense = $totalsLoaded ? $this->expense_total_cents ?? 0 : $this->sumOf(TransactionType::Expense);
        $transfersIn = $totalsLoaded ? $this->transfers_in_total_cents ?? 0 : $this->sumTransfers($this->incomingTransfers());
        $transfersOut = $totalsLoaded ? $this->transfers_out_total_cents ?? 0 : $this->sumTransfers($this->transactions());

        return new AccountBalance()->of(
            Money::ofCents($this->opening_balance_cents),
            Money::ofCents($income),
            Money::ofCents($expense),
            Money::ofCents($transfersIn),
            Money::ofCents($transfersOut),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'is_main' => 'boolean',
            'opening_balance_cents' => 'integer',
            'archived_at' => 'immutable_datetime',
            'income_total_cents' => 'integer',
            'expense_total_cents' => 'integer',
            'transfers_in_total_cents' => 'integer',
            'transfers_out_total_cents' => 'integer',
        ];
    }

    /**
     * @param HasMany<Transaction, $this> $relation
     */
    private function sumTransfers(HasMany $relation): int
    {
        return (int) $relation->where('type', TransactionType::Transfer)->sum('amount_cents');
    }

    private function sumOf(TransactionType $type): int
    {
        return (int) $this->transactions()->where('type', $type)->sum('amount_cents');
    }
}
