<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Actions\Notifications\MarkNotificationReadAction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

final readonly class MarkNotificationReadController
{
    public function __construct(private MarkNotificationReadAction $markRead) {}

    /**
     * @throws ModelNotFoundException<DatabaseNotification>
     */
    public function __invoke(string $notification, #[CurrentUser] User $user): Response
    {
        $this->markRead->handle($user, $notification);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
