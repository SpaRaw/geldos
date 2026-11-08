<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionLimits;
use App\Domain\Ledger\TransactionType;
use App\Http\Requests\Api\V1\SharedAccounts\SharedTransactionRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final readonly class RecurringTransactionRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function forCreate(Exists $ownActiveAccount): array
    {
        return [
            'account_id' => [
                'bail',
                'required',
                'integer:strict',
                $ownActiveAccount,
            ],
            ...self::schedule(),
        ];
    }

    /**
     * A shared rule targets the shared account from the route and names who pays and how the amount is split.
     *
     * @return array<string, list<mixed>>
     */
    public static function forCreateShared(int $sharedAccountId, mixed $splitMode): array
    {
        return [
            ...self::schedule(),
            ...SharedTransactionRules::payerAndSplit($sharedAccountId, $splitMode),
            ...SharedTransactionRules::payerOrPot($sharedAccountId),
            'split' => ['required', 'array'],
        ];
    }

    /**
     * Same constraints, but every field is optional. The `end_on` ordering is checked against the stored rule.
     *
     * @return array<string, list<mixed>>
     */
    public static function forUpdateShared(int $sharedAccountId, mixed $splitMode): array
    {
        $rules = array_map(
            static fn(array $rules): array => ['sometimes', ...$rules],
            self::schedule(),
        );
        $rules['end_on'] = ['bail', 'sometimes', 'nullable', 'string', 'date_format:Y-m-d'];

        return [
            ...$rules,
            ...SharedTransactionRules::payerAndSplit($sharedAccountId, $splitMode),
            'split' => ['sometimes', 'array', 'min:1'],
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

    /**
     * @return array<string, list<mixed>>
     */
    private static function schedule(): array
    {
        $max = TransactionLimits::AMOUNT_MAX_CENTS;

        return [
            'type' => ['bail', 'required', 'string', Rule::in(TransactionType::directlyBookable())],
            'amount_cents' => ['bail', 'required', 'integer:strict', "between:1,{$max}"],
            'description' => ['nullable', 'string', 'max:' . TransactionLimits::DESCRIPTION_MAX_LENGTH],
            'category_id' => ['bail', 'required', 'integer:strict', Rule::exists('categories', 'id')],
            'interval' => ['bail', 'required', 'string', Rule::enum(RecurrenceInterval::class)],
            'start_on' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'end_on' => ['bail', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:start_on'],
        ];
    }
}
