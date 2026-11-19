<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Domain\SharedAccounts\SharedPaymentMethod;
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
 * @property string|null $payment_method `PaymentMethod` value on a private rule (TRA-06), `SharedPaymentMethod` value on a shared rule (TRA-07), null on pot movement rules
 * @property string|null $card_digits snapshot of the card ending when paid by card
 * @property int|null $card_account_id private account of the card of a shared rule, null once it is gone
 * @property int|null $group_card_id group card of a shared rule paid with a group card or a card of another group, null once it is gone
 * @property-read User $user
 * @property-read Account|null $account
 * @property-read Account|null $cardAccount
 * @property-read SharedAccount|null $sharedAccount
 * @property-read Category|null $category
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['account_id', 'shared_account_id', 'paid_by', 'pot_movement_kind', 'split_mode', 'split_participants', 'type', 'amount_cents', 'description', 'category_id', 'interval', 'start_on', 'end_on', 'payment_method', 'card_digits', 'card_account_id', 'group_card_id'])]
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
     * @return BelongsTo<Account, $this>
     */
    public function cardAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'card_account_id');
    }

    /**
     * @return BelongsTo<SharedAccount, $this>
     */
    public function sharedAccount(): BelongsTo
    {
        return $this->belongsTo(SharedAccount::class);
    }

    public function sharedPaymentMethod(): SharedPaymentMethod
    {
        return SharedPaymentMethod::tryFrom($this->payment_method ?? '') ?? SharedPaymentMethod::Cash;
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
            'pot_movement_kind' => PotMovementKind::class,
            'split_mode' => SplitMode::class,
            'split_participants' => 'array',
            'interval' => RecurrenceInterval::class,
            'start_on' => 'immutable_date',
            'end_on' => 'immutable_date',
        ];
    }
}
