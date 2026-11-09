<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateSharedTransactionAction;
use App\Domain\Ledger\TransactionType;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\InvalidSplit;
use App\Domain\SharedAccounts\Exceptions\OpenPayerNeedsExpense;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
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

        $sharedTransaction = match (true) {
            $request->boolean('paid_from_pot') => $this->createSharedTransaction->handleFromPot($user, $sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split),
            $request->has('mirror_account_id') => $this->createSharedTransaction->handleOnAccount(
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
            $request->has('paid_by') && $request->input('paid_by') === null => $this->createSharedTransaction->handleOpen($user, $sharedAccount, $type, $amount, $bookedOn, $description, $categoryId, $split),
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
            ),
        };

        return new SharedTransactionResource($sharedTransaction)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
