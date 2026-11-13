<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\BookTransactionAction;
use App\Domain\Ledger\Exceptions\AccountIsArchived;
use App\Domain\Ledger\PaymentMethod;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Http\Requests\Api\V1\Ledger\CreateTransactionRequest;
use App\Http\Resources\Api\V1\Ledger\TransactionResource;
use App\Models\Account;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateTransactionController
{
    public function __construct(private BookTransactionAction $bookTransaction) {}

    /**
     * @throws AccountIsArchived
     */
    public function __invoke(CreateTransactionRequest $request, Account $account, #[CurrentUser] User $user): JsonResponse
    {
        $transaction = $this->bookTransaction->handle(
            creator: $user,
            account: $account,
            type: TransactionType::from($request->string('type')->toString()),
            amount: Money::ofCents($request->integer('amount_cents')),
            bookedOn: CarbonImmutable::parse($request->string('booked_on')->toString()),
            description: $request->string('description')->toString(),
            categoryId: $request->integer('category_id'),
            paymentMethod: PaymentMethod::orCash($request->string('payment_method')->toString()),
            cardDigits: $request->string('card_digits')->toString(),
        );

        return new TransactionResource($transaction)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
