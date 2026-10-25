<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Ledger\CategoryName;
use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * @extends Factory<Category>
 */
final class CategoryFactory extends Factory
{
    /**
     * @return array<model-property<Category>, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
        ];
    }

    /**
     * Derives the normalized key from the final name, so `createOne(['name' => 'Miete'])` stays consistent.
     */
    #[Override]
    public function configure(): static
    {
        return $this->afterMaking(static function (Category $category): void {
            $category->name_normalized = CategoryName::normalize($category->name);
        });
    }
}
