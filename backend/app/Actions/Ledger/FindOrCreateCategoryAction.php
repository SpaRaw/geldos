<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\CategoryName;
use App\Domain\Ledger\Exceptions\InvalidCategoryName;
use App\Models\Category;
use Illuminate\Database\UniqueConstraintViolationException;

final readonly class FindOrCreateCategoryAction
{
    /**
     * Returns the category whose normalized name matches, or creates it with the name as first entered.
     * The result tells a new category apart via `wasRecentlyCreated`.
     *
     * @throws InvalidCategoryName
     */
    public function handle(string $name): Category
    {
        $normalized = CategoryName::normalize($name);

        $existing = Category::query()->where('name_normalized', $normalized)->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return Category::query()->create([
                'name' => CategoryName::display($name),
                'name_normalized' => $normalized,
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request created the same category between the lookup and the insert.
            return Category::query()->where('name_normalized', $normalized)->sole();
        }
    }
}
