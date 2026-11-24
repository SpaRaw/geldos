<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\Split;
use App\Models\Account;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\DatabaseManager;

final readonly class CreateSharedTransactionOnAccountAction
{
    public function __construct(
        private DatabaseManager $database,
        private CreateSharedTransactionAction $create,
        private MirrorSharedTransactionAction $mirror,
    ) {}

    /**
     * OCR-07, VER-05: books my own payment and puts its mirror on the account of the scanned card, not on my target
     * account. The account is mine and active, and participants are members; the caller validates that.
     *
     * @throws InvalidSplit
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
        Account $mirrorAccount,
    ): SharedTransaction {
        return $this->database->transaction(function () use ($creator, $sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split, $mirrorAccount): SharedTransaction {
            $created = $this->create->handle($creator, $sharedAccount, $creator->id, $type, $amount, $bookedOn, $description, $categoryId, $split, SharedPayment::cash());
            $this->mirror->moveTo($created, $mirrorAccount);

            return $created;
        });
    }
}
