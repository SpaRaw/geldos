import { useTranslation } from "react-i18next";

import type { Member } from "@/features/shared-accounts/membersApi";

/** Display name of a member: "Du" for me, the username for everybody else (empty for a former member). */
export function useMemberName(
  members: readonly Member[],
  meId: number,
): (id: number) => string {
  const { t } = useTranslation();

  return (id) =>
    id === meId
      ? t("sharedAccounts.settlement.you")
      : (members.find((member) => member.id === id)?.username ?? "");
}
