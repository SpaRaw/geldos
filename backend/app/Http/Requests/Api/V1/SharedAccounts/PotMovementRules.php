<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Domain\Ledger\TransactionLimits;
use App\Domain\SharedAccounts\PotMovementKind;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final readonly class PotMovementRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function forCreate(Exists $ownActiveAccount): array
    {
        return [
            'kind' => ['bail', 'required', 'string', Rule::enum(PotMovementKind::class)],
            ...self::values($ownActiveAccount),
        ];
    }

    /**
     * Same constraints, every field optional. The kind stays fixed after booking.
     *
     * @return array<string, list<mixed>>
     */
    public static function forUpdate(Exists $ownActiveAccount): array
    {
        return array_map(
            static fn(array $rules): array => ['sometimes', ...$rules],
            self::values($ownActiveAccount),
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function values(Exists $ownActiveAccount): array
    {
        $max = TransactionLimits::AMOUNT_MAX_CENTS;

        return [
            'amount_cents' => ['bail', 'required', 'integer:strict', "between:1,{$max}"],
            'booked_on' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:' . TransactionLimits::DESCRIPTION_MAX_LENGTH],
            'account_id' => [
                'bail',
                'sometimes',
                'integer:strict',
                $ownActiveAccount,
            ],
        ];
    }
}
