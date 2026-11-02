import { useState, type JSX } from "react";
import { useTranslation } from "react-i18next";

import { Button } from "@/components/ui/button";
import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { FreeMoneyCard } from "@/features/dashboard/FreeMoneyCard";
import { currentMonthKey } from "@/features/dashboard/month";
import { MonthSwitcher } from "@/features/dashboard/MonthSwitcher";
import { useDashboardSummary } from "@/features/dashboard/queries";

/** Mirrors the layout of `FreeMoneyCard` so loading does not shift the page. */
function FreeSkeleton(): JSX.Element {
  return (
    <Card>
      <CardContent className="flex flex-col gap-4">
        <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
          <Skeleton className="size-31 shrink-0 rounded-full motion-reduce:animate-none" />
          <div className="flex min-w-38 grow basis-[min-content] flex-col gap-2">
            <Skeleton className="h-4 w-2/3 motion-reduce:animate-none" />
            <Skeleton className="h-9 w-full motion-reduce:animate-none" />
            <Skeleton className="h-4 w-1/2 motion-reduce:animate-none" />
          </div>
        </div>
        <Skeleton className="h-10 w-full motion-reduce:animate-none" />
      </CardContent>
    </Card>
  );
}

interface FreeBodyProps {
  readonly month: string;
  readonly now: Date;
}

function FreeBody({ month, now }: FreeBodyProps): JSX.Element {
  const { t } = useTranslation();
  const summary = useDashboardSummary(month);

  if (summary.isPending) {
    return (
      <div role="status" aria-label={t("dashboard.free.loading")}>
        <span className="sr-only">{t("dashboard.free.loading")}</span>
        <FreeSkeleton />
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
