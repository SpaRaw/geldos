<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ledger\PaymentMethod;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitMode;
use App\Domain\SharedAccounts\SplitParticipant;
use Carbon\CarbonImmutable;
use Database\Factories\RecurringTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $account_id
 * @property int|null $shared_account_id
 * @property int|null $paid_by
 * @property bool $paid_from_pot
 * @property PotMovementKind|null $pot_movement_kind set on a rule that books contributions or payouts (GEM-18)
 * @property SplitMode|null $split_mode
 * @property list<array{user_id: int, value: int}>|null $split_participants
 * @property TransactionType $type
 * @property int $amount_cents
 * @property string|null $description
 * @property int|null $category_id
 * @property RecurrenceInterval $interval
 * @property CarbonImmutable $start_on
 * @property CarbonImmutable|null $end_on
 * @property PaymentMethod|null $payment_method null on shared and pot movement rules (TRA-06)
 * @property string|null $card_digits snapshot of the card ending when paid by card
 * @property-read User $user
 * @property-read Account|null $account
 * @property-read SharedAccount|null $sharedAccount
 * @property-read Category|null $category
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['account_id', 'shared_account_id', 'paid_by', 'paid_from_pot', 'pot_movement_kind', 'split_mode', 'split_participants', 'type', 'amount_cents', 'description', 'category_id', 'interval', 'start_on', 'end_on', 'payment_method', 'card_digits'])]
final class RecurringTransaction extends Model
{
    /** @use HasFactory<RecurringTransactionFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['paid_from_pot' => false];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * @return BelongsTo<SharedAccount, $this>
     */
    public function sharedAccount(): BelongsTo
    {
        return $this->belongsTo(SharedAccount::class);
    }

    public function isShared(): bool
    {
        return $this->shared_account_id !== null && $this->pot_movement_kind === null;
    }

    /**
     * Column values that store a split definition on a rule.
     *
     * @return array{split_mode: SplitMode, split_participants: list<array{user_id: int, value: int}>}
     */
    public static function splitAttributes(Split $split): array
    {
        return [
            'split_mode' => $split->mode,
            'split_participants' => array_map(
                static fn(SplitParticipant $participant): array => ['user_id' => $participant->userId, 'value' => $participant->value],
                $split->participants,
            ),
        ];
    }

    /**
     * The split definition of a shared rule.
     *
     * @throws LogicException on a private rule, which has none
     */
    public function split(): Split
    {
        if ($this->split_mode === null || $this->split_participants === null) {
            throw new LogicException("Recurring transaction {$this->id} has no split.");
        }

        return new Split($this->split_mode, array_map(
            static fn(array $participant): SplitParticipant => new SplitParticipant($participant['user_id'], $participant['value']),
            $this->split_participants,
        ));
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
            'paid_from_pot' => 'boolean',
            'pot_movement_kind' => PotMovementKind::class,
            'split_mode' => SplitMode::class,
            'split_participants' => 'array',
            'interval' => RecurrenceInterval::class,
            'start_on' => 'immutable_date',
            'end_on' => 'immutable_date',
            'payment_method' => PaymentMethod::class,
        ];
    }
}
