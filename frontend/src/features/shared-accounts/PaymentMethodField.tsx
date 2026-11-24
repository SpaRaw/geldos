import { useEffect, useRef, type JSX } from "react";
import { Controller, useWatch, type UseFormReturn } from "react-hook-form";
import { useTranslation } from "react-i18next";

import { Skeleton } from "@/components/ui/skeleton";
import { OptionGroup } from "@/features/ledger/OptionGroup";
import type { SharedAccount } from "@/features/shared-accounts/groupApi";
import type {
  PaymentOptions,
  PrivateCard,
} from "@/features/shared-accounts/paymentOptionsApi";
import type { SharedTransaction } from "@/features/shared-accounts/transactionsApi";
import { PayerField } from "@/features/shared-accounts/ExpensePayerField";
import type { ExpenseInputValues } from "@/features/shared-accounts/expenseSchema";
import { usePaymentOptions } from "@/features/shared-accounts/queries";

type Form = UseFormReturn<ExpenseInputValues>;

const CARD_PREFIX = "card:";

/** The card of a stored entry: same ending and owner. Two matches are ambiguous, so none: the edit then keeps the card. */
function cardOfEntry(
  options: PaymentOptions,
  entry: SharedTransaction,
): number | null {
  const matches = options.private_cards.filter(
    (card) =>
      card.digits === entry.card_digits && card.owner.id === entry.paid_by,
  );

  return matches.length === 1 ? (matches[0]?.id ?? null) : null;
}

/** Applies my last used method to a new entry, or finds the card of a stored one, once the options are here. */
function useApplyOptions(
  form: Form,
  options: PaymentOptions | undefined,
  entry: SharedTransaction | null,
): void {
  const appliedRef = useRef(false);

  useEffect(() => {
    if (options === undefined || appliedRef.current) {
      return;
    }
    appliedRef.current = true;

    if (entry !== null) {
      if (entry.payment_method === "private_card") {
        form.setValue("card_id", cardOfEntry(options, entry));
      }

      return;
    }

    const last = options.last_used;
    const card = options.private_cards.find((own) => own.id === last?.card_id);
    if (last?.payment_method === "private_card" && card !== undefined) {
      form.setValue("payment_method", "private_card");
      form.setValue("card_id", card.id);
      form.setValue("paid_by", card.owner.id);
    } else if (last?.payment_method === "private_transfer") {
      form.setValue("payment_method", "private_transfer");
    }
  }, [form, options, entry]);
}

/** A card makes its owner the payer. Leaving a card makes me the payer again, and so does a method without an open payer. */
function choose(
  form: Form,
  cards: readonly PrivateCard[],
  meId: number,
): (value: string) => void {
  return (value) => {
    const card = cards.find(
      (own) => `${CARD_PREFIX}${String(own.id)}` === value,
    );
    if (card !== undefined) {
      form.setValue("payment_method", "private_card");
      form.setValue("card_id", card.id);
      form.setValue("paid_by", card.owner.id);
      form.setValue("mirror_account_id", "");

      return;
    }

    const wasCard = form.getValues("payment_method") === "private_card";
    form.setValue(
      "payment_method",
      value === "private_transfer" ? "private_transfer" : "cash",
    );
    form.setValue("card_id", null);
    if (wasCard || (value !== "cash" && form.getValues("paid_by") === null)) {
      form.setValue("paid_by", meId);
    }
  };
}

/**
 * How the group booking was paid (TRA-07): cash, private transfer or a member's private card. A card fixes the
 * payer to its owner.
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
  useApplyOptions(form, query.data, entry);

  if (entry?.claimed === true) {
    return null;
  }
  if (query.isPending) {
    return <Skeleton className="h-11 w-full" />;
  }

  const cards = query.data?.private_cards ?? [];

  return (
    <Controller
      control={form.control}
      name="payment_method"
      render={() => (
        <OptionGroup
          label={t("sharedAccounts.expense.payment.label")}
          variant="chips"
          options={[
            { value: "cash", label: t("sharedAccounts.expense.payment.cash") },
            {
              value: "private_transfer",
              label: t("sharedAccounts.expense.payment.transfer"),
            },
            ...cards.map((card) => ({
              value: `${CARD_PREFIX}${String(card.id)}`,
              label: t("sharedAccounts.expense.payment.privateCard", {
                digits: card.digits,
                name: card.owner.name,
              }),
            })),
          ]}
          value={
            method === "private_card"
              ? `${CARD_PREFIX}${String(cardId)}`
              : method
          }
          onChange={choose(form, cards, meId)}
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
