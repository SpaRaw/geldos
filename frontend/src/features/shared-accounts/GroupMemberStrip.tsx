import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { Balances } from "@/features/shared-accounts/balancesApi";
import type { Member } from "@/features/shared-accounts/membersApi";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface GroupMemberStripProps {
  readonly members: readonly Member[];
  readonly balances: Balances;
  readonly meId: number;
}

/** One avatar, name and net position per member. Direction is spelled out, never color only. */
export function GroupMemberStrip({
  members,
  balances,
  meId,
}: GroupMemberStripProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);

  const status = (member: Member): string => {
    const net =
      balances.members.find((entry) => entry.user_id === member.id)
        ?.net_cents ?? 0;
    const amount = formatCents(Math.abs(net), lang);
    const me = member.id === meId;

    if (net === 0) {
      return t("sharedAccounts.group.even");
    }
    if (net > 0) {
      return t(
        me ? "sharedAccounts.group.getsYou" : "sharedAccounts.group.gets",
        {
          amount,
        },
      );
    }

    return t(
      me ? "sharedAccounts.group.owesYou" : "sharedAccounts.group.owes",
      {
        amount,
      },
    );
  };

  return (
    <ul
      aria-label={t("sharedAccounts.group.membersLabel")}
      className="-mx-4 flex gap-4 overflow-x-auto px-4 pb-1"
    >
      {members.map((member) => (
        <li
          key={member.id}
          className="flex min-w-20 flex-none flex-col items-center gap-1 text-center"
        >
          <span
            aria-hidden="true"
            className={`grid size-10 place-items-center rounded-full border font-medium uppercase ${
              member.id === meId
                ? "border-brand-700 bg-brand-900 text-brand-200"
                : "border-ink-700 bg-ink-800 text-foreground"
            }`}
          >
            {member.username.slice(0, 1)}
          </span>
          <span className="text-sm font-medium">{member.username}</span>
          <span className="text-xs text-muted-foreground tabular-nums">
            {status(member)}
          </span>
        </li>
      ))}
    </ul>
  );
}
