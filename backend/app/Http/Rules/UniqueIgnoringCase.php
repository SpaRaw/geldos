<?php

declare(strict_types=1);

namespace App\Http\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;

use function is_string;

/**
 * Unique rule that compares lowercased values on every database.
 *
 * MySQL's default collation is case-insensitive, SQLite's is not. Comparing `lower(column)` explicitly
 * gives the same answer everywhere.
 */
final readonly class UniqueIgnoringCase implements ValidationRule
{
    /**
     * @param class-string<Model> $model
     * @param literal-string $column unquoted column name, written by the developer (it is part of the SQL)
     */
    public function __construct(
        private string $model,
        private string $column,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $taken = $this->model::query()
            ->whereRaw('lower(' . $this->column . ') = ?', [mb_strtolower($value)])
            ->exists();

        if ($taken) {
            $fail('validation.unique')->translate();
        }
    }
}
