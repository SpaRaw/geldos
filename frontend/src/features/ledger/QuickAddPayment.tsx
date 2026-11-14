import { useEffect, type JSX } from "react";
import type { UseFormReturn } from "react-hook-form";

import { useAccounts } from "@/features/accounts/queries";
import { PaymentOptions } from "@/features/ledger/PaymentOptions";
import type { TransactionInputValues } from "@/features/ledger/schemas";

/**
 * TRA-06 in quick add: cash by default, or a card of the chosen account. A card that is not on the account (changed
 * account) falls back to cash once the accounts are loaded.
 */
export function QuickAddPayment({
  form,
}: {
  readonly form: UseFormReturn<TransactionInputValues>;
}): JSX.Element {
  const accounts = useAccounts(false).data;
  const { setValue } = form;
  const accountId = form.watch("account_id");
  const method = form.watch("payment_method");
  const digits = form.watch("card_digits");
  const cards = accounts?.find((a) => String(a.id) === accountId)?.card_digits;

  useEffect(() => {
    if (
      accounts !== undefined &&
      method === "card" &&
      !(cards ?? []).includes(digits)
    ) {
      setValue("payment_method", "cash");
      setValue("card_digits", "");
    }
  }, [accounts, cards, method, digits, setValue]);

  const { errors } = form.formState;

  return (
    <PaymentOptions
      choice={{ method, digits }}
      cards={cards ?? []}
      error={errors.card_digits?.message ?? errors.payment_method?.message}
      onChange={(choice) => {
        setValue("payment_method", choice.method, { shouldDirty: true });
        setValue("card_digits", choice.digits, { shouldDirty: true });
        form.clearErrors(["payment_method", "card_digits"]);
      }}
    />
  );
}
