<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\DisableTwoFactorAction;
use App\Http\Requests\Api\V1\Identity\ConfirmPasswordRequest;
use App\Models\User;
use Illuminate\Http\Response;

final readonly class DisableTwoFactorController
{
    public function __construct(private DisableTwoFactorAction $disable) {}

    public function __invoke(ConfirmPasswordRequest $request): Response
    {
        $user = $request->user();
        assert($user instanceof User);

        $this->disable->handle($user);

        return response()->noContent();
    }
}
