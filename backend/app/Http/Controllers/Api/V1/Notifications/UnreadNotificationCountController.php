<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Actions\Notifications\CountUnreadNotificationsAction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final readonly class UnreadNotificationCountController
{
    public function __construct(private CountUnreadNotificationsAction $countUnread) {}

    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse(['count' => $this->countUnread->handle($user)]);
    }
}
