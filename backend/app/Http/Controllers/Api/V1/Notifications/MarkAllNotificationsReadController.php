<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notifications;

use App\Actions\Notifications\MarkAllNotificationsReadAction;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

final readonly class MarkAllNotificationsReadController
{
    public function __construct(private MarkAllNotificationsReadAction $markAllRead) {}

    public function __invoke(#[CurrentUser] User $user): Response
    {
        $this->markAllRead->handle($user);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
