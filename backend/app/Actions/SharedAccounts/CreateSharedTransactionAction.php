<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Models\Account;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use App\Notifications\SharedTransactionAdded;
use App\Notifications\SharedTransactionNotice;
use App\Notifications\SharedTransactionOpened;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;

final readonly class CreateSharedTransactionAction
{
    public function __construct(
        private DatabaseManager $database,
        private ReplaceSharesAction $replaceShares,
        private MirrorSharedTransactionAction $mirror,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $activePot,
    ) {}

    /**
     * Payer and participants must be members of the account; the caller validates that.
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function handle(
        User $creator,
        SharedAccount $sharedAccount,
        int $paidBy,
        TransactionType $type,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
    ): SharedTransaction {
        $draft = $this->draft($sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split);
        $draft->paid_by = $paidBy;

        return $this->persist($draft, $creator, $sharedAccount, $split);
    }

    /**
     * OCR-07, VER-05: books my own payment and puts its mirror on the account of the scanned card, not on my target
     * account. The account is mine and active, and participants are members; the caller validates that.
     *
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function handleOnAccount(
        User $creator,
        SharedAccount $sharedAccount,
        TransactionType $type,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
        Account $mirrorAccount,
    ): SharedTransaction {
        return $this->database->transaction(function () use ($creator, $sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split, $mirrorAccount): SharedTransaction {
            $created = $this->handle($creator, $sharedAccount, $creator->id, $type, $amount, $bookedOn, $description, $categoryId, $split);
            $this->mirror->moveTo($created, $mirrorAccount);

            return $created;
        });
    }

    /**
     * GEM-10: books an expense whose payer is open. It counts nowhere until a member claims it.
     * Participants must be members of the account; the caller validates that.
     *
     * @throws InvalidSplit
     * @throws OpenPayerNeedsExpense
     * @throws SplitSumMismatch
     */
    public function handleOpen(
        User $creator,
        SharedAccount $sharedAccount,
        TransactionType $type,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
    ): SharedTransaction {
        if ($type !== TransactionType::Expense) {
            throw OpenPayerNeedsExpense::create();
        }

        return $this->persist(
            $this->draft($sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split),
            $creator,
            $sharedAccount,
            $split,
        );
    }

    /**
     * GEM-17: books an expense or income paid by the shared pot. It moves the pot balance, not the members' nets, and
     * has no private mirror. Participants must be members of the account; the caller validates that.
     *
     * @throws InvalidSplit
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function handleFromPot(
        User $creator,
        SharedAccount $sharedAccount,
        TransactionType $type,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
    ): SharedTransaction {
        return $this->persistFromPot(
            $this->draft($sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split),
            $creator,
            $sharedAccount,
            $split,
        );
    }

    /**
     * Books one occurrence of a shared recurring rule as the rule's creator. The unique index on
     * (recurring_transaction_id, booked_on) stops a duplicate.
     *
     * @throws InvalidSplit
     * @throws PotNotActive
     * @throws SplitSumMismatch
     * @throws UniqueConstraintViolationException when the occurrence is already booked
     */
    public function handleRecurring(RecurringTransaction $rule, Split $split, CarbonImmutable $bookedOn): SharedTransaction
    {
        $sharedAccount = $rule->sharedAccount ?? $rule->sharedAccount()->firstOrFail();
        $draft = $sharedAccount->transactions()->make([
            'type' => $rule->type,
            'amount_cents' => $rule->amount_cents,
            'booked_on' => $bookedOn,
            'description' => $rule->description,
            'category_id' => $rule->category_id,
            'paid_by' => $rule->paid_by,
            'split_mode' => $split->mode,
        ]);
        $draft->recurring_transaction_id = $rule->id;
        $draft->setRelation('category', $rule->category);
        $draft->setRelation('payer', $rule->payer);

        $creator = $rule->user ?? $rule->user()->firstOrFail();

        return $rule->paid_from_pot
            ? $this->persistFromPot($draft, $creator, $sharedAccount, $split)
            : $this->persist($draft, $creator, $sharedAccount, $split);
    }

    /**
     * @throws InvalidSplit
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    private function persistFromPot(SharedTransaction $draft, User $creator, SharedAccount $sharedAccount, Split $split): SharedTransaction
    {
        return $this->database->transaction(function () use ($draft, $creator, $sharedAccount, $split): SharedTransaction {
            $this->lock->handle($sharedAccount->id);
            $this->activePot->handle($sharedAccount->id);

            $draft->paid_from_pot = true;

            return $this->persist($draft, $creator, $sharedAccount, $split);
        });
    }

    private function draft(
        SharedAccount $sharedAccount,
        TransactionType $type,
        Money $amount,
        CarbonImmutable $bookedOn,
        string $description,
        int $categoryId,
        Split $split,
    ): SharedTransaction {
        return $sharedAccount->transactions()->make([
            'type' => $type,
            'amount_cents' => $amount->cents(),
            'booked_on' => $bookedOn,
            'description' => $description === '' ? null : $description,
            'category_id' => $categoryId,
            'split_mode' => $split->mode,
        ]);
    }

    /**
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    private function persist(SharedTransaction $draft, User $creator, SharedAccount $sharedAccount, Split $split): SharedTransaction
    {
        $created = $this->database->transaction(function () use ($draft, $creator, $sharedAccount, $split): SharedTransaction {
            $this->lock->handle($sharedAccount->id);

            $draft->creator()->associate($creator);
            $draft->setRelation('sharedAccount', $sharedAccount);
            $draft->save();

            $this->replaceShares->handle($draft, $split);
            $this->mirror->handle($draft);

            return $draft->loadMissing(['category', 'shares']);
        });

        $this->database->connection()->afterCommit(fn() => $this->notifyAffectedMembers($creator, $sharedAccount, $created));

        return $created;
    }

    /**
     * NOT-01: everyone concerned hears about a new entry. An open entry concerns every member, since any of them may
     * have paid it. A pot entry concerns its participants, since nobody paid it personally.
     */
    private function notifyAffectedMembers(User $creator, SharedAccount $sharedAccount, SharedTransaction $sharedTransaction): void
    {
        $members = $sharedAccount->loadMissing('members')->members;
        $notice = new SharedTransactionNotice(
            $sharedAccount->id,
            $sharedTransaction->id,
            $sharedAccount->name,
            $creator->username,
            $sharedTransaction->amount_cents,
        );

        if ($sharedTransaction->isOpen()) {
            Notification::send(
                $members->reject(static fn(User $member): bool => $member->id === $creator->id)->values(),
                new SharedTransactionOpened($notice),
            );

            return;
        }

        $affectedIds = $sharedTransaction->shares
            ->pluck('user_id')
            ->when($sharedTransaction->paid_by !== null, static fn($ids) => $ids->push($sharedTransaction->paid_by))
            ->unique()
            ->reject(static fn(int $id): bool => $id === $creator->id)
            ->values();

        Notification::send(
            $members->whereIn('id', $affectedIds->all())->values(),
            new SharedTransactionAdded($notice),
        );
    }
}
