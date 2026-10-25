<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Base of every in-app notification. Stores a short type key plus params, never translated text:
 * the UI translates (UI-06).
 */
abstract class InAppNotification extends Notification
{
    /**
     * Short stable key the UI maps to a message, e.g. "friend_request".
     */
    abstract public function type(): string;

    /**
     * Params the UI needs to render the message.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(object $notifiable): array;

    /**
     * @return list<string>
     */
    final public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{type: string, params: array<string, mixed>}
     */
    final public function toDatabase(object $notifiable): array
    {
        return ['type' => $this->type(), 'params' => $this->toArray($notifiable)];
    }
}
