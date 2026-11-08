<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\DeactivateSharedPotAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\Exceptions\PotBalanceNotZero;
use App\Domain\SharedAccounts\Exceptions\PotHasRunningRules;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Models\SharedAccount;
use Illuminate\Http\Response;

final readonly class DeactivateSharedPotController
{
    public function __construct(private DeactivateSharedPotAction $deactivateSharedPot) {}

    /**
     * @throws MoneyOverflow
     * @throws PotBalanceNotZero
     * @throws PotHasRunningRules
     * @throws PotNotActive
     */
    public function __invoke(SharedAccount $sharedAccount): Response
    {
        $this->deactivateSharedPot->handle($sharedAccount);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
