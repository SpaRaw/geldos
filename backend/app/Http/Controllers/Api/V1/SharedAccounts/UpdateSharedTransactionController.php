<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\UpdateSharedTransactionAction;
use App\Domain\SharedAccounts\Exceptions\ClaimedPayerIsFixed;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Http\Requests\Api\V1\SharedAccounts\SplitInput;
use App\Http\Requests\Api\V1\SharedAccounts\UpdateSharedTransactionRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\SharedAccount;
use App\Models\SharedTransaction;

final readonly class UpdateSharedTransactionController
{
    public function __construct(private UpdateSharedTransactionAction $updateSharedTransaction) {}

    /**
     * @throws ClaimedPayerIsFixed
     * @throws InvalidSplit
     * @throws OpenPayerNeedsExpense
     * @throws SplitSumMismatch
     */
    public function __invoke(UpdateSharedTransactionRequest $request, SharedAccount $sharedAccount, SharedTransaction $transaction): SharedTransactionResource
    {
        $changes = $request->validated();
        unset($changes['split']);

        return new SharedTransactionResource(
            $request->has('split')
                ? $this->updateSharedTransaction->handleWithSplit($transaction, $changes, SplitInput::from($request))
                : $this->updateSharedTransaction->handle($transaction, $changes),
        );
    }
}
