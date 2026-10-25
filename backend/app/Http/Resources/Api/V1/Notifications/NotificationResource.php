<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Notifications;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;
use Override;

/**
 * @property DatabaseNotification $resource
 */
final class NotificationResource extends JsonResource
{
    /**
     * @return array{id: string, type: mixed, data: mixed, read_at: string|null, created_at: string|null}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'type' => $this->resource->data['type'] ?? null,
            'data' => $this->resource->data['params'] ?? [],
            'read_at' => $this->resource->read_at?->toJSON(),
            'created_at' => $this->resource->created_at?->toJSON(),
        ];
    }
}
