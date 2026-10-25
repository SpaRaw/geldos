<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\VerifyEmailAction;
use App\Http\Requests\Api\V1\Identity\VerifyEmailRequest;
use Illuminate\Http\RedirectResponse;

final readonly class VerifyEmailController
{
    public function __construct(private VerifyEmailAction $verifyEmail) {}

    public function __invoke(VerifyEmailRequest $request): RedirectResponse
    {
        $this->verifyEmail->handle($request->subject());

        return new RedirectResponse('/?verified=1');
    }
}
