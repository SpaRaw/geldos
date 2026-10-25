<?php

declare(strict_types=1);

namespace App\Actions\Ledger;

use App\Domain\Ledger\CategoryLimits;
use App\Domain\Ledger\CategoryName;
use App\Domain\Ledger\Exceptions\InvalidCategoryName;
use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

final readonly class SearchCategoriesAction
{
    /**
     * "!" is the escape character because SQLite, unlike MySQL, has no default one.
     */
    private const string LIKE = "name_normalized like ? escape '!'";

    /**
     * Autocomplete: names that start with the term come before names that merely contain it, then by name.
     * An empty term lists the first names alphabetically. At most CategoryLimits::SEARCH_RESULT_LIMIT results.
     *
     * @throws InvalidCategoryName
     *
     * @return Collection<int, Category>
     */
    public function handle(string $term): Collection
    {
        $normalized = CategoryName::normalize($term);
        $query = Category::query();

        if ($normalized !== '') {
            $escaped = $this->escapeLike($normalized);

            $query->whereRaw(self::LIKE, ["%{$escaped}%"])
                ->orderByRaw('case when ' . self::LIKE . ' then 0 else 1 end', ["{$escaped}%"]);
        }

        return $query->orderBy('name')
            ->orderBy('id')
            ->limit(CategoryLimits::SEARCH_RESULT_LIMIT)
            ->get();
    }

    private function escapeLike(string $value): string
    {
        return strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }
}
