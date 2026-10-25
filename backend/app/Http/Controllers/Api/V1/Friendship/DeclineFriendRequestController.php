<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Friendship;

use App\Actions\Friendship\DeclineFriendRequestAction;
use App\Models\Friendship;
use Illuminate\Http\Response;

final readonly class DeclineFriendRequestController
{
    public function __construct(private DeclineFriendRequestAction $declineFriendRequest) {}

    public function __invoke(Friendship $friendship): Response
    {
        $this->declineFriendRequest->handle($friendship);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
