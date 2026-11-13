<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Domain\Ledger\RecurrenceInterval;
use App\Domain\Ledger\TransactionLimits;
use App\Domain\Ledger\TransactionType;
use App\Domain\SharedAccounts\PotMovementKind;
use App\Http\Requests\Api\V1\SharedAccounts\SharedTransactionRules;
use App\Models\Account;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final readonly class RecurringTransactionRules
{
    /**
     * The account id for the card check: only an own active account. Any other id yields 0, so the
     * card_digits error cannot reveal which digits a foreign account holds.
     */
    public static function ownActiveAccountId(Request $request, mixed $accountId): int
    {
        if (! is_int($accountId)) {
            return 0;
        }

        return Account::query()->where('user_id', $request->user()?->id)->whereNull('archived_at')->whereKey($accountId)->value('id') === null ? 0 : $accountId;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function forCreate(Exists $ownActiveAccount, int $accountId = 0): array
    {
        return [
            'account_id' => [
                'bail',
                'required',
                'integer:strict',
                $ownActiveAccount,
            ],
            ...self::schedule(),
            ...TransactionRules::paymentMethod($accountId),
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
     * GEM-18: a rule that books contributions or payouts has no type of its own, no category and no split.
     *
     * @return array<string, list<mixed>>
     */
    public static function forCreatePotMovement(Exists $ownActiveAccount): array
    {
        return [
            'kind' => ['bail', 'required', 'string', Rule::enum(PotMovementKind::class)],
            ...self::potMovementSchedule(),
            'account_id' => ['bail', 'sometimes', 'integer:strict', $ownActiveAccount],
        ];
    }

    /**
     * Same constraints, every field optional. The kind stays fixed. The `end_on` ordering is checked against the stored rule.
     *
     * @return array<string, list<mixed>>
     */
    public static function forUpdatePotMovement(Exists $ownActiveAccount): array
    {
        $rules = array_map(
            static fn(array $rules): array => ['sometimes', ...$rules],
            self::potMovementSchedule(),
        );
        $rules['end_on'] = ['bail', 'sometimes', 'nullable', 'string', 'date_format:Y-m-d'];
        $rules['account_id'] = ['bail', 'sometimes', 'integer:strict', $ownActiveAccount];

        return $rules;
    }

    /**
     * Same constraints, but every field is optional. The `end_on` ordering is checked against the stored rule.
     *
     * @return array<string, list<mixed>>
     */
    public static function forUpdate(Exists $ownActiveAccount, int $accountId = 0): array
    {
        $rules = array_map(
            static fn(array $rules): array => ['sometimes', ...$rules],
            array_diff_key(self::forCreate($ownActiveAccount, $accountId), ['card_digits' => true]),
        );
        $rules['card_digits'] = TransactionRules::cardDigitsRules($accountId);
        $rules['end_on'] = ['bail', 'sometimes', 'nullable', 'string', 'date_format:Y-m-d'];

        return $rules;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function potMovementSchedule(): array
    {
        return array_diff_key(self::schedule(), ['type' => true, 'category_id' => true]);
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
