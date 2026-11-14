<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Domain\SharedAccounts\SharedAccountLimits;
use App\Domain\SharedAccounts\SplitMode;
use App\Http\Requests\Api\V1\Ledger\TransactionRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final readonly class SharedTransactionRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function forCreate(int $sharedAccountId, mixed $splitMode): array
    {
        return [
            ...TransactionRules::forCreate(),
            ...self::payerAndSplit($sharedAccountId, $splitMode, payerMayBeOpen: true),
            'split' => ['required', 'array'],
        ];
    }

    /**
     * Same constraints, every field optional. A new amount needs a new split, because the shares no longer add up.
     *
     * @return array<string, list<mixed>>
     */
    public static function forUpdate(int $sharedAccountId, mixed $splitMode): array
    {
        return [
            ...TransactionRules::forUpdate(),
            ...self::payerAndSplit($sharedAccountId, $splitMode, payerMayBeOpen: true),
            'split' => ['required_with:amount_cents', 'array', 'min:1'],
        ];
    }

    /**
     * `paid_by: null` books a one-off entry with an open payer (GEM-10); recurring rules always need a payer.
     *
     * @return array<string, list<mixed>>
     */
    public static function payerAndSplit(int $sharedAccountId, mixed $splitMode, bool $payerMayBeOpen = false): array
    {
        $member = self::member($sharedAccountId);

        return [
            'paid_by' => ['sometimes', ...($payerMayBeOpen ? ['nullable'] : []), 'bail', 'integer:strict', $member],
            'split.mode' => ['bail', 'required_with:split', Rule::enum(SplitMode::class)],
            'split.participants' => ['bail', 'required_with:split', 'array', 'min:1', 'max:' . (SharedAccountLimits::MAX_INVITEES + 1)],
            'split.participants.*.user_id' => ['bail', 'required', 'integer:strict', 'distinct', $member],
            'split.participants.*.value' => self::valueRules($splitMode),
        ];
    }

    private static function member(int $sharedAccountId): Exists
    {
        return Rule::exists('shared_account_members', 'user_id')->where('shared_account_id', $sharedAccountId);
    }

    /**
     * Absolute values are cents, percent values are a decimal with at most two digits.
     *
     * @return list<string>
     */
    private static function valueRules(mixed $splitMode): array
    {
        return match ($splitMode) {
            SplitMode::Absolute->value => ['bail', 'required', 'integer:strict', 'min:1'],
            SplitMode::Percent->value => ['bail', 'required', 'numeric', 'decimal:0,2', 'between:0.01,100'],
            default => ['nullable'],
        };
    }
}
