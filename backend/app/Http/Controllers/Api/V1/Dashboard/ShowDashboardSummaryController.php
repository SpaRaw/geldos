<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Actions\Dashboard\GetDashboardSummaryAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Http\Requests\Api\V1\Dashboard\ShowDashboardSummaryRequest;
use App\Http\Resources\Api\V1\Dashboard\DashboardSummaryResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class ShowDashboardSummaryController
{
    public function __construct(private GetDashboardSummaryAction $getDashboardSummary) {}

    /**
     * @throws MoneyOverflow
     */
    public function __invoke(ShowDashboardSummaryRequest $request, #[CurrentUser] User $user): DashboardSummaryResource
    {
        return new DashboardSummaryResource($this->getDashboardSummary->handle($user, $request->month()));
    }
}
