<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Actions\Notifications\ListNotificationsAction;
use App\Http\Requests\Api\V1\Notifications\ListNotificationsRequest;
use App\Http\Resources\Api\V1\Notifications\NotificationResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final readonly class ListNotificationsController
{
    public function __construct(private ListNotificationsAction $listNotifications) {}

    public function __invoke(ListNotificationsRequest $request, #[CurrentUser] User $user): AnonymousResourceCollection
    {
        return NotificationResource::collection($this->listNotifications->handle($user));
    }
}
