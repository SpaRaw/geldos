<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounts;

use App\Actions\Accounts\CreateAccountAction;
use App\Domain\Shared\Money;
use App\Http\Requests\Api\V1\Accounts\CreateAccountRequest;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateAccountController
{
    public function __construct(private CreateAccountAction $createAccount) {}

    public function __invoke(CreateAccountRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $account = $this->createAccount->handle(
            user: $user,
            name: $request->string('name')->toString(),
            openingBalance: Money::ofCents($request->integer('opening_balance_cents')),
        );

        return new AccountResource($account)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
