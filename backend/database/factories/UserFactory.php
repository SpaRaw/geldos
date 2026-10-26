<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Friendship\FriendToken;
use App\Domain\Friendship\FriendTokenHasher;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<model-property<User>, mixed>
     */
    public function definition(): array
    {
        return [
            'username' => fake()->unique()->lexify('user_????????'),
            'email' => fake()->unique()->safeEmail(),
            // Listed so a factory user carries the attribute like a user loaded from the database. Strict models
            // throw when code reads a nullable column that the model never received.
            'avatar_path' => null,
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_method' => null,
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }

    /**
     * Gives the user a friend link token, stored the way the app stores it (encrypted value plus lookup hash).
     */
    public function withFriendToken(string $token): static
    {
        return $this->state([
            'friend_token' => $token,
            'friend_token_hash' => app(FriendTokenHasher::class)->hash(new FriendToken($token)),
        ]);
    }
}
