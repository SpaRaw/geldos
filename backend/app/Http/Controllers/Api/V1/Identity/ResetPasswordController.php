<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\ResetPasswordAction;
use App\Http\Requests\Api\V1\Identity\ResetPasswordRequest;
use Illuminate\Http\Response;

final readonly class ResetPasswordController
{
    public function __construct(private ResetPasswordAction $resetPassword) {}

    public function __invoke(ResetPasswordRequest $request): Response
    {
        $this->resetPassword->handle($request->email(), $request->token(), $request->password());

        return response()->noContent();
    }
}
