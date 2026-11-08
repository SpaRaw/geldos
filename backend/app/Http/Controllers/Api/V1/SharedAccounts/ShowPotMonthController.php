<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ShowPotMonthAction;
use App\Http\Requests\Api\V1\SharedAccounts\ShowPotMonthRequest;
use App\Models\SharedAccount;
use Illuminate\Http\JsonResponse;

final readonly class ShowPotMonthController
{
    public function __construct(private ShowPotMonthAction $showPotMonth) {}

    public function __invoke(ShowPotMonthRequest $request, SharedAccount $sharedAccount): JsonResponse
    {
        return new JsonResponse(['data' => [
            'month' => $request->month()->format('Y-m'),
            'members' => $this->showPotMonth->handle($sharedAccount, $request->month()),
        ]]);
    }
}
