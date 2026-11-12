<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\CreateRecurringTransactionAction;
use App\Domain\Ledger\PaymentMethod;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Http\Requests\Api\V1\Ledger\CreateRecurringTransactionRequest;
use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateRecurringTransactionController
{
    public function __construct(private CreateRecurringTransactionAction $createRecurringTransaction) {}

    public function __invoke(CreateRecurringTransactionRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $rule = $this->createRecurringTransaction->handle(
            user: $user,
            accountId: $request->integer('account_id'),
            type: TransactionType::from($request->string('type')->toString()),
            amount: Money::ofCents($request->integer('amount_cents')),
            description: $request->string('description')->toString(),
            categoryId: $request->integer('category_id'),
            interval: RecurrenceInterval::from($request->string('interval')->toString()),
            startOn: CarbonImmutable::parse($request->string('start_on')->toString()),
            endOn: $request->string('end_on')->toString(),
            paymentMethod: PaymentMethod::orCash($request->string('payment_method')->toString()),
            cardDigits: $request->string('card_digits')->toString(),
        );

        return new RecurringTransactionResource($rule)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
