import { useTranslation } from "react-i18next";

import type { Member, SharedTransaction } from "@/features/shared-accounts/api";

/** "Payer open, recorded by X" for an open entry (GEM-11), "From the pot, recorded by X" for a pot entry (GEM-17), else who paid. */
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

  if (transaction.paid_from_pot) {
    return `${t("sharedAccounts.group.paidByPot")} · ${recordedBy(transaction.created_by)}`;
  }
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
