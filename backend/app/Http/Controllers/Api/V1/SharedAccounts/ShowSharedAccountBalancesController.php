<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ComputeSharedAccountBalancesAction;
use App\Domain\SharedAccounts\Exceptions\UnbalancedLedger;
use App\Http\Resources\Api\V1\SharedAccounts\SharedAccountBalancesResource;
use App\Models\SharedAccount;

final readonly class ShowSharedAccountBalancesController
{
    public function __construct(private ComputeSharedAccountBalancesAction $computeBalances) {}

    /**
     * @throws UnbalancedLedger
     */
    public function __invoke(SharedAccount $sharedAccount): SharedAccountBalancesResource
    {
        return new SharedAccountBalancesResource($this->computeBalances->handle($sharedAccount));
    }
}
