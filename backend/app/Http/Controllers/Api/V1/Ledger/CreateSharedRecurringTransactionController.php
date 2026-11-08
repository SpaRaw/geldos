<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ledger;

use App\Actions\Ledger\CreateSharedRecurringTransactionAction;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Http\Requests\Api\V1\Ledger\CreateSharedRecurringTransactionRequest;
use App\Http\Requests\Api\V1\SharedAccounts\SplitInput;
use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Models\SharedAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateSharedRecurringTransactionController
{
    public function __construct(private CreateSharedRecurringTransactionAction $createSharedRecurringTransaction) {}

    /**
     * @throws InvalidSplit
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function __invoke(CreateSharedRecurringTransactionRequest $request, SharedAccount $sharedAccount, #[CurrentUser] User $user): JsonResponse
    {
        $type = TransactionType::from($request->string('type')->toString());
        $amount = Money::ofCents($request->integer('amount_cents'));
        $description = $request->string('description')->toString();
        $categoryId = $request->integer('category_id');
        $interval = RecurrenceInterval::from($request->string('interval')->toString());
        $startOn = CarbonImmutable::parse($request->string('start_on')->toString());
        $endOn = $request->string('end_on')->toString();
        $split = SplitInput::from($request);

        $rule = $request->boolean('paid_from_pot')
            ? $this->createSharedRecurringTransaction->handleFromPot($user, $sharedAccount, $type, $amount, $description, $categoryId, $interval, $startOn, $endOn, $split)
            : $this->createSharedRecurringTransaction->handle($user, $sharedAccount, $request->integer('paid_by', $user->id), $type, $amount, $description, $categoryId, $interval, $startOn, $endOn, $split);

        return new RecurringTransactionResource($rule)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
