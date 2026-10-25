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
        $user = $this->database->transaction(function () use ($username, $email, $password): User {
            $user = User::query()->create([
                'username' => $username,
                'email' => mb_strtolower($email),
                'password' => $password,
            ]);

            $this->createMainAccount->handle($user);

            return $user;
        });

        // Sent after commit, so a failed registration never mails a verification link.
        $user->sendEmailVerificationNotification();

        return $user;
    }
}
