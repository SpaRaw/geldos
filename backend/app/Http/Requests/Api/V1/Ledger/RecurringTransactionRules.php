<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionLimits;
use App\Domain\Ledger\TransactionType;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final readonly class RecurringTransactionRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function forCreate(Exists $ownActiveAccount): array
    {
        $max = TransactionLimits::AMOUNT_MAX_CENTS;

        return [
            'account_id' => [
                'bail',
                'required',
                'integer:strict',
                $ownActiveAccount,
            ],
            'type' => ['bail', 'required', 'string', Rule::in(TransactionType::directlyBookable())],
            'amount_cents' => ['bail', 'required', 'integer:strict', "between:1,{$max}"],
            'description' => ['nullable', 'string', 'max:' . TransactionLimits::DESCRIPTION_MAX_LENGTH],
            'category_id' => ['bail', 'required', 'integer:strict', Rule::exists('categories', 'id')],
            'interval' => ['bail', 'required', 'string', Rule::enum(RecurrenceInterval::class)],
            'start_on' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'end_on' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:start_on'],
        ];
    }

    /**
     * Same constraints, but every field is optional. The `end_on` ordering is checked against the stored rule.
     *
     * @return array<string, list<mixed>>
     */
    public static function forUpdate(Exists $ownActiveAccount): array
    {
        $rules = array_map(
            static fn(array $rules): array => ['sometimes', ...$rules],
            self::forCreate($ownActiveAccount),
        );
        $rules['end_on'] = ['bail', 'sometimes', 'nullable', 'string', 'date_format:Y-m-d'];

        return $rules;
    }
}
