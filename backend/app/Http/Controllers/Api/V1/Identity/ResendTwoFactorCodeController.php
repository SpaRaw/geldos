<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\ResendTwoFactorCodeAction;
use App\Domain\Identity\Exceptions\NoPendingTwoFactorLogin;
use App\Domain\Identity\Exceptions\TooManyTwoFactorAttempts;
use Illuminate\Http\Response;

final readonly class ResendTwoFactorCodeController
{
    public function __construct(private ResendTwoFactorCodeAction $resend) {}

    /**
     * @throws NoPendingTwoFactorLogin
     * @throws TooManyTwoFactorAttempts
     */
    public function __invoke(): Response
    {
        $this->resend->handle();

        return response()->noContent();
    }
}
