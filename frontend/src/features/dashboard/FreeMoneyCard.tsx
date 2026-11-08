import type { JSX } from "react";
import { useTranslation } from "react-i18next";

import type { DashboardSummary } from "@/features/dashboard/api";
import { FreeCardFrame } from "@/features/dashboard/FreeCardFrame";
import { freeLayout } from "@/features/dashboard/freeLayout";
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

interface DaysLineProps {
  readonly free: number;
  /** Days left including today, `null` for any month but the current one. */
  readonly days: number | null;
}

/** "noch N Tage · ≈ X pro Tag". Without money left it is an empty line of the same height, so the card keeps its size. */
function DaysLine({ free, days }: DaysLineProps): JSX.Element | null {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);

  if (days === null) {
    return null;
  }
  if (free <= 0) {
    return <p aria-hidden className="mt-1.5 h-4" />;
  }

  return (
    <p className="mt-1.5 text-xs text-muted-foreground tabular-nums">
      {t("dashboard.free.daysLeft", {
        count: days,
        perDay: formatCents(perDayCents(free, days), lang),
      })}
    </p>
  );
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
  const breakdown = [
    { key: "income", cents: summary.income_cents },
    { key: "expense", cents: summary.expense_cents },
    { key: "savings", cents: summary.savings_rates_cents },
    // DAS-01: only people with a pot move money there, so an empty row stays hidden.
    ...(summary.net_contributions_cents === 0
      ? []
      : [
          {
            key: "netContributions",
            cents: summary.net_contributions_cents,
          } as const,
        ]),
  ] as const;

  return (
    <FreeCardFrame>
      <div className={freeLayout.top}>
        <FreeRing percent={freePercent(free, summary.income_cents)} />
        <div className={freeLayout.text}>
          <p className="text-xs tracking-widest text-brand-300 uppercase">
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
          <DaysLine free={free} days={remainingDays(month, now)} />
        </div>
      </div>
      <div aria-hidden className="h-px rule-fade" />
      <dl className={freeLayout.breakdown}>
        {breakdown.map((row) => (
          <div key={row.key} className={freeLayout.breakdownItem}>
            <dt className="text-xs text-muted-foreground">
              {t(`dashboard.free.${row.key}`)}
            </dt>
            <dd className="text-sm font-medium whitespace-nowrap tabular-nums">
              {formatCents(row.cents, lang)}
            </dd>
          </div>
        ))}
      </dl>
    </FreeCardFrame>
  );
}
