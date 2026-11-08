<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Accounts;

use App\Actions\Accounts\ReplaceCardDigitsAction;
use App\Http\Requests\Api\V1\Accounts\ReplaceCardDigitsRequest;
use App\Http\Resources\Api\V1\Accounts\AccountResource;
use App\Models\Account;

final readonly class ReplaceCardDigitsController
{
    public function __construct(private ReplaceCardDigitsAction $replaceCardDigits) {}

    public function __invoke(ReplaceCardDigitsRequest $request, Account $account): AccountResource
    {
        return new AccountResource($this->replaceCardDigits->handle($account, $request->cardDigits()));
    }
}
