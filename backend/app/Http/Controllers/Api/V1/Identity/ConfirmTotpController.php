<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\ConfirmTotpAction;
use App\Domain\Identity\Exceptions\InvalidTotpCode;
use App\Http\Requests\Api\V1\Identity\TotpCodeRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

final readonly class ConfirmTotpController
{
    public function __construct(private ConfirmTotpAction $confirm) {}

    /**
     * @throws InvalidTotpCode
     */
    public function __invoke(#[CurrentUser] User $user, TotpCodeRequest $request): Response
    {
        $this->confirm->handle($user, $request->code());

        return response()->noContent();
    }
}
