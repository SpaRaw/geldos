<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\TransferBetweenAccountsAction;
use App\Domain\Ledger\Exceptions\AccountIsArchived;
use App\Domain\Shared\Money;
use App\Http\Requests\Api\V1\Ledger\CreateTransferRequest;
use App\Http\Resources\Api\V1\Ledger\TransactionResource;
use App\Models\Account;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateTransferController
{
    public function __construct(private TransferBetweenAccountsAction $transfer) {}

    /**
     * @throws AccountIsArchived
     */
    public function __invoke(CreateTransferRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $transfer = $this->transfer->handle(
            creator: $user,
            from: Account::query()->findOrFail($request->integer('from_account_id')),
            to: Account::query()->findOrFail($request->integer('to_account_id')),
            amount: Money::ofCents($request->integer('amount_cents')),
            bookedOn: CarbonImmutable::parse($request->string('booked_on')->toString()),
            description: $request->string('description')->toString(),
        );

        return new TransactionResource($transfer)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
