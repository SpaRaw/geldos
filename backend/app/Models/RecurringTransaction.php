<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use Carbon\CarbonImmutable;
use Database\Factories\RecurringTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int $account_id
 * @property TransactionType $type
 * @property int $amount_cents
 * @property string|null $description
 * @property int $category_id
 * @property RecurrenceInterval $interval
 * @property CarbonImmutable $start_on
 * @property CarbonImmutable|null $end_on
 * @property-read User $user
 * @property-read Account $account
 * @property-read Category $category
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['account_id', 'type', 'amount_cents', 'description', 'category_id', 'interval', 'start_on', 'end_on'])]
final class RecurringTransaction extends Model
{
    /** @use HasFactory<RecurringTransactionFactory> */
    use HasFactory;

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'amount_cents' => 'integer',
            'interval' => RecurrenceInterval::class,
            'start_on' => 'immutable_date',
            'end_on' => 'immutable_date',
        ];
    }
}
