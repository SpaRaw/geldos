<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\Split;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class CreateOpenSharedTransactionAction
{
    public function __construct(private PersistSharedTransaction $persist) {}

    /**
     * GEM-10: books an expense whose payer is open. It counts nowhere until a member claims it.
     * Participants must be members of the account; the caller validates that.
     *
     * @throws BookClosed
     * @throws InvalidSplit
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function handle(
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

        return $this->persist->handle(
            $this->persist->draft($sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split),
            $creator,
            $sharedAccount,
            $split,
            ResolvedCard::none(),
        );
    }
}
