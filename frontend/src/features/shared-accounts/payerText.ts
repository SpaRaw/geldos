import type { TFunction } from "i18next";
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

  const groupPaid = groupPaidText(transaction, t);
  if (groupPaid !== null) {
    return groupPaid;
  }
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

/** Bookings paid with a group card or from the shared account name the card's holder or group (GEM-25). */
function groupPaidText(
  transaction: SharedTransaction,
  t: TFunction,
): string | null {
  if (transaction.payment_method === "shared_transfer") {
    return t("sharedAccounts.expense.payment.sharedTransfer");
  }
  if (
    transaction.payment_method !== "group_card" &&
    transaction.payment_method !== "foreign_group_card"
  ) {
    return null;
  }

  return t("sharedAccounts.expense.payment.groupCard", {
    digits: transaction.card_digits ?? "",
    name: transaction.card_group ?? transaction.card_holder?.name ?? "",
  });
}
