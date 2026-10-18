<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\User;

final readonly class RegisterUserAction
{
    public function handle(string $username, string $email, string $password): User
    {
        return User::query()->create([
            'username' => $username,
            'email' => mb_strtolower($email),
            'password' => $password,
        ]);
    }
}
