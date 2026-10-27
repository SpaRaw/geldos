<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\SharedAccounts;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * A member of a shared account. The target account is private to its owner.
 *
 * @property User $resource
 */
final class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'username' => $this->resource->username,
            'target_account_id' => $this->when(
                $request->user()?->is($this->resource) === true,
                fn(): mixed => $this->resource->pivot?->target_account_id,
            ),
        ];
    }
}
