import { useTranslation } from "react-i18next";

import type { Member } from "@/features/shared-accounts/membersApi";
import type { SharedTransaction } from "@/features/shared-accounts/transactionsApi";

/** "Payer open, recorded by X" for an open entry (GEM-11), else who paid. */
export function usePayerText(
  transaction: SharedTransaction,
  members: readonly Member[],
  meId: number,
): string {
  const { t } = useTranslation();
  const nameOf = (id: number): string | undefined =>
    members.find((member) => member.id === id)?.username;
  const recordedBy = (creatorId: number): string => {
    if (creatorId === meId) {
      return t("sharedAccounts.group.recordedByYou");
    }
    const creator = nameOf(creatorId);

    return creator === undefined
      ? t("sharedAccounts.group.recordedByFormer")
      : t("sharedAccounts.group.recordedBy", { name: creator });
  };

  if (transaction.paid_by === null) {
    return `${t("sharedAccounts.group.payerOpen")} · ${recordedBy(transaction.created_by)}`;
  }
  if (transaction.paid_by === meId) {
    return t("sharedAccounts.group.paidByYou");
  }

  const payer = nameOf(transaction.paid_by);

  return payer === undefined
    ? t("sharedAccounts.group.paidByFormer")
    : t("sharedAccounts.group.paidBy", { name: payer });
}

/** How an entry was paid (TRA-07); `null` while the payer is open, since nobody has paid yet. */
export function useMethodText(
  transaction: SharedTransaction,
  members: readonly Member[],
): string | null {
  const { t } = useTranslation();

  if (transaction.paid_by === null) {
    return null;
  }
  if (transaction.payment_method === "cash") {
    return t("sharedAccounts.group.method.cash");
  }
  if (transaction.payment_method === "private_transfer") {
    return t("sharedAccounts.group.method.transfer");
  }

  const owner = members.find((member) => member.id === transaction.paid_by);
  const digits = transaction.card_digits ?? "";

  return owner === undefined
    ? digits
    : t("sharedAccounts.expense.payment.privateCard", {
        digits,
        name: owner.username,
      });
}
