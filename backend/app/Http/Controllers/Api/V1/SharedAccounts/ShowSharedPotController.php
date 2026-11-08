<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ShowSharedPotAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Http\Resources\Api\V1\SharedAccounts\SharedPotResource;
use App\Models\SharedAccount;

final readonly class ShowSharedPotController
{
    public function __construct(private ShowSharedPotAction $showSharedPot) {}

    /**
     * @throws MoneyOverflow
     */
    public function __invoke(SharedAccount $sharedAccount): SharedPotResource
    {
        return new SharedPotResource($this->showSharedPot->handle($sharedAccount));
    }
}
