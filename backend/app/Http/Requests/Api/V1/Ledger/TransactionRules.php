<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Domain\Ledger\TransactionLimits;
use App\Domain\Ledger\TransactionType;
use Illuminate\Validation\Rule;

final readonly class TransactionRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function forCreate(): array
    {
        $max = TransactionLimits::AMOUNT_MAX_CENTS;

        return [
            'type' => ['bail', 'required', 'string', Rule::in(TransactionType::directlyBookable())],
            'amount_cents' => ['bail', 'required', 'integer:strict', "between:1,{$max}"],
            'booked_on' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:' . TransactionLimits::DESCRIPTION_MAX_LENGTH],
            'category_id' => ['bail', 'required', 'integer:strict', Rule::exists('categories', 'id')],
        ];
    }

    /**
     * Same constraints, but every field is optional. A transfer keeps its type and has no category.
     *
     * @return array<string, list<mixed>>
     */
    public static function forUpdate(bool $isTransfer = false): array
    {
        $rules = array_map(
            static fn(array $rules): array => ['sometimes', ...$rules],
            self::forCreate(),
        );

        if ($isTransfer) {
            $rules['type'] = ['prohibited'];
            $rules['category_id'] = ['prohibited'];
        }

        return $rules;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function forTransfer(): array
    {
        $max = TransactionLimits::AMOUNT_MAX_CENTS;

        return [
            'from_account_id' => ['bail', 'required', 'integer:strict'],
            'to_account_id' => ['bail', 'required', 'integer:strict', 'different:from_account_id'],
            'amount_cents' => ['bail', 'required', 'integer:strict', "between:1,{$max}"],
            'booked_on' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:' . TransactionLimits::DESCRIPTION_MAX_LENGTH],
        ];
    }
}
