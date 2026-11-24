import { useTranslation } from "react-i18next";

import type { Member } from "@/features/shared-accounts/membersApi";
import type {
  SplitEvaluation,
  SplitRow,
} from "@/features/shared-accounts/splitMath";

/** What the equal and typed parts of the split section both need. */
export interface SectionProps {
  readonly members: readonly Member[];
  readonly meId: number;
  readonly split: SplitEvaluation;
  readonly rows: readonly SplitRow[];
  /** Replaces one member's row. */
  readonly onRow: (row: SplitRow) => void;
}

/** "Du" for the signed-in user, else the username. */
export function useMemberName(meId: number): (member: Member) => string {
  const { t } = useTranslation();

  return (member) =>
    member.id === meId ? t("sharedAccounts.settings.you") : member.username;
}

/** The row of a member; a member without a row (not in the form) counts as not involved. */
export function rowOf(rows: readonly SplitRow[], member: Member): SplitRow {
  return (
    rows.find((row) => row.userId === member.id) ?? {
      userId: member.id,
      included: false,
      text: "",
    }
  );
}
