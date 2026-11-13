<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Ledger;

use App\Domain\Ledger\PaymentMethod;
use App\Domain\Ledger\TransactionLimits;
use App\Domain\Ledger\TransactionType;
use App\Http\Rules\CardDigit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
     * TRA-06: an income or expense is paid in cash, by transfer or with a card that sits on the account now.
     * Digits go with the card only. A missing or null method counts as cash.
     *
     * @return array<string, list<mixed>>
     */
    public static function paymentMethod(int $accountId): array
    {
        return [
            'payment_method' => self::methodRules(),
            'card_digits' => self::cardDigitsRules($accountId),
        ];
    }

    /**
     * @return list<mixed>
     */
    public static function methodRules(): array
    {
        return ['bail', 'nullable', 'string', Rule::enum(PaymentMethod::class)];
    }

    /**
     * @return list<mixed>
     */
    public static function cardDigitsRules(int $accountId): array
    {
        return [
            'bail',
            'nullable',
            'prohibited_unless:payment_method,' . PaymentMethod::Card->value,
            'required_if:payment_method,' . PaymentMethod::Card->value,
            new CardDigit(),
            Rule::exists('account_card_digits', 'digits')->where('account_id', $accountId),
        ];
    }

    /**
     * An update that names card_digits, even as null, must also name the method. Otherwise the stored
     * method would stay while its digits change. Skipped where the request has no payment rules.
     */
    public static function requireMethodWithDigits(Validator $validator, Request $request): void
    {
        if (array_key_exists('card_digits', $validator->getRules()) && $request->exists('card_digits') && ! $request->exists('payment_method')) {
            $validator->errors()->add('card_digits', Lang::string('ledger.card_digits_need_method'));
        }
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
            $rules['type'] = ['missing'];
            $rules['category_id'] = ['missing'];
            $rules['payment_method'] = ['missing'];
            $rules['card_digits'] = ['missing'];
        }

        return $rules;
    }

    /**
     * Update rules for the payment of a private income or expense on the given account.
     * Only the method is optional: a card sent without digits must fail, even though digits are stored.
     *
     * @return array<string, list<mixed>>
     */
    public static function forUpdatePayment(int $accountId): array
    {
        return [
            'payment_method' => ['sometimes', ...self::methodRules()],
            'card_digits' => self::cardDigitsRules($accountId),
        ];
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
            'payment_method' => ['prohibited'],
            'card_digits' => ['prohibited'],
        ];
    }
}
