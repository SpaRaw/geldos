<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\VerifyEmailAction;
use App\Http\Requests\Api\V1\Identity\VerifyEmailRequest;
use Illuminate\Container\Attributes\Config;
use Illuminate\Http\RedirectResponse;

/**
 * Target of the signed mail link on the API host. Redirects to the SPA (FRONTEND_URL), which shows the result.
 */
final readonly class VerifyEmailController
{
    public function __construct(
        private VerifyEmailAction $verifyEmail,
        #[Config('app.frontend_url')]
        private string $frontendUrl,
    ) {}

    public function __invoke(VerifyEmailRequest $request): RedirectResponse
    {
        $this->verifyEmail->handle($request->subject());

        return new RedirectResponse(mb_rtrim($this->frontendUrl, '/') . '/?verified=1');
    }
}
