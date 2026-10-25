<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Actions\Accounts\CreateMainAccountAction;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

final readonly class RegisterUserAction
{
    public function __construct(
        private ConnectionInterface $database,
        private CreateMainAccountAction $createMainAccount,
    ) {}

    public function handle(string $username, string $email, string $password): User
    {
        $user = User::query()->create([
            'username' => $username,
            'email' => mb_strtolower($email),
            'password' => $password,
        ]);

        $user->sendEmailVerificationNotification();

        return $user;
    }
}
