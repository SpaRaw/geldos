<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\TriggerSettlementAction;
use App\Domain\SharedAccounts\Exceptions\NothingToSettle;
use App\Domain\SharedAccounts\Exceptions\OpenEntriesBlockSettlement;
use App\Domain\SharedAccounts\Exceptions\OpenSettlementPayments;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Http\Resources\Api\V1\SharedAccounts\SettlementPaymentResource;
use App\Models\SharedAccount;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class TriggerSettlementController
{
    public function __construct(private TriggerSettlementAction $triggerSettlement) {}

    /**
     * @throws NothingToSettle
     * @throws OpenEntriesBlockSettlement
     * @throws OpenSettlementPayments
     * @throws UnbalancedLedger
     */
    public function __invoke(Request $request, SharedAccount $sharedAccount): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return SettlementPaymentResource::collection($this->triggerSettlement->handle($sharedAccount, $user))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
