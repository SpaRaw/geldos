import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import { Card, CardContent } from "@/components/ui/card";
import type { DashboardSummary } from "@/features/dashboard/api";
import { FreeRing } from "@/features/dashboard/FreeRing";
import {
  freePercent,
  monthName,
  perDayCents,
  remainingDays,
} from "@/features/dashboard/month";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

interface FreeMoneyCardProps {
  readonly summary: DashboardSummary;
  /** `YYYY-MM` of `summary`. */
  readonly month: string;
  /** The current moment, for the days left in the current month. */
  readonly now: Date;
}

/** Ring card of the overview: free money of a month, what is left per day and the breakdown (DAS-01). */
export function FreeMoneyCard({
  summary,
  month,
  now,
}: FreeMoneyCardProps): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const free = summary.free_cents;
  const days = remainingDays(month, now);
  const breakdown = [
    { key: "income", cents: summary.income_cents },
    { key: "expense", cents: summary.expense_cents },
    { key: "savings", cents: summary.savings_rates_cents },
  ] as const;

  return (
    <Card className="surface-lit">
      <CardContent className="flex flex-col gap-4">
        {/* Wraps under the ring when the column beside it cannot hold the amount (basis-[min-content] = widest unbreakable text). */}
        <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
          <FreeRing percent={freePercent(free, summary.income_cents)} />
          <div className="grow basis-[min-content]">
            <p className="text-xs tracking-widest text-primary uppercase">
              {t("dashboard.free.kicker", { month: monthName(month, lang) })}
            </p>
            <p
              data-testid="dashboard-free"
              className="my-1 font-heading text-3xl font-medium tracking-tight tabular-nums"
            >
              {formatCents(free, lang)}
            </p>
            <p className="text-xs text-muted-foreground">
              {free < 0
                ? t("dashboard.free.overdrawn")
                : t("dashboard.free.ofIncome", {
                    income: formatCents(summary.income_cents, lang),
                  })}
            </p>
            {days !== null && free > 0 ? (
              <p className="mt-1.5 text-xs text-muted-foreground tabular-nums">
                {t("dashboard.free.daysLeft", {
                  count: days,
                  perDay: formatCents(perDayCents(free, days), lang),
                })}
              </p>
            ) : null}
          </div>
        </div>
        <div aria-hidden className="h-px rule-fade" />
        <dl className="grid grid-cols-3 gap-2">
          {breakdown.map((row) => (
            <div key={row.key} className="flex min-w-0 flex-col gap-0.5">
              <dt className="text-xs text-muted-foreground">
                {t(`dashboard.free.${row.key}`)}
              </dt>
              <dd className="text-sm font-medium wrap-anywhere tabular-nums">
                {formatCents(row.cents, lang)}
              </dd>
            </div>
          ))}
        </dl>
      </CardContent>
    </Card>
  );
}
