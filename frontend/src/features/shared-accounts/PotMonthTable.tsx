import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { currentMonthKey } from "@/features/dashboard/month";
import { MonthSwitcher } from "@/features/dashboard/MonthSwitcher";
import type { Member } from "@/features/shared-accounts/api";
import { usePotMonth } from "@/features/shared-accounts/potQueries";
import { useMemberName } from "@/features/shared-accounts/useMemberName";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

function Body({
  sharedAccountId,
  month,
  members,
  meId,
}: {
  readonly sharedAccountId: number;
  readonly month: string;
  readonly members: readonly Member[];
  readonly meId: number;
}): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const totals = usePotMonth(sharedAccountId, month);
  const nameOf = useMemberName(members, meId);

  if (totals.isPending) {
    return (
      <Skeleton
        role="status"
        aria-label={t("sharedAccounts.pot.month.loading")}
        className="h-24 w-full motion-reduce:animate-none"
      />
    );
  }

  if (totals.isError) {
    return (
      <div className="flex flex-col items-start gap-2">
        <p>{t("sharedAccounts.pot.month.loadError")}</p>
        <Button
          variant="outline"
          className="h-11"
          onClick={() => {
            void totals.refetch();
          }}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return (
    <table
      aria-label={t("sharedAccounts.pot.month.title")}
      className="w-full text-sm"
    >
      <thead className="text-xs text-muted-foreground">
        <tr>
          <th scope="col" className="py-1 text-left font-normal">
            {t("sharedAccounts.pot.month.member")}
          </th>
          <th scope="col" className="py-1 text-right font-normal">
            {t("sharedAccounts.pot.month.in")}
          </th>
          <th scope="col" className="py-1 text-right font-normal">
            {t("sharedAccounts.pot.month.out")}
          </th>
        </tr>
      </thead>
      <tbody>
        {totals.data.map((row) => (
          <tr key={row.user_id}>
            <th scope="row" className="truncate py-1 text-left font-normal">
              {nameOf(row.user_id) === ""
                ? t("sharedAccounts.pot.month.former")
                : nameOf(row.user_id)}
            </th>
            <td className="py-1 text-right tabular-nums">
              {formatCents(row.contribution_cents, lang)}
            </td>
            <td className="py-1 text-right tabular-nums">
              {formatCents(row.payout_cents, lang)}
            </td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}

/** GEM-19: who paid in and out per month. Unequal amounts are shown as they are, with no warning and no debt. */
export function PotMonthTable({
  sharedAccountId,
  members,
  meId,
}: {
  readonly sharedAccountId: number;
  readonly members: readonly Member[];
  readonly meId: number;
}): JSX.Element {
  const [month, setMonth] = useState(() => currentMonthKey(new Date()));

  return (
    <section className="flex flex-col gap-1">
      <MonthSwitcher month={month} onChange={setMonth} />
      <Body
        sharedAccountId={sharedAccountId}
        month={month}
        members={members}
        meId={meId}
      />
    </section>
  );
}
