<?php

declare(strict_types=1);

namespace App\Actions\SharedAccounts;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;

/**
 * Which part of the open book a closing takes (ABS-01, GEM-08): all of it, or the rows created before an instant.
 * Applies to a query on `shared_transactions`.
 */
final readonly class BookWindow
{
    /**
     * @param Closure(Builder): Builder $restrict
     */
    private function __construct(private Closure $restrict) {}

    public static function wholeOpenBook(): self
    {
        return new self(static fn(Builder $query): Builder => $query);
    }

    public static function createdBefore(CarbonImmutable $instant): self
    {
        return new self(static fn(Builder $query): Builder => $query->where('shared_transactions.created_at', '<', $instant));
    }

    public function apply(Builder $query): Builder
    {
        return ($this->restrict)($query);
    }
}
