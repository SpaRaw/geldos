<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Dashboard;

use App\Domain\Dashboard\CategoryStats;
use App\Domain\Dashboard\CategoryTotal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Override;

/**
 * @property CategoryStats $resource
 */
final class CategoryStatsResource extends JsonResource
{
    /**
     * @return array{
     *     income: list<array{category: array{id: int, name: string}, cents: int}>,
     *     expense: list<array{category: array{id: int, name: string}, cents: int}>,
     * }
     */
    #[Override]
    public function toArray(Request $request): array
    {
        return [
            'income' => array_map(self::row(...), $this->resource->income),
            'expense' => array_map(self::row(...), $this->resource->expense),
        ];
    }

    /**
     * @return array{category: array{id: int, name: string}, cents: int}
     */
    private static function row(CategoryTotal $total): array
    {
        return [
            'category' => ['id' => $total->categoryId, 'name' => $total->categoryName],
            'cents' => $total->total->cents(),
        ];
    }
}
