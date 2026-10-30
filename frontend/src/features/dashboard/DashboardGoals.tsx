import { PiggyBankIcon } from "@phosphor-icons/react";
import type { JSX } from "react";
import { useTranslation } from "react-i18next";
import { Link } from "react-router";

import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import type { SavingsGoal } from "@/features/savings/api";
import { useSavingsGoals } from "@/features/savings/queries";
import { toSupportedLanguage } from "@/i18n";
import { formatCents } from "@/lib/money";

const FULL_PERCENT = 100;
const BP_PER_PERCENT = 100;

function GoalCard({ goal }: { readonly goal: SavingsGoal }): JSX.Element {
  const { t, i18n } = useTranslation();
  const lang = toSupportedLanguage(i18n.resolvedLanguage);
  const percent = Math.min(
    Math.floor(goal.progress_bp / BP_PER_PERCENT),
    FULL_PERCENT,
  );
  const date = new Intl.DateTimeFormat(lang, { dateStyle: "medium" }).format(
    new Date(`${goal.ends_on}T00:00:00`),
  );

  return (
    <li className="w-50 shrink-0 snap-start">
      <Link
        to="/accounts"
        className="flex flex-col gap-2.5 rounded-md bg-card p-3.5 shadow-sm transition-colors hover:bg-brand-900 focus-visible:outline-2 focus-visible:outline-ring"
      >
        <div className="flex items-center justify-between">
          <PiggyBankIcon aria-hidden className="size-5 text-brand-300" />
          <span className="rounded-md bg-brand-800 px-2.5 py-0.75 text-xs text-brand-100 tabular-nums">
            {percent} %
          </span>
        </div>
        <span className="truncate text-lg font-medium">{goal.name}</span>
        <span className="text-sm tabular-nums">
          {t("dashboard.goals.amounts", {
            current: formatCents(goal.current_cents, lang),
            target: formatCents(goal.target_cents, lang),
          })}
        </span>
        <div
          role="progressbar"
          aria-label={goal.name}
          aria-valuemin={0}
          aria-valuemax={FULL_PERCENT}
          aria-valuenow={percent}
          className="h-0.75 w-full overflow-hidden rounded-full bg-ink-800"
        >
          <div
            data-testid="goal-bar-fill"
            className="h-full bg-primary"
            style={{ width: `${String(percent)}%` }}
          />
        </div>
        <span className="text-xs text-muted-foreground">
          {t("dashboard.goals.plan", {
            rate: formatCents(goal.monthly_rate_cents, lang),
            date,
          })}
        </span>
      </Link>
    </li>
  );
}

/** Mirrors the row heights of `GoalCard` so loading does not shift the layout. */
function GoalSkeleton(): JSX.Element {
  return (
    <div className="flex w-50 shrink-0 flex-col gap-2.5 rounded-md bg-card p-3.5 shadow-sm">
      <Skeleton className="h-5.5 w-full motion-reduce:animate-none" />
      <Skeleton className="h-7 w-full motion-reduce:animate-none" />
      <Skeleton className="h-5 w-full motion-reduce:animate-none" />
      <Skeleton className="h-0.75 w-full motion-reduce:animate-none" />
      <Skeleton className="h-4 w-full motion-reduce:animate-none" />
    </div>
  );
}

function GoalsBody(): JSX.Element {
  const { t } = useTranslation();
  const goals = useSavingsGoals();

  if (goals.isPending) {
    return (
      <div
        role="status"
        aria-label={t("dashboard.goals.loading")}
        className="flex gap-3 overflow-hidden pb-2"
      >
        <span className="sr-only">{t("dashboard.goals.loading")}</span>
        <GoalSkeleton />
        <GoalSkeleton />
      </div>
    );
  }
  if (goals.isError) {
    return (
      <div role="alert" className="flex flex-col items-start gap-2 text-sm">
        <p>{t("dashboard.goals.loadError")}</p>
        <Button
          variant="outline"
          className="min-h-11"
          onClick={() => void goals.refetch()}
        >
          {t("common.retry")}
        </Button>
      </div>
    );
  }
  if (goals.data.length === 0) {
    return (
      <div className="flex flex-col items-start gap-2 text-sm text-muted-foreground">
        <p>{t("dashboard.goals.empty")}</p>
        <Button
          asChild
          variant="outline"
          className="min-h-11 border-primary bg-transparent text-primary hover:bg-primary/10 active:bg-primary/20"
        >
          <Link to="/accounts">{t("dashboard.goals.create")}</Link>
        </Button>
      </div>
    );
  }
  return (
    <ul
      aria-label={t("dashboard.goals.title")}
      className="-mx-4 flex snap-x gap-3 overflow-x-auto px-4 pb-2"
    >
      {goals.data.map((goal) => (
        <GoalCard key={goal.id} goal={goal} />
      ))}
    </ul>
  );
}

/** Dashboard section with the user's savings goals and their progress (DAS-02, SPA-03). */
export function DashboardGoals(): JSX.Element {
  const { t } = useTranslation();

  return (
    <section className="flex flex-col gap-3">
      <h2 className="font-heading text-sm font-medium text-muted-foreground">
        {t("dashboard.goals.title")}
      </h2>
      <GoalsBody />
    </section>
  );
}
