<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\SplitMode;
use Carbon\CarbonImmutable;
use Database\Factories\SharedTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $shared_account_id
 * @property int|null $settlement_id null while the booking is in the open book (ABS-01)
 * @property int $created_by
 * @property int|null $paid_by null while the payer is open (GEM-10) or when the pot paid
 * @property bool $paid_from_pot true when the shared pot paid (GEM-17)
 * @property CarbonImmutable|null $claimed_at set when a member claimed the open entry (GEM-12)
 * @property TransactionType $type
 * @property int $amount_cents
 * @property CarbonImmutable $booked_on
 * @property string|null $description
 * @property int $category_id
 * @property SplitMode $split_mode
 * @property int|null $recurring_transaction_id
 * @property-read Category $category
 * @property-read Collection<int, SharedTransactionShare> $shares
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['type', 'amount_cents', 'booked_on', 'description', 'category_id', 'paid_by', 'split_mode'])]
final class SharedTransaction extends Model
{
    /** @use HasFactory<SharedTransactionFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['paid_from_pot' => false];

    public function isClosed(): bool
    {
        return $this->settlement_id !== null;
    }

    public function isOpen(): bool
    {
        return $this->paid_by === null && ! $this->paid_from_pot;
    }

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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<SharedTransactionShare, $this>
     */
    public function shares(): HasMany
    {
        return $this->hasMany(SharedTransactionShare::class)->orderBy('user_id');
    }

    /**
     * GEM-10: nobody paid yet and the pot did not pay either.
     *
     * @param Builder<SharedTransaction> $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('paid_by')->where('paid_from_pot', false);
    }

    /**
     * ABS-01: the open book holds every booking that no settlement has closed yet.
     *
     * @param Builder<SharedTransaction> $query
     */
    public function scopeInOpenBook(Builder $query): void
    {
        $query->whereNull('settlement_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'amount_cents' => 'integer',
            'booked_on' => 'immutable_date',
            'claimed_at' => 'immutable_datetime',
            'paid_from_pot' => 'boolean',
            'split_mode' => SplitMode::class,
        ];
    }
}
