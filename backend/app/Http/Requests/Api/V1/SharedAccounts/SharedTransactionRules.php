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
            ...self::payerSplitAndPot($sharedAccountId, $splitMode),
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
            ...self::payerSplitAndPot($sharedAccountId, $splitMode),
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

    /**
     * @return array<string, list<mixed>>
     */
    public static function payerOrPot(int $sharedAccountId, bool $payerMayBeOpen = false): array
    {
        return [
            'paid_by' => ['sometimes', ...($payerMayBeOpen ? ['nullable'] : []), 'bail', 'prohibited_if_accepted:paid_from_pot', 'integer:strict', self::member($sharedAccountId)],
            'paid_from_pot' => ['sometimes', 'bail', 'boolean:strict'],
        ];
    }

    /**
     * GEM-17: an entry is paid by the pot or by a member, never by both.
     *
     * @return array<string, list<mixed>>
     */
    private static function payerSplitAndPot(int $sharedAccountId, mixed $splitMode): array
    {
        return [
            ...self::payerAndSplit($sharedAccountId, $splitMode, payerMayBeOpen: true),
            ...self::payerOrPot($sharedAccountId, payerMayBeOpen: true),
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
