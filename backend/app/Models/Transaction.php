<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ledger\PaymentMethod;
use App\Domain\Ledger\TransactionType;
use Carbon\CarbonImmutable;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $account_id
 * @property int $user_id
 * @property TransactionType $type
 * @property int $amount_cents
 * @property CarbonImmutable $booked_on
 * @property string|null $description
 * @property int|null $category_id
 * @property int|null $counter_account_id
 * @property int|null $recurring_transaction_id
 * @property int|null $shared_transaction_id
 * @property int|null $settlement_payment_id set on the rows a confirmed settlement payment books into the private accounts
 * @property int|null $shared_pot_movement_id set on the row a contribution or payout books into the private account
 * @property bool $is_refund
 * @property int|null $account_closing_id closing of the book of `account_id`; set means the row is read-only (ABS-03)
 * @property int|null $counter_account_closing_id closing of the book of `counter_account_id` (transfers)
 * @property PaymentMethod|null $payment_method null on transfers and pot movements (TRA-06)
 * @property string|null $card_digits snapshot of the card ending when paid by card
 * @property-read SharedTransaction|null $sharedTransaction
 * @property-read SharedPotMovement|null $sharedPotMovement
 * @property-read Category|null $category
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['type', 'amount_cents', 'booked_on', 'description', 'category_id', 'payment_method', 'card_digits'])]
final class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory;

    /**
     * Mirrors the column default so a freshly created model matches the stored row.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_refund' => false,
    ];

    public function isClosed(): bool
    {
        return $this->account_closing_id !== null || $this->counter_account_closing_id !== null;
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
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<SharedPotMovement, $this>
     */
    public function sharedPotMovement(): BelongsTo
    {
        return $this->belongsTo(SharedPotMovement::class);
    }

    /**
     * @return BelongsTo<SharedTransaction, $this>
     */
    public function sharedTransaction(): BelongsTo
    {
        return $this->belongsTo(SharedTransaction::class);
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
            'is_refund' => 'boolean',
            'payment_method' => PaymentMethod::class,
        ];
    }
}
