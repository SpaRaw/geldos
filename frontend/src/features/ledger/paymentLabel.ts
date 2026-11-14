import type { ParseKeys } from "i18next";

import type { AccountTransaction } from "@/features/accounts/transactionsApi";

type Translate = (key: ParseKeys, options?: Record<string, string>) => string;

/**
 * TRA-06: "Bar", "Überweisung" or "Karte 1234" of an own income or expense. `null` for a transfer and for entries
 * that carry no method of their own (shared-account mirrors, pot movements).
 */
export function paymentLabel(
  transaction: AccountTransaction,
  t: Translate,
): string | null {
  if (
    transaction.type === "transfer" ||
    transaction.shared_account_id !== null ||
    transaction.shared_pot_movement_id !== null
  ) {
    return null;
  }

  if (transaction.payment_method === "transfer") {
    return t("ledger.payment.transfer");
  }

  if (
    transaction.payment_method === "card" &&
    transaction.card_digits !== null
  ) {
    return t("ledger.payment.card", { digits: transaction.card_digits });
  }

  return t("ledger.payment.cash");
}
