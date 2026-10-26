<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ListSharedAccountsAction;
use App\Http\Requests\Api\V1\SharedAccounts\ListSharedAccountsRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListSharedAccountsController
{
    public function __construct(private ListSharedAccountsAction $listSharedAccounts) {}

    public function __invoke(ListSharedAccountsRequest $request, #[CurrentUser] User $user): AnonymousResourceCollection
    {
        $sharedAccounts = $this->listSharedAccounts->handle(
            $user,
            $request->integer('per_page', ListSharedAccountsRequest::DEFAULT_PER_PAGE),
        );

        return SharedAccountResource::collection($sharedAccounts->withQueryString());
    }
}
