<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class MarkAllNotificationsReadAction
{
    public function handle(User $user): void
    {
        $user->unreadNotifications()->update(['read_at' => CarbonImmutable::now()]);
    }
}
