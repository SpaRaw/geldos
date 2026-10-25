<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Notifications\DatabaseNotification;

final readonly class MarkNotificationReadAction
{
    /**
     * Marking a read notification keeps the original read time.
     *
     * @throws ModelNotFoundException<DatabaseNotification>
     */
    public function handle(User $user, string $notificationId): void
    {
        $user->notifications()->findOrFail($notificationId)->markAsRead();
    }
}
