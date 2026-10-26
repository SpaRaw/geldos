<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SharedAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SharedAccount>
 */
final class SharedAccountFactory extends Factory
{
    /**
     * @return array<model-property<SharedAccount>, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
        ];
    }
}
