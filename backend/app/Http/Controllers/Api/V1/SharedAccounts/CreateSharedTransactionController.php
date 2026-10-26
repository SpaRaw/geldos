<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Http\Requests\Api\V1\SharedAccounts\CreateSharedTransactionRequest;
use App\Http\Requests\Api\V1\SharedAccounts\SplitInput;
use App\Http\Resources\Api\V1\SharedAccounts\SharedTransactionResource;
use App\Models\SharedAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateSharedTransactionController
{
    public function __construct(private CreateSharedTransactionAction $createSharedTransaction) {}

    /**
     * @throws InvalidSplit
     * @throws SplitSumMismatch
     */
    public function __invoke(CreateSharedTransactionRequest $request, SharedAccount $sharedAccount, #[CurrentUser] User $user): JsonResponse
    {
        $sharedTransaction = $this->createSharedTransaction->handle(
            creator: $user,
            sharedAccount: $sharedAccount,
            paidBy: $request->integer('paid_by', $user->id),
            type: TransactionType::from($request->string('type')->toString()),
            amount: Money::ofCents($request->integer('amount_cents')),
            bookedOn: CarbonImmutable::parse($request->string('booked_on')->toString()),
            description: $request->string('description')->toString(),
            categoryId: $request->integer('category_id'),
            split: SplitInput::from($request),
        );

        return new SharedTransactionResource($sharedTransaction)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
