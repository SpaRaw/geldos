<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateOpenSharedTransactionAction;
use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Actions\SharedAccounts\CreateSharedTransactionOnAccountAction;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\BookClosed;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\Exceptions\SplitSumMismatch;
use App\Http\Requests\Api\V1\SharedAccounts\CreateSharedTransactionRequest;
use App\Http\Requests\Api\V1\SharedAccounts\SharedPaymentRules;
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
    public function __construct(
        private CreateSharedTransactionAction $createSharedTransaction,
        private CreateSharedTransactionOnAccountAction $createOnAccount,
        private CreateOpenSharedTransactionAction $createOpen,
    ) {}

    /**
     * @throws BookClosed
     * @throws CardUnavailable
     * @throws InvalidSplit
     * @throws OpenPayerNeedsExpense
     * @throws PotNotActive
     * @throws SplitSumMismatch
     */
    public function __invoke(CreateSharedTransactionRequest $request, SharedAccount $sharedAccount, #[CurrentUser] User $user): JsonResponse
    {
        $type = TransactionType::from($request->string('type')->toString());
        $amount = Money::ofCents($request->integer('amount_cents'));
        $bookedOn = CarbonImmutable::parse($request->string('booked_on')->toString());
        $description = $request->string('description')->toString();
        $categoryId = $request->integer('category_id');
        $split = SplitInput::from($request);
        $payment = SharedPaymentRules::from($request);

        $sharedTransaction = match (true) {
            $request->has('mirror_account_id') => $this->createOnAccount->handle(
                $user,
                $sharedAccount,
                $type,
                $amount,
                $bookedOn,
                $description,
                $categoryId,
                $split,
                $user->accounts()->findOrFail($request->integer('mirror_account_id')),
            ),
            $request->has('paid_by') && $request->input('paid_by') === null && ! $payment->method->paidByShared() => $this->createOpen->handle($user, $sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split),
            default => $this->createSharedTransaction->handle(
                $user,
                $sharedAccount,
                $request->integer('paid_by', $user->id),
                $type,
                $amount,
                $bookedOn,
                $description,
                $categoryId,
                $split,
                $payment,
            ),
        };

        return new SharedTransactionResource($sharedTransaction)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
