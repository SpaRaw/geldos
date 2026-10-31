<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Actions\Dashboard\GetCategoryStatsAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Http\Requests\Api\V1\Dashboard\ShowCategoryStatsRequest;
use App\Http\Resources\Api\V1\Dashboard\CategoryStatsResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class ShowCategoryStatsController
{
    public function __construct(private GetCategoryStatsAction $getCategoryStats) {}

    /**
     * @throws MoneyOverflow
     */
    public function __invoke(ShowCategoryStatsRequest $request, #[CurrentUser] User $user): CategoryStatsResource
    {
        return new CategoryStatsResource($this->getCategoryStats->handle($user, $request->from(), $request->to()));
    }
}
