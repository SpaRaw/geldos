<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\EnableEmailTwoFactorAction;
use App\Domain\Identity\Exceptions\EmailNotVerified;
use App\Domain\Identity\Exceptions\TwoFactorAlreadyEnabled;
use App\Http\Requests\Api\V1\Identity\ConfirmPasswordRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Response;

final readonly class EnableEmailTwoFactorController
{
    public function __construct(private EnableEmailTwoFactorAction $enable) {}

    /**
     * @throws TwoFactorAlreadyEnabled
     * @throws EmailNotVerified
     */
    public function __invoke(#[CurrentUser] User $user, ConfirmPasswordRequest $request): Response
    {
        $this->enable->handle($user);

        return response()->noContent();
    }
}
