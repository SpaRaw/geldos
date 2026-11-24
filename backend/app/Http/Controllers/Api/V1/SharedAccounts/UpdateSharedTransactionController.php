<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Actions\SharedAccounts\UpdateSharedTransactionWithSplitAction;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Http\Requests\Api\V1\SharedAccounts\SplitInput;
use App\Http\Requests\Api\V1\SharedAccounts\UpdateSharedTransactionRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class UpdateSharedTransactionController
{
    public function __construct(
        private UpdateSharedTransactionAction $updateSharedTransaction,
        private UpdateSharedTransactionWithSplitAction $updateWithSplit,
    ) {}

    /**
     * @throws BookClosed
     * @throws CardUnavailable
     * @throws ClaimedPayerIsFixed
     * @throws InvalidSplit
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function __invoke(UpdateSharedTransactionRequest $request, SharedAccount $sharedAccount, SharedTransaction $transaction, #[CurrentUser] User $user): SharedTransactionResource
    {
        $changes = $request->validated();
        unset($changes['split']);

        return new SharedTransactionResource(
            $request->has('split')
                ? $this->updateWithSplit->handle($user, $transaction, $changes, SplitInput::from($request))
                : $this->updateSharedTransaction->handle($user, $transaction, $changes),
        );
    }
}
