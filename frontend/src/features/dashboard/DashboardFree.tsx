import type { UseQueryResult } from "@tanstack/react-query";
import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import type { DashboardSummary } from "@/features/dashboard/api";
import { FreeMoneyCard } from "@/features/dashboard/FreeMoneyCard";
import { FreeSkeleton } from "@/features/dashboard/FreeSkeleton";
import {
  currentMonthKey,
  monthLabel,
  remainingDays,
} from "@/features/dashboard/month";
import { MonthSwitcher } from "@/features/dashboard/MonthSwitcher";
import { useDashboardSummary } from "@/features/dashboard/queries";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface FreeBodyProps {
  readonly month: string;
  readonly now: Date;
}

function FreeContent({
  summary,
  month,
  now,
}: FreeBodyProps & {
  readonly summary: UseQueryResult<DashboardSummary>;
}): JSX.Element {
  const { t } = useTranslation();

  if (summary.isPending) {
    return (
      <div role="status" aria-label={t("dashboard.free.loading")}>
        <span className="sr-only">{t("dashboard.free.loading")}</span>
        <FreeSkeleton daysLine={remainingDays(month, now) !== null} />
      </div>
    );
  }
  if (summary.isError) {
    return (
      <div role="alert" className="flex flex-col items-start gap-2 text-sm">
        <p>{t("dashboard.free.loadError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => void summary.refetch()}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }

  return <FreeMoneyCard summary={summary.data} month={month} now={now} />;
}

function FreeBody({ month, now }: FreeBodyProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const summary = useDashboardSummary(month);

  return (
    <>
      {/* Stays mounted while the card is swapped for the skeleton, so a screen reader announces the new amount. */}
      <p role="status" className="sr-only">
        {summary.data === undefined
          ? ""
          : t("dashboard.free.announce", {
              month: monthLabel(month, lang),
              amount: formatCents(summary.data.free_cents, lang),
            })}
      </p>
      <FreeContent summary={summary} month={month} now={now} />
    </>
  );
}

/** Top of the overview: how much can I still spend this month? With a month switcher (DAS-01). */
export function DashboardFree(): JSX.Element {
  const [now] = useState(() => new Date());
  const [month, setMonth] = useState(() => currentMonthKey(now));

  return (
    <div className="flex flex-col gap-1">
      <MonthSwitcher month={month} onChange={setMonth} />
      <FreeBody month={month} now={now} />
    </div>
  );
}
