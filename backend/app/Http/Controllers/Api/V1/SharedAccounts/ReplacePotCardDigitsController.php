<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\ReplacePotCardDigitsAction;
use App\Domain\Shared\Exceptions\MoneyOverflow;
use App\Domain\SharedAccounts\Exceptions\PotNotActive;
use App\Http\Requests\Api\V1\SharedAccounts\ReplacePotCardDigitsRequest;
use App\Http\Resources\Api\V1\SharedAccounts\SharedPotResource;
use App\Models\SharedAccount;

final readonly class ReplacePotCardDigitsController
{
    public function __construct(private ReplacePotCardDigitsAction $replaceCardDigits) {}

    /**
     * @throws MoneyOverflow
     * @throws PotNotActive
     */
    public function __invoke(ReplacePotCardDigitsRequest $request, SharedAccount $sharedAccount): SharedPotResource
    {
        return new SharedPotResource($this->replaceCardDigits->handle($sharedAccount, $request->cardDigits()));
    }
}
