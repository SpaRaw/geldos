import type { ParseKeys } from "i18next";

import type { Account } from "@/features/accounts/api";
import type { AccountTransaction } from "@/features/accounts/transactionsApi";

/** One label and value of a description list. */
export interface DetailRow {
  readonly label: string;
  readonly value: string;
  /** Money or a count: set in tabular figures. */
  readonly numeric?: boolean;
}

type Translate = (key: ParseKeys) => string;

/**
 * The account of a booking, or both accounts of a transfer. They are fixed once booked,
 * so the edit form shows them as text instead of choices.
 */
export function accountRows(
  transaction: AccountTransaction,
  accounts: readonly Account[],
  t: Translate,
): DetailRow[] {
  const name = (id: number | null): string =>
    accounts.find((account) => account.id === id)?.name ?? "";

  if (transaction.type === "transfer") {
    return [
      { label: t("ledger.fields.from"), value: name(transaction.account_id) },
      {
        label: t("ledger.fields.to"),
        value: name(transaction.counter_account_id),
      },
    ];
  }

  return [
    { label: t("ledger.fields.account"), value: name(transaction.account_id) },
  ];
}
