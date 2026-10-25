<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Ledger;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property Category $resource
 */
final class CategoryResource extends JsonResource
{
    /**
     * @return array{id: int, name: string}
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => $this->resource->name,
        ];
    }
}
