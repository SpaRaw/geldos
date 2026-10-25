<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\ChallengeTwoFactorAction;
use App\Domain\Identity\Exceptions\InvalidTotpCode;
use App\Domain\Identity\Exceptions\NoPendingTwoFactorLogin;
use App\Domain\Identity\Exceptions\TooManyTwoFactorAttempts;
use App\Http\Requests\Api\V1\Identity\TotpCodeRequest;
use Illuminate\Http\Response;

final readonly class TwoFactorChallengeController
{
    public function __construct(private ChallengeTwoFactorAction $challenge) {}

    /**
     * @throws InvalidTotpCode
     * @throws NoPendingTwoFactorLogin
     * @throws TooManyTwoFactorAttempts
     */
    public function __invoke(TotpCodeRequest $request): Response
    {
        $this->challenge->handle($request->code());

        return response()->noContent();
    }
}
