<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\SetTargetAccountAction;
use App\Http\Requests\Api\V1\SharedAccounts\SetTargetAccountRequest;
use App\Http\Resources\Api\V1\SharedAccounts\MemberResource;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class SetTargetAccountController
{
    public function __construct(private SetTargetAccountAction $setTargetAccount) {}

    public function __invoke(SetTargetAccountRequest $request, SharedAccount $sharedAccount, #[CurrentUser] User $user): MemberResource
    {
        $member = $request->filled('target_account_id')
            ? $this->setTargetAccount->select($user, $sharedAccount, $user->accounts()->findOrFail($request->integer('target_account_id')))
            : $this->setTargetAccount->reset($user, $sharedAccount);

        return new MemberResource($member);
    }
}
