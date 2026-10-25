<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\ListFriendRequestsAction;
use App\Http\Requests\Api\V1\Friendship\ListFriendRequestsRequest;
use App\Http\Resources\Api\V1\Friendship\FriendRequestResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListFriendRequestsController
{
    public function __construct(private ListFriendRequestsAction $listFriendRequests) {}

    public function __invoke(ListFriendRequestsRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $requests = $this->listFriendRequests->handle(
            $user,
            $request->integer('per_page', ListFriendRequestsRequest::DEFAULT_PER_PAGE),
        );

        $incoming = $requests['incoming']->withQueryString();
        $outgoing = $requests['outgoing']->withQueryString();

        return new JsonResponse([
            'data' => [
                'incoming' => FriendRequestResource::collection($incoming->items()),
                'outgoing' => FriendRequestResource::collection($outgoing->items()),
            ],
            'links' => [
                'incoming' => $this->links($incoming),
                'outgoing' => $this->links($outgoing),
            ],
            'meta' => [
                'incoming' => $this->meta($requests['incoming']),
                'outgoing' => $this->meta($requests['outgoing']),
            ],
        ]);
    }

    /**
     * @template TItem
     *
     * @param LengthAwarePaginator<int, TItem> $page
     *
     * @return array{first: string, last: string, prev: string|null, next: string|null}
     */
    private function links(LengthAwarePaginator $page): array
    {
        return [
            'first' => $page->url(1),
            'last' => $page->url($page->lastPage()),
            'prev' => $page->previousPageUrl(),
            'next' => $page->nextPageUrl(),
        ];
    }

    /**
     * @template TItem
     *
     * @param LengthAwarePaginator<int, TItem> $page
     *
     * @return array{current_page: int, last_page: int, per_page: int, total: int}
     */
    private function meta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }
}
