<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\StartTotpSetupAction;
use App\Domain\Identity\Exceptions\TwoFactorAlreadyEnabled;
use App\Http\Requests\Api\V1\Identity\ConfirmPasswordRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

final readonly class StartTotpSetupController
{
    public function __construct(private StartTotpSetupAction $start) {}

    /**
     * @throws TwoFactorAlreadyEnabled
     */
    public function __invoke(ConfirmPasswordRequest $request): JsonResponse
    {
        $user = $request->user();
        assert($user instanceof User);

        $setup = $this->start->handle($user, config()->string('app.name'));

        return response()
            ->json(['secret' => $setup->secret, 'otpauth_url' => $setup->otpauthUrl])
            ->header('Cache-Control', 'no-store, private');
    }
}
