<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Identity;

use App\Actions\Identity\UpdateSettingsAction;
use App\Http\Requests\Api\V1\Identity\UpdateSettingsRequest;
use App\Http\Resources\Api\V1\Identity\SettingsResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;

final readonly class SettingsController
{
    public function show(#[CurrentUser] User $user): SettingsResource
    {
        return new SettingsResource($user);
    }

    public function update(
        UpdateSettingsRequest $request,
        #[CurrentUser]
        User $user,
        UpdateSettingsAction $updateSettings,
    ): SettingsResource {
        return new SettingsResource($updateSettings->handle($user, $request->changes()));
    }
}
