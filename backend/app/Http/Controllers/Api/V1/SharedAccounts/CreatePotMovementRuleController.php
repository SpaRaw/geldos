<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreatePotMovementRuleAction;
use App\Actions\SharedAccounts\TargetAccountResolver;
use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Shared\Money;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Http\Requests\Api\V1\SharedAccounts\CreatePotMovementRuleRequest;
use App\Http\Resources\Api\V1\Ledger\RecurringTransactionResource;
use App\Models\SharedAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreatePotMovementRuleController
{
    public function __construct(
        private CreatePotMovementRuleAction $createRule,
        private TargetAccountResolver $targetAccount,
    ) {}

    /**
     * @throws PotNotActive
     */
    public function __invoke(CreatePotMovementRuleRequest $request, SharedAccount $sharedAccount, #[CurrentUser] User $user): JsonResponse
    {
        $rule = $this->createRule->handle(
            $user,
            $sharedAccount,
            PotMovementKind::from($request->string('kind')->toString()),
            Money::ofCents($request->integer('amount_cents')),
            $request->string('description')->toString(),
            RecurrenceInterval::from($request->string('interval')->toString()),
            CarbonImmutable::parse($request->string('start_on')->toString()),
            $request->string('end_on')->toString(),
            $request->has('account_id')
                ? $user->accounts()->findOrFail($request->integer('account_id'))
                : $this->targetAccount->handle($user, $sharedAccount),
        );

        return new RecurringTransactionResource($rule)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
