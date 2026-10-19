<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounts;

use App\Actions\Accounts\ListAccountsAction;
use App\Http\Requests\Api\V1\Accounts\ListAccountsRequest;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListAccountsController
{
    public function __construct(private ListAccountsAction $listAccounts) {}

    public function __invoke(ListAccountsRequest $request, #[CurrentUser] User $user): AnonymousResourceCollection
    {
        $accounts = $this->listAccounts->handle(
            user: $user,
            includeArchived: $request->boolean('archived'),
            perPage: $request->integer('per_page', ListAccountsRequest::DEFAULT_PER_PAGE),
        );

        return AccountResource::collection($accounts->withQueryString());
    }
}
