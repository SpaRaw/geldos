<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\InviteSharedAccountMemberAction;
use App\Http\Requests\Api\V1\SharedAccounts\InviteSharedAccountMemberRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountResource;
use App\Models\SharedAccount;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class InviteSharedAccountMemberController
{
    public function __construct(private InviteSharedAccountMemberAction $inviteMember) {}

    public function __invoke(InviteSharedAccountMemberRequest $request, SharedAccount $sharedAccount): JsonResponse
    {
        $updated = $this->inviteMember->handle($sharedAccount, $request->inviter(), $request->invitee());

        return new SharedAccountResource($updated)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
