import { useEffect, useRef, type JSX } from "react";
import { Controller, useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { Skeleton } from "@/components/ui/skeleton";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import {
  CARD_METHODS,
  type PaymentOptions,
  type SharedPaymentMethod,
} from "@/features/shared-accounts/paymentOptionsApi";
import type { SharedTransaction } from "@/features/shared-accounts/transactionsApi";
import { PayerField } from "@/features/shared-accounts/ExpensePayerField";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import { usePaymentOptions } from "@/features/shared-accounts/queries";

type Form = UseFormReturn<ExpenseInputValues>;

/** One pickable card: its method, the payer it fixes (null: the group pays) and its chip label. */
interface CardChoice {
  readonly value: string;
  readonly method: SharedPaymentMethod;
  readonly id: number;
  readonly payer: number | null;
  readonly label: string;
}

function useCardChoices(
  options: PaymentOptions | undefined,
  meId: number,
): CardChoice[] {
  const { t } = useTranslation();
  if (options === undefined) {
    return [];
  }

  return [
    ...options.group_cards.map((card) => ({
      value: `group:${String(card.id)}`,
      method: "group_card" as const,
      id: card.id,
      payer: null,
      label: t("sharedAccounts.expense.payment.groupCard", {
        digits: card.digits,
        name: card.holder.name,
      }),
    })),
    ...options.private_cards.map((card) => ({
      value: `private:${String(card.id)}`,
      method: "private_card" as const,
      id: card.id,
      payer: card.owner.id,
      label: t("sharedAccounts.expense.payment.privateCard", {
        digits: card.digits,
        name: card.owner.name,
      }),
    })),
    ...options.foreign_group_cards.map((card) => ({
      value: `foreign:${String(card.id)}`,
      method: "foreign_group_card" as const,
      id: card.id,
      payer: meId,
      label: t("sharedAccounts.expense.payment.groupCard", {
        digits: card.digits,
        name: card.group.name,
      }),
    })),
  ];
}

/** The card of a stored entry: same method and ending (and payer for a private card). Two matches are ambiguous, so none: the edit then keeps the card. */
function cardOfEntry(
  choices: readonly CardChoice[],
  options: PaymentOptions,
  entry: SharedTransaction,
): number | null {
  const digitsOf = (choice: CardChoice): string | undefined =>
    [
      ...options.group_cards,
      ...options.private_cards,
      ...options.foreign_group_cards,
    ].find((card) => card.id === choice.id)?.digits;
  const matches = choices.filter(
    (choice) =>
      choice.method === entry.payment_method &&
      digitsOf(choice) === entry.card_digits &&
      (choice.method !== "private_card" || choice.payer === entry.paid_by),
  );

  return matches.length === 1 ? (matches[0]?.id ?? null) : null;
}

/** Applies my last used method to a new entry, or finds the card of a stored one, once the options are here. */
function useApplyOptions(
  form: Form,
  {
    options,
    choices,
  }: { options: PaymentOptions | undefined; choices: readonly CardChoice[] },
  entry: SharedTransaction | null,
): void {
  const appliedRef = useRef(false);

  useEffect(() => {
    if (options === undefined || appliedRef.current) {
      return;
    }
    appliedRef.current = true;

    if (entry !== null) {
      if (CARD_METHODS.has(entry.payment_method)) {
        form.setValue("card_id", cardOfEntry(choices, options, entry));
      }

      return;
    }

    applyLastUsed(form, options, choices);
  }, [form, options, choices, entry]);
}

/** My last used method of this group, while it is still on offer (TRA-07). */
function applyLastUsed(
  form: Form,
  options: PaymentOptions,
  choices: readonly CardChoice[],
): void {
  const last = options.last_used;
  const card = choices.find(
    (own) => own.method === last?.payment_method && own.id === last.card_id,
  );
  if (card !== undefined) {
    pick(form, card);
  } else if (last?.payment_method === "private_transfer") {
    form.setValue("payment_method", "private_transfer");
  } else if (
    last?.payment_method === "shared_transfer" &&
    options.shared_transfer
  ) {
    form.setValue("payment_method", "shared_transfer");
    form.setValue("paid_by", null);
  }
}

function pick(form: Form, card: CardChoice): void {
  form.setValue("payment_method", card.method);
  form.setValue("card_id", card.id);
  form.setValue("paid_by", card.payer);
  form.setValue("mirror_account_id", "");
}

/** A card fixes its payer; the group pays a group card or shared transfer. Leaving those makes me the payer again. */
function choose(
  form: Form,
  choices: readonly CardChoice[],
  meId: number,
): (value: string) => void {
  return (value) => {
    const card = choices.find((own) => own.value === value);
    if (card !== undefined) {
      pick(form, card);

      return;
    }

    const was = form.getValues("payment_method");
    form.setValue("card_id", null);
    if (value === "shared_transfer") {
      form.setValue("payment_method", "shared_transfer");
      form.setValue("paid_by", null);
      form.setValue("mirror_account_id", "");

      return;
    }
    form.setValue(
      "payment_method",
      value === "private_transfer" ? "private_transfer" : "cash",
    );
    if (
      (was !== "cash" && was !== "private_transfer") ||
      (value !== "cash" && form.getValues("paid_by") === null)
    ) {
      form.setValue("paid_by", meId);
    }
  };
}

/**
 * How the group booking was paid (TRA-07): cash, private transfer, shared transfer, a group card, a member's private
 * card or my card of another group. A card fixes the payer.
 */
export function PaymentMethodField({
  form,
  meId,
  accountId,
  entry,
}: {
  readonly form: Form;
  readonly meId: number;
  readonly accountId: number;
  readonly entry: SharedTransaction | null;
}): JSX.Element | null {
  const { t } = useTranslation();
  const query = usePaymentOptions(accountId);
  const [method, cardId] = useWatch({
    control: form.control,
    name: ["payment_method", "card_id"],
  });
  const choices = useCardChoices(query.data, meId);
  useApplyOptions(form, { options: query.data, choices }, entry);

  if (entry?.claimed === true) {
    return null;
  }
  if (query.isPending) {
    return <Skeleton className="h-11 w-full" />;
  }

  const selected = choices.find(
    (card) => card.method === method && card.id === cardId,
  );

  return (
    <Controller
      control={form.control}
      name="payment_method"
      render={() => (
        <OptionGroup
          label={t("sharedAccounts.expense.payment.label")}
          variant="chips"
          options={[
            ...choices
              .filter((card) => card.method === "group_card")
              .map(({ value, label }) => ({ value, label })),
            ...(query.data?.shared_transfer === true
              ? [
                  {
                    value: "shared_transfer",
                    label: t("sharedAccounts.expense.payment.sharedTransfer"),
                  },
                ]
              : []),
            { value: "cash", label: t("sharedAccounts.expense.payment.cash") },
            {
              value: "private_transfer",
              label: t("sharedAccounts.expense.payment.transfer"),
            },
            ...choices
              .filter((card) => card.method !== "group_card")
              .map(({ value, label }) => ({ value, label })),
          ]}
          value={CARD_METHODS.has(method) ? (selected?.value ?? "") : method}
          onChange={choose(form, choices, meId)}
        />
      )}
    />
  );
}

/** How it was paid and who paid: the method decides which payers are open to choose. */
export function PaymentSection({
  form,
  account,
  meId,
  entry,
}: {
  readonly form: Form;
  readonly account: SharedAccount;
  readonly meId: number;
  readonly entry: SharedTransaction | null;
}): JSX.Element {
  return (
    <>
      <PaymentMethodField
        form={form}
        meId={meId}
        accountId={account.id}
        entry={entry}
      />
      <PayerField form={form} account={account} meId={meId} entry={entry} />
    </>
  );
}
