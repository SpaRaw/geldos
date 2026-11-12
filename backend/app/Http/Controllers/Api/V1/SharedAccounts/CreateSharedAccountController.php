<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\CreateSharedAccountAction;
use App\Http\Requests\Api\V1\SharedAccounts\CreateSharedAccountRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class CreateSharedAccountController
{
    public function __construct(private CreateSharedAccountAction $createSharedAccount) {}

    public function __invoke(CreateSharedAccountRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $sharedAccount = $this->createSharedAccount->handle(
            creator: $user,
            name: $request->string('name')->toString(),
            hasBankAccount: $request->boolean('has_bank_account'),
            memberIds: $request->memberIds(),
        );

        return new SharedAccountResource($sharedAccount)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
