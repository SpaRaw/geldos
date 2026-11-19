<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\SharedAccounts;

use App\Actions\SharedAccounts\MemberCards;
use App\Domain\Accounts\AccountType;
use App\Domain\SharedAccounts\Exceptions\CardUnavailable;
use App\Domain\SharedAccounts\SharedPayment;
use App\Domain\SharedAccounts\SharedPaymentMethod;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Fluent;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * TRA-07: `payment_method` and `card_id` of a shared booking or rule. `card_id` is the id of an `account_card_digits`
 * row (private card) or of a `shared_account_cards` row (group card, card of another group). A card that is unknown,
 * archived or not usable gets one message, so the answer is no oracle (KON-09); group cards are checked by the action.
 */
final readonly class SharedPaymentRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(int $sharedAccountId): array
    {
        $cardMethods = implode(',', array_map(
            static fn(SharedPaymentMethod $method): string => $method->value,
            array_filter(SharedPaymentMethod::cases(), static fn(SharedPaymentMethod $method): bool => $method->usesCard()),
        ));

        return [
            'payment_method' => ['sometimes', 'bail', 'string', Rule::enum(SharedPaymentMethod::class)],
            'card_id' => [
                'bail',
                'sometimes',
                'required_if:payment_method,' . $cardMethods,
                'prohibited_unless:payment_method,' . $cardMethods,
                'integer:strict',
                Rule::when(
                    static fn(Fluent $input): bool => $input->get('payment_method') === SharedPaymentMethod::PrivateCard->value,
                    [Rule::exists('account_card_digits', 'id')->where(
                        static fn(QueryBuilder $cards): QueryBuilder => $cards->whereIn('account_id', static fn(QueryBuilder $accounts): QueryBuilder => $accounts
                            ->select('id')
                            ->from('accounts')
                            ->where('type', AccountType::Private->value)
                            ->whereNull('archived_at')
                            ->whereIn('user_id', static fn(QueryBuilder $members): QueryBuilder => $members->select('user_id')->from('shared_account_members')->where('shared_account_id', $sharedAccountId))),
                    )],
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'card_id.integer' => Lang::string('shared_accounts.card_unavailable'),
            'card_id.exists' => Lang::string('shared_accounts.card_unavailable'),
        ];
    }

    /**
     * Turns the validated `payment_method` and `card_id` into the domain value. A missing method is cash.
     */
    public static function from(FormRequest $request): SharedPayment
    {
        return new SharedPayment(
            SharedPaymentMethod::from($request->string('payment_method', SharedPaymentMethod::Cash->value)->toString()),
            $request->integer('card_id', SharedPayment::NO_CARD),
        );
    }

    /**
     * Cross-field checks. `$current` holds the payer and method the booking has without this request: those of the stored
     * booking, or the defaults of a new one (the caller pays, cash).
     *
     * @param array{paid_by: int|null, payment_method: SharedPaymentMethod} $current
     *
     * @throws CardUnavailable
     */
    public static function check(Validator $validator, int $sharedAccountId, MemberCards $memberCards, array $current): void
    {
        $errors = $validator->errors();

        if ($errors->hasAny(['payment_method', 'card_id', 'paid_by'])) {
            return;
        }

        $data = $validator->getData();
        $method = SharedPaymentMethod::tryFrom(is_string($data['payment_method'] ?? null) ? $data['payment_method'] : '') ?? $current['payment_method'];
        $payerGiven = array_key_exists('paid_by', $data);
        $payer = $payerGiven ? $data['paid_by'] : $current['paid_by'];

        if ($method->paidByShared()) {
            return;
        }

        $openAllowed = $method->allowsOpenPayer() && ! $current['payment_method']->paidByShared();

        if (! $openAllowed && $payer === null) {
            $errors->add('paid_by', Lang::string('shared_accounts.open_payer_needs_cash'));

            return;
        }

        if (! $method->fixesPayer() || ! $payerGiven) {
            return;
        }

        $cardId = $data['card_id'] ?? null;
        $owner = $method === SharedPaymentMethod::PrivateCard && is_int($cardId) ? $memberCards->find($sharedAccountId, $cardId)->account->user_id : $current['paid_by'];

        if ($payer !== $owner) {
            $errors->add('paid_by', Lang::string('shared_accounts.card_payer_is_owner'));
        }
    }
}
