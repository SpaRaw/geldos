<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Actions\SharedAccounts\EnsurePotIsActive;
use App\Actions\SharedAccounts\LockSharedAccount;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Domain\SharedAccounts\SplitCalculator;
use App\Models\RecurringTransaction;
use App\Models\SharedAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;

final readonly class CreateSharedRecurringTransactionAction
{
    public function __construct(
        private SplitCalculator $splitCalculator,
        private DatabaseManager $database,
        private LockSharedAccount $lock,
        private EnsurePotIsActive $activePot,
    ) {}

    /**
     * Payer and participants must be members of the account; the caller validates that.
     * The split is checked now so a rule that could never book is refused up front.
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
        string $description,
        int $categoryId,
        RecurrenceInterval $interval,
        CarbonImmutable $startOn,
        string $endOn,
        Split $split,
    ): RecurringTransaction {
        $this->splitCalculator->calculate($amount->cents(), $split->mode, $split->participants);

        return $creator->recurringTransactions()->create([
            ...$this->attributes($sharedAccount, $type, $amount, $description, $categoryId, $interval, $startOn, $endOn, $split),
            'paid_by' => $paidBy,
        ])->load('category');
    }

    /**
     * GEM-17: a rule the shared pot pays. Participants must be members of the account; the caller validates that.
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
        string $description,
        int $categoryId,
        RecurrenceInterval $interval,
        CarbonImmutable $startOn,
        string $endOn,
        Split $split,
    ): RecurringTransaction {
        $this->splitCalculator->calculate($amount->cents(), $split->mode, $split->participants);
        $attributes = $this->attributes($sharedAccount, $type, $amount, $description, $categoryId, $interval, $startOn, $endOn, $split);

        return $this->database->transaction(function () use ($creator, $sharedAccount, $attributes): RecurringTransaction {
            $this->lock->handle($sharedAccount->id);
            $this->activePot->handle($sharedAccount->id);

            return $creator->recurringTransactions()->create([...$attributes, 'paid_from_pot' => true])->load('category');
        });
    }

    /**
     * @return array<model-property<RecurringTransaction>, mixed>
     */
    private function attributes(
        SharedAccount $sharedAccount,
        TransactionType $type,
        Money $amount,
        string $description,
        int $categoryId,
        RecurrenceInterval $interval,
        CarbonImmutable $startOn,
        string $endOn,
        Split $split,
    ): array {
        return [
            'shared_account_id' => $sharedAccount->id,
            ...RecurringTransaction::splitAttributes($split),
            'type' => $type,
            'amount_cents' => $amount->cents(),
            'description' => $description === '' ? null : $description,
            'category_id' => $categoryId,
            'interval' => $interval,
            'start_on' => $startOn,
            'end_on' => $endOn === '' ? null : CarbonImmutable::parse($endOn),
        ];
    }
}
